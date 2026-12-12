<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Duty;
use OCA\Mitmachen\Db\PersonMapper;
use OCA\Mitmachen\Db\AppointmentMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;

/**
 * Liest einen Dienstplan aus einer Tabelle ein. Erwartet wird die Tabelle als
 * Markdown, so wie sie aus Excel herauskommt:
 *
 *   | Datum | Uhrzeit | Titel | Besonderheiten | Technik | Kasse | Farbe |
 *
 * Jede Zeile ist ein Termin. Die Titelspalte darf auch „Termin“, „Bezeichnung“,
 * „Anlass“ oder „Sonn-/Feiertag“ heißen, die Spalte für Besonderheiten auch
 * „Bemerkung“ oder „Hinweis“. Alle anderen Spalten sind Dienste. In einer
 * Dienst-Spalte heißt
 *   ein Name            eingetragen (mehrere mit „;“ getrennt, „Name?“ = noch unsicher)
 *   „ohne“              der Dienst wird nicht gebraucht
 *   Smiley oder leer    offen
 */
class RosterImport {
	use TTransactional;

	/** Leere Felder sind offene Dienste */
	public const EMPTY_OPEN = 'offen';
	/** Leere Felder heißen: Der Dienst wird nicht gebraucht */
	public const EMPTY_NONE = 'nicht-noetig';

	private const MONTHS = [
		'jan' => 1, 'feb' => 2, 'mär' => 3, 'mar' => 3, 'mrz' => 3, 'apr' => 4, 'mai' => 5, 'jun' => 6,
		'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'dez' => 12,
	];

	public function __construct(
		private RosterService $roster,
		private AppointmentMapper $appointments,
		private PersonMapper $persons,
		private IDBConnection $db,
	) {
	}

	/** Das Jahr aus der Überschrift über der Tabelle, zum Beispiel „**2027: …“ */
	public static function guessYear(string $markdown): ?int {
		foreach (preg_split('/\R/u', $markdown) ?: [] as $line) {
			if (str_starts_with(ltrim($line), '|')) {
				break;
			}
			if (preg_match('/\b(20\d\d)\b/', $line, $m) === 1) {
				return (int)$m[1];
			}
		}
		return null;
	}

	/**
	 * @return array{duties: list<string>, rows: list<array>, notices: list<string>}
	 * @throws \InvalidArgumentException wenn die Tabelle nicht zu erkennen ist
	 */
	public static function parse(string $markdown, int $year, string $emptyMeans = self::EMPTY_OPEN): array {
		$columns = null;
		$duties = [];
		$rows = [];
		$notices = [];

		foreach (preg_split('/\R/u', $markdown) ?: [] as $index => $line) {
			$line = trim($line);
			if (!str_starts_with($line, '|')) {
				continue;
			}
			$cells = array_map(self::text(...), preg_split('/(?<!\\\\)\|/', trim($line, '|')) ?: []);
			if ($columns === null) {
				$columns = [];
				foreach ($cells as $i => $head) {
					$role = self::role($head);
					$columns[$i] = $role ?? ['duty', $head];
					if ($role === null && $head !== '') {
						$duties[] = $head;
					}
				}
				if (!in_array('date', $columns, true)) {
					throw new \InvalidArgumentException('Die Tabelle hat keine Spalte „Datum“.');
				}
				continue;
			}
			if ($cells !== [] && array_filter($cells, static fn (string $c): bool => preg_match('/^:?-+:?$/', $c) !== 1) === []) {
				continue;
			}

			$byRole = ['date' => '', 'time' => '', 'title' => '', 'notes' => '', 'color' => ''];
			$dutyCells = [];
			foreach ($columns as $i => $role) {
				$value = $cells[$i] ?? '';
				if (is_array($role)) {
					if ($role[1] !== '') {
						$dutyCells[$role[1]] = $value;
					}
				} else {
					$byRole[$role] = $value;
				}
			}
			$where = 'Zeile ' . ($index + 1);

			if ($byRole['date'] === '') {
				// Fortsetzung der Zeile darüber, zum Beispiel „(Oculi)“
				$last = array_key_last($rows);
				if ($last !== null) {
					foreach (['title', 'notes'] as $field) {
						if ($byRole[$field] !== '') {
							$rows[$last][$field] = trim(($rows[$last][$field] ?? '') . ' ' . $byRole[$field]);
						}
					}
				}
				if (array_filter($dutyCells, static fn (string $c): bool => preg_match('/[\p{L}\p{N}]/u', $c) === 1) !== []) {
					$notices[] = "$where: Einträge in einer Zeile ohne Datum wurden übergangen.";
				}
				continue;
			}

			$date = self::date($byRole['date'], $year, $where, $notices);
			if ($date === null) {
				$notices[] = "$where: Datum „{$byRole['date']}“ nicht verstanden, Zeile übergangen.";
				continue;
			}
			$time = null;
			if ($byRole['time'] !== '') {
				if (preg_match('/^(\d{1,2})[:.](\d{2})$/', $byRole['time'], $m) === 1 && (int)$m[1] < 24 && (int)$m[2] < 60) {
					$time = sprintf('%02d:%02d', $m[1], $m[2]);
				} else {
					$notices[] = "$where: Uhrzeit „{$byRole['time']}“ nicht verstanden, ohne Uhrzeit eingelesen.";
				}
			}

			$row = [
				'date' => $date,
				'time' => $time,
				'title' => $byRole['title'],
				'notes' => $byRole['notes'],
				'color' => mb_strtolower($byRole['color']),
				'cells' => [],
			];
			foreach ($dutyCells as $duty => $value) {
				$cell = ['state' => 'open', 'people' => []];
				if ($value === '') {
					$cell['state'] = $emptyMeans === self::EMPTY_NONE ? 'none' : 'open';
				} elseif (preg_match('/[\p{L}\p{N}]/u', $value) !== 1) {
					// Nur ein Smiley oder Zeichen: Hier wird noch jemand gesucht.
				} elseif (mb_strtolower($value) === 'ohne') {
					$cell['state'] = 'none';
				} elseif (self::isRemark($value)) {
					$row['notes'] = trim($row['notes'] . ' · ' . $value, ' ·');
					$notices[] = "$where, $duty: „{$value}“ ist kein Name und steht jetzt bei den Besonderheiten.";
				} else {
					foreach (self::names($value) as $name) {
						$unsure = str_ends_with($name, '?');
						$name = trim(rtrim($name, '?'));
						if ($name !== '') {
							$cell['people'][] = ['name' => $name, 'note' => $unsure ? 'noch unsicher' : ''];
						}
					}
					$cell['state'] = $cell['people'] === [] ? 'open' : 'filled';
				}
				$row['cells'][$duty] = $cell;
			}
			$rows[] = $row;
		}

		if ($columns === null) {
			throw new \InvalidArgumentException('Keine Tabelle gefunden. Erwartet wird eine Markdown-Tabelle mit der Spalte „Datum“.');
		}
		return ['duties' => $duties, 'rows' => $rows, 'notices' => $notices];
	}

	/**
	 * Schreibt das Gelesene in den Dienstplan. Termine, die es am selben
	 * Tag zur selben Uhrzeit schon gibt, bleiben unverändert.
	 *
	 * @param array{duties: list<string>, rows: list<array>, notices: list<string>} $parsed
	 * @param bool $replace vorher alle Termine des Jahres löschen
	 * @return array{removed: int, created: int, skipped: int, entries: int, persons: int}
	 */
	public function apply(array $parsed, int $year, bool $replace): array {
		return $this->atomic(function () use ($parsed, $year, $replace): array {
			$stats = ['removed' => 0, 'created' => 0, 'skipped' => 0, 'entries' => 0, 'persons' => 0];
			if ($replace) {
				foreach ($this->appointments->findBetween("$year-01-01", "$year-12-31") as $old) {
					$this->roster->deleteAppointment($old->getId());
					$stats['removed']++;
				}
			}

			/** @var array<string, Duty> $duties */
			$duties = [];
			foreach ($this->roster->allDuties() as $duty) {
				$duties[mb_strtolower($duty->getName())] = $duty;
			}
			foreach ($parsed['duties'] as $name) {
				$duties[mb_strtolower($name)] ??= $this->roster->saveDuty(null, $name, 0, '');
			}

			foreach ($parsed['rows'] as $row) {
				if ($this->appointments->findAt($row['date'], $row['time']) !== null) {
					$stats['skipped']++;
					continue;
				}
				$appointment = $this->roster->saveAppointment(null, $row['date'], $row['time'] ?? '', $row['title'], $row['notes'], $row['color']);
				$stats['created']++;
				foreach ($row['cells'] as $dutyName => $cell) {
					$duty = $duties[mb_strtolower($dutyName)];
					if ($cell['state'] === 'none') {
						$this->roster->setNeeded($appointment->getId(), $duty->getId(), false);
					}
					foreach ($cell['people'] as $entry) {
						$person = $this->persons->findByName($entry['name']);
						if ($person === null) {
							$person = $this->roster->createPerson($entry['name']);
							$stats['persons']++;
						}
						$this->roster->put($appointment, $duty, null, $person, $entry['note']);
						$stats['entries']++;
					}
				}
			}
			return $stats;
		}, $this->db);
	}

	/** @return list<string> mehrere Namen in einem Feld sind mit „;“ getrennt */
	private static function names(string $value): array {
		return preg_split('/\s*;\s*/u', $value) ?: [];
	}

	/** Ein Name hat höchstens drei Wörter. Alles Längere ist eine Bemerkung. */
	private static function isRemark(string $value): bool {
		foreach (self::names($value) as $name) {
			if (count(preg_split('/\s+/u', trim($name)) ?: []) > 3) {
				return true;
			}
		}
		return false;
	}

	/** Bedeutung einer Spalte nach ihrer Überschrift; null ist ein Dienst */
	private static function role(string $head): ?string {
		$h = mb_strtolower($head);
		return match (true) {
			$h === 'datum' => 'date',
			$h === 'uhrzeit', $h === 'zeit' => 'time',
			in_array($h, ['titel', 'termin', 'bezeichnung', 'anlass'], true),
			str_contains($h, 'feiertag'), str_contains($h, 'sonntag') => 'title',
			str_starts_with($h, 'besonderheit'), str_starts_with($h, 'bemerkung'), str_starts_with($h, 'hinweis') => 'notes',
			$h === 'farbe' => 'color',
			default => null,
		};
	}

	/** „10.1.“, „07.2.“, „28.Feb“ oder „3.1.26“ als „2027-01-10“ */
	private static function date(string $text, int $year, string $where, array &$notices): ?string {
		if (preg_match('/^(\d{1,2})\.\s*(\d{1,2}|\p{L}+)\.?\s*(\d{2}|\d{4})?\.?$/u', $text, $m) !== 1) {
			return null;
		}
		$month = ctype_digit($m[2]) ? (int)$m[2] : (self::MONTHS[mb_strtolower(mb_substr($m[2], 0, 3))] ?? 0);
		if (!checkdate($month, (int)$m[1], $year)) {
			return null;
		}
		if (($m[3] ?? '') !== '' && (int)$m[3] % 100 !== $year % 100) {
			$notices[] = "$where: Im Datum „{$text}“ steht ein anderes Jahr. Eingelesen für $year.";
		}
		return sprintf('%04d-%02d-%02d', $year, $month, (int)$m[1]);
	}

	/** Zellentext ohne Markdown-Zeichen und Anführungszeichen am Rand */
	private static function text(string $raw): string {
		$text = (string)preg_replace('/\\\\([\\\\`*_{}\[\]()#+\-.!|])/', '$1', $raw);
		$text = trim((string)preg_replace('/\s+/u', ' ', $text));
		if (mb_strlen($text) >= 2 && str_starts_with($text, '"') && str_ends_with($text, '"')) {
			$text = trim(substr($text, 1, -1));
		}
		return $text;
	}
}
