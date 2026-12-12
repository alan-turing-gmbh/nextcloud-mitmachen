<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCP\IUserManager;

/**
 * Einlesen von Dateien: Dienstplan-Tabelle, Termine und die Übernahme aus der
 * bisherigen Mitmach-App. Dieselben Regeln für die Kommandozeile (lib/Command)
 * und für das Hochladen unter Verwaltung → Mitmachen. Mit $probe wird nur gelesen
 * und berichtet, nichts gespeichert.
 */
class Einlesen {
	public function __construct(
		private RosterImport $rosterImport,
		private RosterService $roster,
		private EventService $events,
		private IUserManager $users,
		private AskService $asks,
		private LegacyImport $legacy,
	) {
	}

	/**
	 * Dienstplan aus einer Markdown-Tabelle, wie sie aus Excel kommt.
	 *
	 * @param ?int $year Jahr der Termine; ohne Angabe aus der Überschrift der Datei
	 * @param string $empty RosterImport::EMPTY_OPEN oder EMPTY_NONE
	 * @param list<string> $groups „Dienst=Gruppe“: diesen Dienst nur für die Gruppe
	 */
	public function dienstplan(string $text, ?int $year, bool $replace, string $empty, array $groups, bool $probe): Bericht {
		$b = new Bericht();
		$year ??= RosterImport::guessYear($text) ?? 0;
		if ($year < 2000 || $year > 2100) {
			$b->fehler('Bitte das Jahr angeben, zum Beispiel 2027. In der Überschrift der Datei steht keines.');
			return $b;
		}
		if (!in_array($empty, [RosterImport::EMPTY_OPEN, RosterImport::EMPTY_NONE], true)) {
			$b->fehler('Leere Felder sind entweder „offen“ oder „nicht-noetig“.');
			return $b;
		}
		try {
			$parsed = RosterImport::parse($text, $year, $empty);
		} catch (\InvalidArgumentException $e) {
			$b->fehler($e->getMessage());
			return $b;
		}
		$open = $filled = $none = 0;
		foreach ($parsed['rows'] as $row) {
			foreach ($row['cells'] as $cell) {
				$open += (int)($cell['state'] === 'open');
				$filled += (int)($cell['state'] === 'filled');
				$none += (int)($cell['state'] === 'none');
			}
		}
		$b->info(sprintf('Gelesen für %d – %s: %d, Dienste: %s', $year, $this->roster->begriffe()->many(), count($parsed['rows']), implode(', ', $parsed['duties'])));
		$b->info(sprintf('Dienste besetzt: %d, offen: %d, nicht gebraucht: %d', $filled, $open, $none));
		foreach ($parsed['notices'] as $notice) {
			$b->info('  Hinweis – ' . $notice);
		}
		if ($probe) {
			$b->info('Probelauf: nichts gespeichert.');
			return $b;
		}
		try {
			$stats = $this->rosterImport->apply($parsed, $year, $replace);
			$b->info(sprintf(
				'Gespeichert – %s neu: %d, schon vorhanden: %d, vorher gelöscht: %d; Einträge: %d, neue Personen ohne Konto: %d.',
				$this->roster->begriffe()->many(), $stats['created'], $stats['skipped'], $stats['removed'], $stats['entries'], $stats['persons'],
			));
			foreach ($groups as $pair) {
				[$name, $group] = array_map('trim', explode('=', $pair, 2) + [1 => '']);
				$found = false;
				foreach ($this->roster->allDuties() as $duty) {
					if (mb_strtolower($duty->getName()) === mb_strtolower($name)) {
						$this->roster->saveDuty($duty->getId(), $duty->getName(), $duty->getSortOrder(), $group);
						$b->info("Dienst „{$duty->getName()}“: nur für die Gruppe „{$group}“.");
						$found = true;
					}
				}
				if (!$found) {
					$b->fehler("Den Dienst „{$name}“ gibt es nicht.");
					return $b;
				}
			}
		} catch (RosterException $e) {
			$b->fehler($e->getMessage());
		}
		return $b;
	}

	/** Termine und ihre Posten aus JSON; Termine mit schon vergebenem Kurznamen bleiben unberührt */
	public function termine(string $text, bool $probe): Bericht {
		$b = new Bericht();
		try {
			$parsed = EventImport::parse($text);
		} catch (\InvalidArgumentException $e) {
			$b->fehler($e->getMessage());
			return $b;
		}
		$created = $existing = $failed = $asked = 0;
		$seen = [];
		foreach ($parsed as $entry) {
			$slug = strtolower(trim((string)($entry['event']['slug'] ?? '')));
			if ($slug !== '' && ($this->events->slugTaken($slug) || isset($seen[$slug]))) {
				$existing++;
				continue;
			}
			$seen[$slug] = true;
			$problems = $entry['problems'];
			foreach (['contact_uid' => 'Ansprechperson', 'deputy_uid' => 'Vertretung'] as $field => $label) {
				$uid = $entry['event'][$field];
				if ($uid !== null && !$this->users->userExists((string)$uid)) {
					$b->hinweis("{$slug}: {$label} „{$uid}“ gibt es in der Nextcloud nicht, bleibt leer.");
					$entry['event'][$field] = null;
				}
			}
			if ($problems === []) {
				[, $errors] = EventRules::event($entry['event'], fn (string $s): bool => false);
				foreach ($entry['items'] as $i => $item) {
					foreach (EventRules::item($item)[1] as $field => $codes) {
						$errors['Posten ' . ($i + 1) . ' ' . $field] = $codes;
					}
				}
				foreach ($errors as $field => $codes) {
					$problems[] = $field . ': ' . implode(', ', $codes);
				}
			}
			if ($problems !== []) {
				$failed++;
				$b->fehler(($slug === '' ? '(ohne Kurzname)' : $slug) . ': ' . implode('; ', $problems));
				continue;
			}
			$event = null;
			if (!$probe) {
				try {
					$event = $this->events->create($entry['event'], $entry['items']);
				} catch (InvalidInput $e) {
					$failed++;
					$b->fehler("{$slug}: {$e->getMessage()}");
					continue;
				}
			}
			$created++;
			// Wer für die Veranstaltung angefragt ist
			foreach ($entry['asked'] as $who) {
				if (!$this->users->userExists($who['uid'])) {
					$b->hinweis("{$slug}: Das angefragte Konto „{$who['uid']}“ gibt es in der Nextcloud nicht, übersprungen.");
					continue;
				}
				if ($event !== null) {
					$this->asks->ask($event, $who['uid'], $who['hint'], null);
				}
				$asked++;
			}
		}
		$b->info(($probe ? 'Probe, nichts gespeichert. Neu wären: ' : 'Angelegt: ') . $created
			. ', schon vorhanden: ' . $existing . ($asked > 0 ? ', Anfragen: ' . $asked : '') . ($failed > 0 ? ', fehlerhaft: ' . $failed : ''));
		return $b;
	}

	/** Export der bisherigen Mitmach-App: Veranstaltungen, Posten und Zusagen; ein zweiter Lauf legt nichts doppelt an */
	public function alt(string $text, bool $probe): Bericht {
		$b = new Bericht();
		try {
			$events = LegacyImport::parse($text);
		} catch (\InvalidArgumentException $e) {
			$b->fehler($e->getMessage());
			return $b;
		}
		$report = $this->legacy->run($events, $probe);
		foreach ($report['problems'] as $problem) {
			$b->hinweis($problem);
		}
		$b->info(($probe ? 'Probe, nichts gespeichert. Neu wären: ' : 'Übernommen: ')
			. $report['events_new'] . ' Veranstaltungen, ' . $report['signups_new'] . ' Zusagen. Schon vorhanden: '
			. $report['events_known'] . ' Veranstaltungen, ' . $report['signups_known'] . ' Zusagen.');
		return $b;
	}
}
