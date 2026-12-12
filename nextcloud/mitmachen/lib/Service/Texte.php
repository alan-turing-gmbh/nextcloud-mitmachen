<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\Signup;

/**
 * Alle Texte der E-Mails und der Kurzangaben („Stand“, „Es fehlt noch“) an
 * einem Ort. Anrede: „Sie“. Die Texte der öffentlichen Seiten stehen in
 * frontend/src/texte.ts. Name der Organisation und Gruß kommen als
 * {@see Absender} aus den Einstellungen.
 */
final class Texte {

	/** Was wurde zugesagt? „2 Personen“, „1 Kuchen (Apfelkuchen)“, „Interesse gemeldet“ */
	public static function umfang(Item $item, int $count, ?string $what): string {
		if ($item->getKind() === 'team') {
			return 'Interesse gemeldet';
		}
		$menge = in_array($item->getKind(), ['attend', 'help'], true)
			? ($count === 1 ? '1 Person' : $count . ' Personen')
			: trim($count . ' ' . ($item->getUnit() ?? ''));
		return $what !== null ? $menge . ' (' . $what . ')' : $menge;
	}

	public static function wann(Event $event): string {
		return Zeit::dateLong($event->getStartsAt()) . ', ' . Zeit::time($event->getStartsAt()) . ' Uhr';
	}

	/** Von wann bis wann, wie auf der öffentlichen Seite: „Samstag, 3. Oktober 2027, 15 bis 17 Uhr“ */
	public static function zeitraum(Event $event): string {
		$start = $event->getStartsAt();
		$end = $event->getEndsAt();
		if ($end <= $start) {
			return self::wann($event);
		}
		if (Zeit::dayKey($start) === Zeit::dayKey($end)) {
			return Zeit::dateLong($start) . ', ' . Zeit::time($start) . ' bis ' . Zeit::time($end) . ' Uhr';
		}
		return self::wann($event) . ' bis ' . Zeit::dateLong($end) . ', ' . Zeit::time($end) . ' Uhr';
	}

	public static function postenZeile(Item $item): string {
		$slot = Zeit::slot($item->getSlotStartsAt(), $item->getSlotEndsAt());
		return $slot === null ? $item->getTitle() : $item->getTitle() . ', ' . $slot;
	}

	private static function gruss(Absender $von): string {
		return "Herzliche Grüße\n" . $von->gruss . "\n";
	}

	private static function fusszeile(string $link, Absender $von): string {
		return "--\n" . $von->name . "\n\n"
			. "Sie erhalten diese E-Mail, weil Sie bei Ihrer Zusage Ihre E-Mail-Adresse\n"
			. "angegeben haben. Abmelden und Ihre Daten löschen:\n"
			. $link . "\n";
	}

	private static function ort(Event $event): string {
		return $event->getLocation() === null ? '' : "\n  " . $event->getLocation();
	}

	private static function rueckfragen(Event $event): string {
		return $event->getPhone() === null ? '' : "\nRückfragen: " . $event->getPhone() . "\n";
	}

	/** Die Angaben zur Zusage, eingerückt: Veranstaltung, Zeit, Ort, Posten */
	private static function block(Signup $signup, Item $item, Event $event): string {
		return '  ' . $event->getTitle() . "\n"
			. '  ' . self::wann($event) . self::ort($event) . "\n"
			. '  ' . self::postenZeile($item) . ': ' . self::umfang($item, $signup->getCount(), $signup->getWhat()) . "\n";
	}

	// Bestätigung an Zusagende

	public static function bestaetigungBetreff(Item $item, Event $event): string {
		return 'Ihre Zusage: ' . $item->getTitle() . ' – ' . $event->getTitle();
	}

	public static function bestaetigungText(Signup $signup, Item $item, Event $event, string $link, Absender $von): string {
		$danach = $item->getKind() === 'team'
			? 'Das Team meldet sich bei Ihnen.'
			: 'Zwei Tage vorher erinnern wir Sie noch einmal per E-Mail.';
		return 'Guten Tag ' . $signup->getName() . ",\n\n"
			. "vielen Dank! Ihre Zusage ist eingetragen.\n\n"
			. self::block($signup, $item, $event)
			. self::rueckfragen($event) . "\n"
			. "Zusage rückgängig machen:\n"
			. $link . "\n\n"
			. $danach . "\n\n"
			. self::gruss($von) . "\n"
			. self::fusszeile($link, $von);
	}

	// Erinnerung an Zusagende

	public static function erinnerungBetreff(Item $item, Event $event): string {
		return 'Erinnerung: ' . $item->getTitle() . ' – ' . $event->getTitle();
	}

	public static function erinnerungText(Signup $signup, Item $item, Event $event, string $link, Absender $von): string {
		return 'Guten Tag ' . $signup->getName() . ",\n\n"
			. "wir freuen uns auf Sie! Zur Erinnerung an Ihre Zusage:\n\n"
			. self::block($signup, $item, $event)
			. self::rueckfragen($event) . "\n"
			. "Falls Sie doch nicht können, sagen Sie bitte hier ab:\n"
			. $link . "\n\n"
			. self::gruss($von) . "\n"
			. self::fusszeile($link, $von);
	}

	// Stand eines Postens (wie auf der Webseite)

	/** @param array{taken: int, signups: int} $status */
	public static function stand(Item $item, array $status): string {
		$n = $status['taken'];
		$s = $status['signups'];
		$t = $item->getTarget();
		return match ($item->getKind()) {
			'attend' => $t === null
				? $n . ' ' . ($n === 1 ? 'Person kommt' : 'Personen kommen')
				: $n . ' von ' . $t . ' Plätzen vergeben',
			'bring' => $t === null
				? $s . ' ' . ($s === 1 ? 'Zusage' : 'Zusagen')
				: trim($n . ' von ' . $t . ' ' . ($item->getUnit() ?? '')) . ' zugesagt',
			'help' => $t === null
				? $n . ' ' . ($n === 1 ? 'Person hilft' : 'Personen helfen') . ' mit'
				: $n . ' von ' . $t . ' Personen zugesagt',
			default => $s . ' ' . ($s === 1 ? 'Rückmeldung' : 'Rückmeldungen'),
		};
	}

	// Benachrichtigung an Ansprechperson und Vertretung

	public static function neueZusageBetreff(Item $item, Event $event): string {
		return 'Neue Zusage: ' . $item->getTitle() . ' – ' . $event->getTitle();
	}

	public static function absageBetreff(Item $item, Event $event): string {
		return 'Absage: ' . $item->getTitle() . ' – ' . $event->getTitle();
	}

	/** @param array{taken: int, signups: int} $status */
	public static function neueZusageText(Signup $signup, Item $item, Event $event, array $status, string $link): string {
		$kontakt = $signup->getContact() !== null
			? '  Kontakt:   ' . $signup->getContact() . ' (Einwilligung am ' . self::datum($signup->getConsentAt()) . ")\n"
			: '';
		$nachricht = $signup->getMessage() !== null ? '  Nachricht: ' . $signup->getMessage() . "\n" : '';
		$vomTeam = $signup->isByTeam() ? "  (vom Team eingetragen)\n" : '';

		return "Guten Tag,\n\n"
			. 'es gibt eine neue Zusage für „' . $event->getTitle() . "“:\n\n"
			. '  Posten:    ' . self::postenZeile($item) . "\n"
			. '  Name:      ' . $signup->getName() . "\n"
			. '  Zusage:    ' . self::umfang($item, $signup->getCount(), $signup->getWhat()) . "\n"
			. $kontakt . $nachricht . $vomTeam . "\n"
			. 'Stand jetzt: ' . self::stand($item, $status) . ".\n\n"
			. "Alle Zusagen im Team-Bereich:\n"
			. $link . "\n\n"
			. self::teamFusszeile($event, $link);
	}

	/**
	 * Die Zusage ist bei Versand schon gelöscht, die Angaben kommen deshalb einzeln.
	 *
	 * @param array{taken: int, signups: int} $status
	 */
	public static function absageText(string $name, int $count, ?string $what, bool $byTeam, Item $item, Event $event, array $status, string $link): string {
		$wer = $byTeam ? ' (vom Team zurückgenommen)' : '';
		return "Guten Tag,\n\n"
			. $name . ' hat für „' . $event->getTitle() . '“ abgesagt' . $wer . ":\n\n"
			. '  Posten:    ' . self::postenZeile($item) . "\n"
			. '  Zusage:    ' . self::umfang($item, $count, $what) . "\n\n"
			. 'Stand jetzt: ' . self::stand($item, $status) . ".\n\n"
			. "Alle Zusagen im Team-Bereich:\n"
			. $link . "\n\n"
			. self::teamFusszeile($event, $link);
	}

	private static function teamFusszeile(Event $event, string $link): string {
		return "--\n"
			. "Sie erhalten diese E-Mail als Ansprechperson oder Vertretung für\n"
			. '„' . $event->getTitle() . '“. Abbestellen: Tragen Sie dort im Team-Bereich eine' . "\n"
			. 'andere Person ein: ' . $link . "\n";
	}

	private static function datum(?int $timestamp): string {
		return $timestamp === null ? '?' : Zeit::dateNumeric($timestamp);
	}

	// Anfragen an bestimmte Personen

	/** Rückmeldung in Kurzform: „?“, „dabei“, „Kuchen backen“, „kann nicht“ */
	public static function rueckmeldung(string $state, ?string $answer): string {
		return match ($state) {
			Ask::YES => $answer ?? 'dabei',
			Ask::NO => 'kann nicht',
			default => '?',
		};
	}

	/**
	 * Was eine angefragte Person macht, für Listen: „noch keine Rückmeldung“,
	 * „Kuchen backen · Aufbau“, „dabei“, „kann nicht“.
	 *
	 * @param list<string> $posts übernommene Posten
	 */
	public static function werMacht(string $state, ?string $answer, array $posts): string {
		if ($state === Ask::NO) {
			return 'kann nicht';
		}
		if ($state !== Ask::YES) {
			return 'noch keine Rückmeldung';
		}
		$parts = $answer === null ? $posts : [$answer, ...$posts];
		return $parts === [] ? 'dabei' : implode(' · ', $parts);
	}

	/**
	 * Dasselbe aus Sicht der Person selbst, für das Widget und ihre Liste:
	 * „Bitte zurückmelden“, „Dabei: Kuchen backen · Aufbau“, „Abgesagt“.
	 *
	 * @param list<string> $posts übernommene Posten
	 */
	public static function anfrageStand(string $state, ?string $answer, array $posts): string {
		if ($state === Ask::NO) {
			return 'Abgesagt';
		}
		if ($state !== Ask::YES) {
			return 'Bitte zurückmelden';
		}
		$parts = $answer === null ? $posts : [$answer, ...$posts];
		return $parts === [] ? 'Dabei' : 'Dabei: ' . implode(' · ', $parts);
	}

	/** Name mit dem, was zugesagt ist, soweit es mehr als „1“ ist: „Anna Beispiel (2 Kuchen, Apfel)“ */
	public static function nameMitUmfang(Signup $signup, Item $item): string {
		$details = [];
		if ($signup->getCount() > 1 && $item->getKind() !== 'team') {
			$details[] = self::umfang($item, $signup->getCount(), null);
		}
		if ($signup->getWhat() !== null) {
			$details[] = $signup->getWhat();
		}
		$name = $signup->getName() ?? '(Name gelöscht)';
		return $details === [] ? $name : $name . ' (' . implode(', ', $details) . ')';
	}

	/**
	 * Kopiertext „Wer macht was“ für den Kreis der Beteiligten: je Posten die
	 * Namen und was noch offen ist, dann je angefragte Person ihre Rückmeldung.
	 * Teilnehmen ist kein Posten und fehlt hier.
	 *
	 * @param list<array{0: Item, 1: array{remaining: ?int, open: bool}, 2: list<Signup>}> $posts Posten, Stand, Zusagen
	 * @param list<array{name: string, state: string, answer: ?string}> $asks
	 */
	public static function werMachtWas(Event $event, array $posts, array $asks): string {
		$ganztags = Zeit::local($event->getStartsAt())->format('H:i') === '00:00';
		$blocks = [$event->getTitle() . "\n" . ($ganztags ? Zeit::dateLong($event->getStartsAt()) : self::wann($event))];

		$lines = [];
		foreach ($posts as [$item, $status, $signups]) {
			if ($item->getKind() === 'attend') {
				continue;
			}
			$names = array_map(static fn (Signup $s): string => self::nameMitUmfang($s, $item), $signups);
			$offen = null;
			if ($status['open']) {
				$offen = $status['remaining'] === null
					? ($names === [] ? 'noch offen' : null)
					: 'noch offen: ' . self::umfang($item, $status['remaining'], null);
			}
			$rest = array_filter([implode(', ', $names), $offen], static fn (?string $t): bool => $t !== null && $t !== '');
			$lines[] = self::postenZeile($item) . ': ' . ($rest === [] ? 'niemand' : implode(' · ', $rest));
		}
		if ($lines !== []) {
			$blocks[] = implode("\n", $lines);
		}
		if ($asks !== []) {
			$blocks[] = implode("\n", array_map(
				static fn (array $a): string => $a['name'] . ': ' . self::rueckmeldung($a['state'], $a['answer']),
				$asks,
			));
		}
		return implode("\n\n", $blocks);
	}

	public static function rueckmeldungBetreff(Event $event): string {
		return 'Rückmeldung: ' . $event->getTitle();
	}

	/**
	 * Nachricht an Ansprechperson und Vertretung: Eine angefragte Person hat sich zurückgemeldet.
	 *
	 * @param list<string> $released Posten, die mit der Absage wieder frei geworden sind
	 */
	public static function rueckmeldungText(string $name, string $state, ?string $answer, array $released, int $answered, int $total, Event $event, string $link): string {
		$zeilen = $state === Ask::NO
			? "  Rückmeldung: kann nicht\n"
			: "  Rückmeldung: ist dabei\n" . ($answer !== null ? '  Übernimmt:   ' . $answer . "\n" : '');
		$frei = $released === [] ? '' : '  Wieder frei: ' . implode(', ', $released) . "\n";
		return "Guten Tag,\n\n"
			. $name . ' hat sich für „' . $event->getTitle() . '“ (' . Zeit::dateLong($event->getStartsAt()) . ") zurückgemeldet:\n\n"
			. $zeilen . $frei . "\n"
			. 'Stand jetzt: ' . $answered . ' von ' . $total . ' Angefragten ' . ($answered === 1 ? 'hat' : 'haben') . " sich zurückgemeldet.\n\n"
			. "Alle Rückmeldungen im Team-Bereich:\n"
			. $link . "\n\n"
			. self::teamFusszeile($event, $link);
	}

	// Nachricht an eine angefragte Person

	public static function anfrageBetreff(Event $event): string {
		return 'Bitte um Rückmeldung: ' . $event->getTitle();
	}

	/** @param ?string $by Name der Person, die angefragt hat */
	public static function anfrageText(string $name, ?string $hint, ?string $by, Event $event, string $link, Absender $von): string {
		$ort = $event->getLocation() !== null ? '  Wo:    ' . $event->getLocation() . "\n" : '';
		$vorschlag = $hint !== null ? '  Vorschlag für Sie: ' . $hint . "\n" : '';
		$wer = $by !== null ? $by . ' hat Sie' : 'Sie wurden';
		return 'Guten Tag ' . $name . ",\n\n"
			. $wer . ' für „' . $event->getTitle() . "“ angefragt:\n\n"
			. '  Wann:  ' . self::wann($event) . "\n"
			. $ort . $vorschlag . "\n"
			. "Bitte melden Sie zurück, ob Sie dabei sind und was Sie übernehmen:\n"
			. $link . "\n\n"
			. "Die Anfrage steht auch auf Ihrer Startseite der Nextcloud unter „Anfragen an mich“.\n"
			. self::rueckfragen($event) . "\n"
			. self::gruss($von);
	}

	// Kopiertext „Es fehlt noch“ (Abkündigung, Aushang, Messenger)

	/** @param list<string> $missing */
	public static function esFehltNoch(Event $event, array $missing, string $url): string {
		$wann = Zeit::dateLong($event->getStartsAt());
		if ($missing === []) {
			return 'Für „' . $event->getTitle() . '“ (' . $wann . ') ist alles da. Vielen Dank an alle, die mitmachen!';
		}
		$tel = $event->getPhone() !== null ? ' oder telefonisch unter ' . $event->getPhone() : '';
		return 'Für „' . $event->getTitle() . '“ (' . $wann . ") suchen wir noch:\n"
			. implode("\n", array_map(static fn (string $m): string => '– ' . $m, $missing)) . "\n\n"
			. 'Bitte sagen Sie unter ' . $url . ' zu' . $tel . '. Vielen Dank!';
	}
}
