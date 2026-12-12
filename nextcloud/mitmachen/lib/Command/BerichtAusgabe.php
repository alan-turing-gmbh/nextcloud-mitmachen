<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Command;

use OCA\Mitmachen\Service\Bericht;
use Symfony\Component\Console\Output\OutputInterface;

/** Gibt einen Bericht des Einlesens auf der Kommandozeile aus und liefert den Rückgabewert */
trait BerichtAusgabe {
	private function ausgeben(Bericht $bericht, OutputInterface $output): int {
		foreach ($bericht->zeilen() as [$art, $text]) {
			$output->writeln(match ($art) {
				Bericht::FEHLER => '<error>' . $text . '</error>',
				Bericht::HINWEIS => '<comment>' . $text . '</comment>',
				default => $text,
			});
		}
		return $bericht->ok() ? 0 : 1;
	}

	/** Inhalt der Datei oder der Standardeingabe („-“); null, wenn sie sich nicht lesen lässt */
	private function lesen(string $path, OutputInterface $output): ?string {
		$text = $path === '-' ? stream_get_contents(STDIN) : @file_get_contents($path);
		if ($text === false) {
			$output->writeln("<error>Die Datei „{$path}“ lässt sich nicht lesen.</error>");
			return null;
		}
		return $text;
	}
}
