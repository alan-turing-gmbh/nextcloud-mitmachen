<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * QR-Code für den Aushang, als schlankes SVG (ein Pfad, ohne Inline-Stile).
 * Die Nextcloud bringt keine QR-Bibliothek mit, deshalb steht das Verfahren
 * hier: Byte-Modus, Fehlerkorrektur M, Versionen 1 bis 10 (bis 213 Zeichen,
 * genug für jede Adresse einer Veranstaltung).
 */
final class Qr {
	private const QUIET = 4;

	/** Je Version: Codewörter gesamt, Korrektur-Codewörter je Block, Blöcke, Mitten der Ausrichtungsmuster */
	private const VERSIONS = [
		1 => [26, 10, 1, []],
		2 => [44, 16, 1, [6, 18]],
		3 => [70, 26, 1, [6, 22]],
		4 => [100, 18, 2, [6, 26]],
		5 => [134, 24, 2, [6, 30]],
		6 => [172, 16, 4, [6, 34]],
		7 => [196, 18, 4, [6, 22, 38]],
		8 => [242, 22, 4, [6, 24, 42]],
		9 => [292, 22, 5, [6, 26, 46]],
		10 => [346, 26, 5, [6, 28, 50]],
	];

	/** Größter Text in Bytes */
	public const MAX_BYTES = 213;

	public static function svg(string $text): string {
		$matrix = self::matrix($text);
		$size = count($matrix) + 2 * self::QUIET;
		$path = '';
		foreach ($matrix as $y => $row) {
			foreach ($row as $x => $dark) {
				if ($dark) {
					$path .= 'M' . ($x + self::QUIET) . ' ' . ($y + self::QUIET) . 'h1v1h-1z';
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" shape-rendering="crispEdges">'
			. '<rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
	}

	/**
	 * Die Module des Codes, Zeile für Zeile, true = dunkel.
	 *
	 * @return list<list<bool>>
	 * @throws \InvalidArgumentException wenn der Text zu lang ist
	 */
	public static function matrix(string $text): array {
		$bytes = array_values(unpack('C*', $text) ?: []);
		$version = self::versionFor(count($bytes));
		[$total, $ecPerBlock, $blocks, $align] = self::VERSIONS[$version];
		$dataCount = $total - $ecPerBlock * $blocks;

		$codewords = self::interleave(self::dataCodewords($bytes, $version, $dataCount), $ecPerBlock, $blocks);

		$size = 17 + 4 * $version;
		$modules = array_fill(0, $size, array_fill(0, $size, false));
		$reserved = array_fill(0, $size, array_fill(0, $size, false));
		self::functionPatterns($modules, $reserved, $version, $align);
		self::placeData($modules, $reserved, $codewords);

		// Die Maske mit den wenigsten Strafpunkten wählen
		$best = null;
		$bestPenalty = PHP_INT_MAX;
		for ($mask = 0; $mask < 8; $mask++) {
			$candidate = self::applyMask($modules, $reserved, $mask);
			self::formatBits($candidate, $mask);
			$penalty = self::penalty($candidate);
			if ($penalty < $bestPenalty) {
				$bestPenalty = $penalty;
				$best = $candidate;
			}
		}
		return $best;
	}

	private static function versionFor(int $length): int {
		foreach (self::VERSIONS as $version => [$total, $ec, $blocks]) {
			$capacity = intdiv(($total - $ec * $blocks) * 8 - 4 - ($version < 10 ? 8 : 16), 8);
			if ($length <= $capacity) {
				return $version;
			}
		}
		throw new \InvalidArgumentException('Der Text ist zu lang für den QR-Code.');
	}

	/**
	 * @param list<int> $bytes
	 * @return list<int>
	 */
	private static function dataCodewords(array $bytes, int $version, int $dataCount): array {
		$bits = [0, 1, 0, 0];
		$push = static function (int $value, int $length) use (&$bits): void {
			for ($i = $length - 1; $i >= 0; $i--) {
				$bits[] = ($value >> $i) & 1;
			}
		};
		$push(count($bytes), $version < 10 ? 8 : 16);
		foreach ($bytes as $byte) {
			$push($byte, 8);
		}
		$capacity = $dataCount * 8;
		$push(0, min(4, $capacity - count($bits)));
		$push(0, (8 - count($bits) % 8) % 8);
		for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
			$push($pad, 8);
		}
		$codewords = [];
		foreach (array_chunk($bits, 8) as $chunk) {
			$codewords[] = (int)bindec(implode('', $chunk));
		}
		return $codewords;
	}

	/**
	 * Teilt die Daten in Blöcke, hängt je Block die Fehlerkorrektur an und verschränkt die Blöcke.
	 *
	 * @param list<int> $data
	 * @return list<int>
	 */
	private static function interleave(array $data, int $ecPerBlock, int $blocks): array {
		$shortLength = intdiv(count($data), $blocks);
		$longBlocks = count($data) % $blocks;
		$generator = self::generator($ecPerBlock);

		$dataBlocks = $ecBlocks = [];
		$offset = 0;
		for ($b = 0; $b < $blocks; $b++) {
			$length = $shortLength + ($b >= $blocks - $longBlocks ? 1 : 0);
			$block = array_slice($data, $offset, $length);
			$offset += $length;
			$dataBlocks[] = $block;
			$ecBlocks[] = self::remainder($block, $generator);
		}

		$result = [];
		for ($i = 0; $i <= $shortLength; $i++) {
			foreach ($dataBlocks as $block) {
				if (isset($block[$i])) {
					$result[] = $block[$i];
				}
			}
		}
		for ($i = 0; $i < $ecPerBlock; $i++) {
			foreach ($ecBlocks as $block) {
				$result[] = $block[$i];
			}
		}
		return $result;
	}

	/** Multiplikation im Körper GF(256) mit dem Polynom 0x11D */
	private static function multiply(int $x, int $y): int {
		$z = 0;
		for ($i = 7; $i >= 0; $i--) {
			$z = ($z << 1) ^ (($z >> 7) * 0x11D);
			$z ^= (($y >> $i) & 1) * $x;
		}
		return $z;
	}

	/** @return list<int> Generatorpolynom der Reed-Solomon-Korrektur, ohne den führenden Koeffizienten */
	private static function generator(int $degree): array {
		$result = array_fill(0, $degree, 0);
		$result[$degree - 1] = 1;
		$root = 1;
		for ($i = 0; $i < $degree; $i++) {
			for ($j = 0; $j < $degree; $j++) {
				$result[$j] = self::multiply($result[$j], $root);
				if ($j + 1 < $degree) {
					$result[$j] ^= $result[$j + 1];
				}
			}
			$root = self::multiply($root, 2);
		}
		return $result;
	}

	/**
	 * @param list<int> $data
	 * @param list<int> $generator
	 * @return list<int>
	 */
	private static function remainder(array $data, array $generator): array {
		$result = array_fill(0, count($generator), 0);
		foreach ($data as $byte) {
			$factor = $byte ^ array_shift($result);
			$result[] = 0;
			foreach ($generator as $i => $coefficient) {
				$result[$i] ^= self::multiply($coefficient, $factor);
			}
		}
		return $result;
	}

	/**
	 * Suchmuster, Taktlinien, Ausrichtungsmuster und die Plätze für Format und Version.
	 *
	 * @param list<list<bool>> $modules
	 * @param list<list<bool>> $reserved
	 * @param list<int> $align
	 */
	private static function functionPatterns(array &$modules, array &$reserved, int $version, array $align): void {
		$size = count($modules);
		$set = static function (int $x, int $y, bool $dark) use (&$modules, &$reserved, $size): void {
			if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
				$modules[$y][$x] = $dark;
				$reserved[$y][$x] = true;
			}
		};

		for ($i = 0; $i < $size; $i++) {
			$set(6, $i, $i % 2 === 0);
			$set($i, 6, $i % 2 === 0);
		}
		foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
			for ($dy = -4; $dy <= 4; $dy++) {
				for ($dx = -4; $dx <= 4; $dx++) {
					$distance = max(abs($dx), abs($dy));
					$set($cx + $dx, $cy + $dy, $distance !== 2 && $distance !== 4);
				}
			}
		}
		$last = count($align) - 1;
		foreach ($align as $i => $cx) {
			foreach ($align as $j => $cy) {
				// Nicht dort, wo die drei Suchmuster liegen
				if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
					continue;
				}
				for ($dy = -2; $dy <= 2; $dy++) {
					for ($dx = -2; $dx <= 2; $dx++) {
						$set($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
					}
				}
			}
		}

		// Plätze für die Formatangabe freihalten (gefüllt wird je Maske)
		for ($i = 0; $i <= 8; $i++) {
			if ($i !== 6) {
				$set(8, $i, false);
				$set($i, 8, false);
			}
		}
		for ($i = 0; $i < 8; $i++) {
			$set($size - 1 - $i, 8, false);
			$set(8, $size - 1 - $i, false);
		}
		$set(8, $size - 8, true);

		if ($version >= 7) {
			$remainder = $version;
			for ($i = 0; $i < 12; $i++) {
				$remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
			}
			$bits = $version << 12 | $remainder;
			for ($i = 0; $i < 18; $i++) {
				$dark = (($bits >> $i) & 1) === 1;
				$a = $size - 11 + $i % 3;
				$b = intdiv($i, 3);
				$set($a, $b, $dark);
				$set($b, $a, $dark);
			}
		}
	}

	/**
	 * Legt die Codewörter im Zickzack von rechts unten nach links oben ab.
	 *
	 * @param list<list<bool>> $modules
	 * @param list<list<bool>> $reserved
	 * @param list<int> $codewords
	 */
	private static function placeData(array &$modules, array $reserved, array $codewords): void {
		$size = count($modules);
		$bit = 0;
		$total = count($codewords) * 8;
		for ($right = $size - 1; $right >= 1; $right -= 2) {
			if ($right === 6) {
				$right = 5;
			}
			for ($vertical = 0; $vertical < $size; $vertical++) {
				for ($j = 0; $j < 2; $j++) {
					$x = $right - $j;
					$upward = (($right + 1) & 2) === 0;
					$y = $upward ? $size - 1 - $vertical : $vertical;
					if (!$reserved[$y][$x] && $bit < $total) {
						$modules[$y][$x] = (($codewords[$bit >> 3] >> (7 - ($bit & 7))) & 1) === 1;
						$bit++;
					}
				}
			}
		}
	}

	/**
	 * @param list<list<bool>> $modules
	 * @param list<list<bool>> $reserved
	 * @return list<list<bool>>
	 */
	private static function applyMask(array $modules, array $reserved, int $mask): array {
		foreach ($modules as $y => $row) {
			foreach ($row as $x => $dark) {
				if ($reserved[$y][$x]) {
					continue;
				}
				$invert = match ($mask) {
					0 => ($x + $y) % 2 === 0,
					1 => $y % 2 === 0,
					2 => $x % 3 === 0,
					3 => ($x + $y) % 3 === 0,
					4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
					5 => $x * $y % 2 + $x * $y % 3 === 0,
					6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
					default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
				};
				if ($invert) {
					$modules[$y][$x] = !$dark;
				}
			}
		}
		return $modules;
	}

	/**
	 * Formatangabe: Fehlerkorrektur M (Bits 00) und die Maske, zweimal abgelegt.
	 *
	 * @param list<list<bool>> $modules
	 */
	private static function formatBits(array &$modules, int $mask): void {
		$size = count($modules);
		$data = $mask;
		$remainder = $data;
		for ($i = 0; $i < 10; $i++) {
			$remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
		}
		$bits = ($data << 10 | $remainder) ^ 0x5412;
		$bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;

		for ($i = 0; $i <= 5; $i++) {
			$modules[$i][8] = $bit($i);
		}
		$modules[7][8] = $bit(6);
		$modules[8][8] = $bit(7);
		$modules[8][7] = $bit(8);
		for ($i = 9; $i < 15; $i++) {
			$modules[8][14 - $i] = $bit($i);
		}
		for ($i = 0; $i < 8; $i++) {
			$modules[8][$size - 1 - $i] = $bit($i);
		}
		for ($i = 8; $i < 15; $i++) {
			$modules[$size - 15 + $i][8] = $bit($i);
		}
		$modules[$size - 8][8] = true;
	}

	/**
	 * Strafpunkte nach der Norm: lange Läufe, Blöcke, Muster wie das Suchmuster, Ungleichgewicht.
	 *
	 * @param list<list<bool>> $modules
	 */
	private static function penalty(array $modules): int {
		$size = count($modules);
		$penalty = 0;
		$lines = $modules;
		for ($x = 0; $x < $size; $x++) {
			$lines[] = array_column($modules, $x);
		}
		foreach ($lines as $line) {
			$run = 1;
			for ($i = 1; $i <= $size; $i++) {
				if ($i < $size && $line[$i] === $line[$i - 1]) {
					$run++;
					continue;
				}
				if ($run >= 5) {
					$penalty += $run - 2;
				}
				$run = 1;
			}
			$text = implode('', array_map(static fn (bool $dark): string => $dark ? '1' : '0', $line));
			$penalty += 40 * (substr_count($text, '10111010000') + substr_count($text, '00001011101'));
		}
		$dark = 0;
		for ($y = 0; $y < $size; $y++) {
			for ($x = 0; $x < $size; $x++) {
				$dark += $modules[$y][$x] ? 1 : 0;
				if ($x + 1 < $size && $y + 1 < $size
					&& $modules[$y][$x] === $modules[$y][$x + 1]
					&& $modules[$y][$x] === $modules[$y + 1][$x]
					&& $modules[$y][$x] === $modules[$y + 1][$x + 1]) {
					$penalty += 3;
				}
			}
		}
		$penalty += 10 * intdiv((int)abs($dark * 20 - $size * $size * 10), $size * $size);
		return $penalty;
	}
}
