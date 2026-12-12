<?php

declare(strict_types=1);

/**
 * Tests für Zeitangaben, die Mitmach-App (Stand, Texte, Prüfungen, Einlesen, Anfragen,
 * Kopieren, QR-Code, Erinnerung, Übernahme),
 * die Kalenderblätter und das Einlesen der Gottesdienst-Tabelle in den Dienstplan.
 * Läuft in der Entwicklungs-Nextcloud:
 *   docker compose exec -u www-data app php custom_apps/mitmachen/tests/run.php
 */

require_once __DIR__ . '/../../../lib/base.php';

use OCA\Mitmachen\Controller\RosterController;
use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\Person;
use OCA\Mitmachen\Db\Signup;
use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Service\Absender;
use OCA\Mitmachen\Service\AskRules;
use OCA\Mitmachen\Service\Begriffe;
use OCA\Mitmachen\Service\DateIcon;
use OCA\Mitmachen\Service\EventImport;
use OCA\Mitmachen\Service\EventRules;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\Housekeeping;
use OCA\Mitmachen\Service\LegacyImport;
use OCA\Mitmachen\Service\Mails;
use OCA\Mitmachen\Service\Organisation;
use OCA\Mitmachen\Service\Qr;
use OCA\Mitmachen\Service\RosterImport;
use OCA\Mitmachen\Service\SignupRules;
use OCA\Mitmachen\Service\Status;
use OCA\Mitmachen\Service\Texte;
use OCA\Mitmachen\Service\Zeit;

$fehler = 0;
$anzahl = 0;
$fertig = false;
// Bricht das Skript mit einem Fehler ab, fängt die Nextcloud ihn und beendet still mit 0.
// Dann soll der Lauf trotzdem als gescheitert gelten.
register_shutdown_function(static function (): void {
	global $fertig;
	if (!$fertig) {
		echo "\nABGEBROCHEN: Der Test endete vor der Zusammenfassung, Ursache in nextcloud.log\n";
		exit(1);
	}
});
function gleich(string $name, mixed $erwartet, mixed $ist): void {
	global $fehler, $anzahl;
	$anzahl++;
	if ($erwartet === $ist) {
		echo "  ok   $name\n";
		return;
	}
	$fehler++;
	echo "  FEHLER $name\n    erwartet: " . var_export($erwartet, true) . "\n    ist:      " . var_export($ist, true) . "\n";
}
function t(string $iso): int {
	return (new DateTimeImmutable($iso))->getTimestamp();
}

echo "Zeitangaben (de_DE, Berliner Zeit)\n";
$f = new Formatter('de_DE', 'ganztägig');
gleich('ein Tag mit Uhrzeit, Sommerzeit', 'Fr., 4. Juni, 14:00–18:00', $f->when(t('2027-06-04T12:00:00Z'), t('2027-06-04T16:00:00Z')));
gleich('ein Tag mit Uhrzeit, Winterzeit', 'Fr., 5. März, 18:00–20:00', $f->when(t('2027-03-05T17:00:00Z'), t('2027-03-05T19:00:00Z')));
gleich('ohne bekanntes Ende', 'So., 7. Feb., 10:00', $f->when(t('2027-02-07T09:00:00Z'), t('2027-02-07T09:00:00Z')));
gleich('ganztägig', 'Fr., 24. Dez., ganztägig', $f->when(t('2027-12-23T23:00:00Z'), t('2027-12-24T22:59:00Z')));
gleich('mehrere Tage', 'Fr., 4. Juni, 14:00 – So., 6. Juni, 18:00', $f->when(t('2027-06-04T12:00:00Z'), t('2027-06-06T16:00:00Z')));
gleich('mehrere ganze Tage', 'Sa., 13. März – Sa., 20. März', $f->when(t('2027-03-12T23:00:00Z'), t('2027-03-20T22:59:00Z')));
gleich('Tag', 'Sa., 2. Okt.', $f->day(t('2027-10-02T13:00:00Z')));
gleich('Kalendertag in Berlin kurz nach Mitternacht', '2027-01-01', Formatter::dateKey(t('2026-12-31T23:30:00Z')));

gleich('Beginn mit Uhrzeit', 'Fr., 24. Dez., 15:00', $f->start(t('2027-12-24T14:00:00Z')));
gleich('Beginn ganztägig ohne Uhrzeit', 'Fr., 24. Dez.', $f->start(t('2027-12-23T23:00:00Z')));

echo "Mitmach-App: Zeiten wie im Gemeindebrief\n";
gleich('Ortszeit Sommer', t('2027-06-04T12:00:00Z'), Zeit::at('2027-06-04', '14:00'));
gleich('Ortszeit Winter', t('2027-03-05T17:00:00Z'), Zeit::at('2027-03-05', '18:00'));
gleich('31. Februar gibt es nicht', null, Zeit::at('2027-02-31', '10:00'));
gleich('25 Uhr gibt es nicht', null, Zeit::at('2027-02-01', '25:00'));
gleich('Formular „2027-06-04T14:00“', t('2027-06-04T12:00:00Z'), Zeit::parseLocal('2027-06-04T14:00'));
gleich('Formular leer', null, Zeit::parseLocal(''));
gleich('für Eingabefelder', '2027-06-04T14:00', Zeit::localInput(t('2027-06-04T12:00:00Z')));
gleich('ISO für die Oberfläche', '2027-06-04T12:00:00Z', Zeit::iso(t('2027-06-04T12:00:00Z')));
gleich('langes Datum', 'Samstag, 2. Oktober 2027', Zeit::dateLong(t('2027-10-02T13:00:00Z')));
gleich('kurzes Datum', 'Sa 2.10.', Zeit::dateShort(t('2027-10-02T13:00:00Z')));
gleich('volle Stunde', '15', Zeit::time(t('2027-10-02T13:00:00Z')));
gleich('halbe Stunde', '9.30', Zeit::time(t('2027-03-13T08:30:00Z')));
gleich('Zeitfenster', 'Fr 4.6., 14–18 Uhr', Zeit::slot(t('2027-06-04T12:00:00Z'), t('2027-06-04T16:00:00Z')));
gleich('Zeitfenster ohne Ende', 'Fr 4.6., 14 Uhr', Zeit::slot(t('2027-06-04T12:00:00Z'), null));
gleich('ohne Zeitfenster', null, Zeit::slot(null, null));

echo "Mitmach-App: Stand eines Postens\n";
$va = new Event();
$va->setTitle('Ortsfest');
$va->setStartsAt(t('2027-06-04T12:00:00Z'));
$va->setEndsAt(t('2027-06-06T16:00:00Z'));
$posten = function (array $werte): Item {
	$item = new Item();
	foreach ($werte as $feld => $wert) {
		$item->{'set' . ucfirst($feld)}($wert);
	}
	return $item;
};
$kuchen = $posten(['kind' => 'bring', 'title' => 'Kuchen', 'unit' => 'Kuchen', 'target' => 12]);
$jetzt = t('2027-05-01T10:00:00Z');
$st = Status::of($kuchen, $va, 4, 2, $jetzt);
gleich('offen, noch 8', [true, 8, null], [$st['open'], $st['remaining'], $st['closed_reason']]);
$st = Status::of($kuchen, $va, 12, 5, $jetzt);
gleich('voll', [false, 0, 'full'], [$st['open'], $st['remaining'], $st['closed_reason']]);
$frist = $posten(['kind' => 'attend', 'title' => 'Frühstück', 'deadline' => $jetzt - 60]);
gleich('Frist abgelaufen', 'deadline', Status::of($frist, $va, 0, 0, $jetzt)['closed_reason']);
gleich('vorbei', 'past', Status::of($kuchen, $va, 0, 0, $va->getEndsAt() + 60)['closed_reason']);
gleich('bis zum Ende offen', true, Status::of($kuchen, $va, 0, 0, $va->getEndsAt())['open']);

$dienst = $posten(['kind' => 'help', 'title' => 'Standdienst', 'target' => 2, 'slotStartsAt' => t('2027-06-04T12:00:00Z'), 'slotEndsAt' => t('2027-06-04T16:00:00Z')]);
$einer = $posten(['kind' => 'help', 'title' => 'Aufbau', 'target' => 3]);
$offen = $posten(['kind' => 'help', 'title' => 'Garten', 'slotStartsAt' => t('2027-03-13T08:30:00Z'), 'slotEndsAt' => t('2027-03-13T11:00:00Z')]);
$salat = $posten(['kind' => 'bring', 'title' => 'Salate', 'unit' => 'Schüsseln', 'target' => 5]);
$buffet = $posten(['kind' => 'bring', 'title' => 'Etwas fürs Buffet']);
$komme = $posten(['kind' => 'attend', 'title' => 'Ich komme', 'target' => 40]);
$team = $posten(['kind' => 'team', 'title' => 'Im Vorbereitungsteam mitmachen']);
$liste = [];
foreach ([[$kuchen, 2], [$dienst, 0], [$einer, 2], [$offen, 4], [$salat, 1], [$buffet, 3], [$komme, 10], [$team, 1]] as [$item, $n]) {
	$liste[] = [$item, Status::of($item, $va, $n, $n, $jetzt)];
}
gleich('Es fehlt noch: Texte wie in der Elixir-App', [
	'10 Kuchen',
	'Standdienst, Fr 4.6., 14–18 Uhr: 2 Personen',
	'Aufbau: 1 Person',
	'Garten, Sa 13.3., 9.30–12 Uhr',
	'Salate: 4 Schüsseln',
	'Etwas fürs Buffet',
	'Im Vorbereitungsteam mitmachen',
], array_map(fn (array $p): string => $p[1], Status::missing($liste)));
gleich('voll fehlt nicht mehr', [], Status::missing([[$kuchen, Status::of($kuchen, $va, 12, 3, $jetzt)]]));

echo "Mitmach-App: Texte\n";
gleich('Stand Mitbringen', '4 von 12 Kuchen zugesagt', Texte::stand($kuchen, ['taken' => 4, 'signups' => 2]));
gleich('Stand Mitbringen ohne Ziel', '1 Zusage', Texte::stand($buffet, ['taken' => 1, 'signups' => 1]));
gleich('Stand Helfen', '0 von 2 Personen zugesagt', Texte::stand($dienst, ['taken' => 0, 'signups' => 0]));
gleich('Stand Helfen ohne Ziel', '1 Person hilft mit', Texte::stand($offen, ['taken' => 1, 'signups' => 1]));
gleich('Stand Teilnehmen', '10 von 40 Plätzen vergeben', Texte::stand($komme, ['taken' => 10, 'signups' => 4]));
gleich('Stand Team', '2 Rückmeldungen', Texte::stand($team, ['taken' => 2, 'signups' => 2]));
gleich('Umfang mit „Was genau“', '2 Kuchen (Apfelkuchen)', Texte::umfang($kuchen, 2, 'Apfelkuchen'));
gleich('Umfang Personen', '1 Person', Texte::umfang($dienst, 1, null));
gleich('Umfang Team', 'Interesse gemeldet', Texte::umfang($team, 1, null));
$va->setPhone('030 555');
$va->setLocation('Festwiese');
$zusage = new Signup();
$zusage->setName('Erika');
$zusage->setCount(2);
$zusage->setWhat('Apfelkuchen');
$absender = new Absender('TSV Musterstadt', 'Ihr Vereinsvorstand');
$text = Texte::bestaetigungText($zusage, $kuchen, $va, 'https://example.org/z/abc', $absender);
gleich('Bestätigung: Betreff', 'Ihre Zusage: Kuchen – Ortsfest', Texte::bestaetigungBetreff($kuchen, $va));
gleich('Bestätigung: Anrede, Umfang, Telefon, Links', true,
	str_contains($text, "Guten Tag Erika,\n") && str_contains($text, '  Kuchen: 2 Kuchen (Apfelkuchen)')
	&& str_contains($text, 'Rückfragen: 030 555') && substr_count($text, 'https://example.org/z/abc') === 2
	&& str_contains($text, 'Abmelden und Ihre Daten löschen') && str_contains($text, "  Freitag, 4. Juni 2027, 14 Uhr\n  Festwiese\n"));
gleich('Bestätigung: Gruß und Fußzeile aus den Einstellungen', true,
	str_contains($text, "Herzliche Grüße\nIhr Vereinsvorstand\n\n--\nTSV Musterstadt\n\nSie erhalten diese E-Mail") && !str_contains($text, 'Kirchengemeinde'));
gleich('Erinnerung: Gruß aus den Einstellungen', true,
	str_contains(Texte::erinnerungText($zusage, $kuchen, $va, 'https://example.org/z/abc', $absender), "Herzliche Grüße\nIhr Vereinsvorstand\n\n--\nTSV Musterstadt\n"));
gleich('Kopiertext', "Für „Ortsfest“ (Freitag, 4. Juni 2027) suchen wir noch:\n– 10 Kuchen\n\nBitte sagen Sie unter https://x.example/v/o zu oder telefonisch unter 030 555. Vielen Dank!",
	Texte::esFehltNoch($va, ['10 Kuchen'], 'https://x.example/v/o'));
gleich('Kopiertext: alles da', 'Für „Ortsfest“ (Freitag, 4. Juni 2027) ist alles da. Vielen Dank an alle, die mitmachen!', Texte::esFehltNoch($va, [], 'u'));
gleich('Protokoll ohne Adressen', 'an …@… abgelehnt', Mails::redact('an erika@example.org abgelehnt'));

echo "Mitmach-App: Angaben einer Zusage prüfen\n";
[$w, $e] = SignupRules::validate(['name' => '  Erika  ', 'count' => 2], 'bring');
gleich('Pflicht ist nur der Name', [[], 'Erika', 2], [$e, $w['name'], $w['count']]);
gleich('ohne Name', ['name' => ['required']], SignupRules::validate(['name' => '   '], 'bring')[1]);
gleich('Name zu lang', ['name' => ['length']], SignupRules::validate(['name' => str_repeat('ä', 81)], 'bring')[1]);
gleich('Anzahl 0', ['count' => ['number']], SignupRules::validate(['name' => 'A', 'count' => 0], 'help')[1]);
gleich('Anzahl 101', ['count' => ['number']], SignupRules::validate(['name' => 'A', 'count' => 101], 'help')[1]);
gleich('Anzahl als Text', ['count' => ['cast']], SignupRules::validate(['name' => 'A', 'count' => 'zwei'], 'help')[1]);
gleich('Anzahl „3“ geht', 3, SignupRules::validate(['name' => 'A', 'count' => '3'], 'help')[0]['count']);
gleich('Kontakt ohne Einwilligung', ['consent' => ['consent']], SignupRules::validate(['name' => 'A', 'contact' => 'a@example.org'], 'bring')[1]);
gleich('Kontakt weder Mail noch Telefon', ['contact' => ['format'], 'consent' => ['consent']], SignupRules::validate(['name' => 'A', 'contact' => 'hallo'], 'bring')[1]);
[$w, $e] = SignupRules::validate(['name' => 'A', 'contact' => '030 1234567', 'consent' => true], 'bring');
gleich('Telefon mit Einwilligung', [[], '030 1234567', true], [$e, $w['contact'], $w['consent']]);
gleich('Team: Kontakt ist Pflicht', ['contact' => ['required']], SignupRules::validate(['name' => 'A'], 'team')[1]);
gleich('Team: zählt als eine Rückmeldung', 1, SignupRules::validate(['name' => 'A', 'count' => 5, 'contact' => 'a@example.org', 'consent' => true], 'team')[0]['count']);
gleich('„Was genau?“ nur beim Mitbringen', [null, 'Apfel'], [
	SignupRules::validate(['name' => 'A', 'what' => 'egal'], 'help')[0]['what'],
	SignupRules::validate(['name' => 'A', 'what' => 'Apfel'], 'bring')[0]['what'],
]);
gleich('Einwilligung ohne Kontakt zählt nicht', false, SignupRules::validate(['name' => 'A', 'consent' => true], 'bring')[0]['consent']);
gleich('Schlüssel: 24 Zeichen für die Adresse', 1, preg_match('/^[A-Za-z0-9_-]{24}$/', SignupRules::newToken()));
$z = new Signup();
$z->setContact('a@example.org');
gleich('E-Mail nur mit Einwilligung', null, $z->email());
$z->setConsentAt($jetzt);
gleich('… dann ja', 'a@example.org', $z->email());
$z->setContact('030 1234567');
gleich('Telefon ist keine E-Mail', null, $z->email());

echo "Mitmach-App: Veranstaltungen und Posten prüfen\n";
$frei = fn (string $s): bool => $s === 'vergeben';
$gut = ['title' => 'Ortsfest', 'slug' => 'Ortsfest-2027', 'starts_at' => 100, 'ends_at' => 200];
[$w, $e] = EventRules::event($gut, $frei);
gleich('gültig, Kurzname klein', [[], 'ortsfest-2027'], [$e, $w['slug']]);
gleich('Kurzname vergeben', ['slug' => ['unique']], EventRules::event(['slug' => 'vergeben'] + $gut, $frei)[1]);
gleich('Kurzname mit Leerzeichen', ['slug' => ['format']], EventRules::event(['slug' => 'orts fest!'] + $gut, $frei)[1]);
gleich('Ende vor Beginn', ['ends_at' => ['order']], EventRules::event(['ends_at' => 50] + $gut, $frei)[1]);
gleich('Anmeldelink nur http(s)', ['external_url' => ['format']], EventRules::event(['external_url' => 'javascript:alert(1)'] + $gut, $frei)[1]);
gleich('Helfen zählt in Personen', 'Personen', EventRules::item(['kind' => 'help', 'title' => 'Aufbau', 'unit' => 'Leute'])[0]['unit']);
gleich('Team ohne Zielmenge', null, EventRules::item(['kind' => 'team', 'title' => 'Team', 'target' => 3])[0]['target']);
gleich('unbekannte Art', ['kind' => ['inclusion']], EventRules::item(['kind' => 'kaffee', 'title' => 'X'])[1]);
gleich('Zielmenge 0', ['target' => ['number']], EventRules::item(['kind' => 'bring', 'title' => 'X', 'target' => 0])[1]);
gleich('Zeitfenster ohne Beginn', ['slot_starts_at' => ['required']], EventRules::item(['kind' => 'help', 'title' => 'X', 'slot_ends_at' => 5])[1]);
gleich('Zeitfenster rückwärts', ['slot_ends_at' => ['order']], EventRules::item(['kind' => 'help', 'title' => 'X', 'slot_starts_at' => 5, 'slot_ends_at' => 5])[1]);

echo "Mitmach-App: Termine einlesen (JSON)\n";
gleich('mit Uhrzeit, ohne Ende: nur Anfangszeit', [t('2026-12-24T12:30:00Z'), t('2026-12-24T12:30:00Z')], EventImport::span('2026-12-24T13:30', null));
gleich('nur Datum: ganztägig', [t('2026-12-23T23:00:00Z'), t('2026-12-24T22:59:00Z')], EventImport::span('2026-12-24', null));
gleich('mehrere Tage ohne Uhrzeit', [t('2027-03-12T23:00:00Z'), t('2027-03-20T22:59:00Z')], EventImport::span('2027-03-13', '2027-03-20'));
$probleme = [];
EventImport::span('2027-02-31', null, $probleme);
gleich('falsches Datum wird gemeldet', true, $probleme !== [] && str_contains($probleme[0], '2027-02-31'));
$gelesen = EventImport::parse('{"events":[{"slug":"x","title":"X","start":"2027-06-04T14:00","contact":"anna","items":[{"kind":"help","title":"Aufbau","slot_start":"2027-06-04T12:00","slot_end":"2027-06-04T14:00","target":2},{"kind":"attend","title":"Ich komme","deadline":"2027-05-30"}]}]}');
gleich('Termin mit zwei Posten', [1, 2, []], [count($gelesen), count($gelesen[0]['items']), $gelesen[0]['problems']]);
gleich('Ansprechperson als Konto', 'anna', $gelesen[0]['event']['contact_uid']);
gleich('Zeitfenster', [t('2027-06-04T10:00:00Z'), t('2027-06-04T12:00:00Z')], [$gelesen[0]['items'][0]['slot_starts_at'], $gelesen[0]['items'][0]['slot_ends_at']]);
gleich('Frist bis 23.59 Uhr', t('2027-05-30T21:59:00Z'), $gelesen[0]['items'][1]['deadline']);
$kaputt = null;
try {
	EventImport::parse('kein json');
} catch (InvalidArgumentException $e) {
	$kaputt = $e->getMessage();
}
gleich('kein JSON: verständliche Meldung', true, is_string($kaputt) && str_contains($kaputt, 'kein gültiges JSON'));

echo "Mitmach-App: Anfragen an bestimmte Personen\n";
[$w, $e] = AskRules::answer('yes', "  Adventskranz \n binden ");
gleich('Rückmeldung „dabei“ mit Text in einer Zeile', [[], 'yes', 'Adventskranz binden'], [$e, $w['state'], $w['answer']]);
gleich('„dabei“ ohne Text', [[], null], [AskRules::answer('yes', '  ')[1], AskRules::answer('yes', '  ')[0]['answer']]);
gleich('„kann nicht“ verwirft den Text', [[], 'no', null], [AskRules::answer('no', 'Adventskranz binden')[1], AskRules::answer('no', 'x')[0]['state'], AskRules::answer('no', 'x')[0]['answer']]);
gleich('weder „dabei“ noch „kann nicht“', ['state' => ['inclusion']], AskRules::answer('vielleicht', '')[1]);
gleich('„open“ kann man nicht zurückmelden', ['state' => ['inclusion']], AskRules::answer('open', '')[1]);
gleich('Text zu lang', ['answer' => ['length']], AskRules::answer('yes', str_repeat('ä', 201))[1]);
gleich('200 Zeichen gehen', [], AskRules::answer('yes', str_repeat('ä', 200))[1]);
gleich('Vorschlag leer', [null, []], AskRules::hint('   '));
gleich('Vorschlag zu lang', ['length'], AskRules::hint(str_repeat('x', 201))[1]);
gleich('Mit Konto braucht das Team keinen Kontakt', [], SignupRules::validate(['name' => 'Jana'], 'team', true)[1]);
gleich('… ohne Konto weiterhin', ['contact' => ['required']], SignupRules::validate(['name' => 'Jana'], 'team', false)[1]);

$intern = $posten(['kind' => 'help', 'title' => 'Kinder abholen', 'target' => 1, 'internal' => true]);
gleich('Posten „nur für Angefragte“', [true, false], [$intern->isInternal(), $kuchen->isInternal()]);
gleich('… fehlt auf den öffentlichen Seiten', ['Kuchen'], array_map(
	fn (array $p): string => $p[0]->getTitle(),
	EventService::publicOnly([[$intern, Status::of($intern, $va, 0, 0, $jetzt)], [$kuchen, Status::of($kuchen, $va, 0, 0, $jetzt)]]),
));
gleich('Prüfung: „nur für Angefragte“ an und aus', [true, false, false], [
	EventRules::item(['kind' => 'help', 'title' => 'X', 'internal' => true])[0]['internal'],
	EventRules::item(['kind' => 'help', 'title' => 'X'])[0]['internal'],
	EventRules::item(['kind' => 'help', 'title' => 'X', 'internal' => 'nein'])[0]['internal'],
]);
$gelesen = EventImport::parse('{"events":[{"slug":"b","title":"Basteln","start":"2026-11-25T15:00","items":[{"kind":"help","title":"Aufbau","internal":true},{"kind":"bring","title":"Kekse"}],"asked":["jana",{"uid":" doris ","hint":"Adventskranz binden"},{"hint":"ohne Konto"},7]}]}');
gleich('Einlesen: Angefragte mit und ohne Vorschlag', [['uid' => 'jana', 'hint' => null], ['uid' => 'doris', 'hint' => 'Adventskranz binden']], $gelesen[0]['asked']);
gleich('Einlesen: Angefragte ohne Konto werden gemeldet', ['Angefragt 3: Konto fehlt', 'Angefragt 4: Konto fehlt'], $gelesen[0]['problems']);
gleich('Einlesen: „nur für Angefragte“', [true, false], [$gelesen[0]['items'][0]['internal'], $gelesen[0]['items'][1]['internal']]);
gleich('Einlesen: ohne „asked“ niemand', [], EventImport::parse('{"events":[{"slug":"c","title":"C","start":"2026-11-25"}]}')[0]['asked']);

gleich('Kurzform der Rückmeldung', ['?', 'dabei', 'Sterne falten', 'kann nicht'], [
	Texte::rueckmeldung(Ask::OPEN, null), Texte::rueckmeldung(Ask::YES, null), Texte::rueckmeldung(Ask::YES, 'Sterne falten'), Texte::rueckmeldung(Ask::NO, null),
]);
gleich('Wer macht was, für Listen', ['noch keine Rückmeldung', 'dabei', 'Sterne falten · Aufbau', 'Aufbau · Abbau', 'kann nicht'], [
	Texte::werMacht(Ask::OPEN, null, []), Texte::werMacht(Ask::YES, null, []), Texte::werMacht(Ask::YES, 'Sterne falten', ['Aufbau']),
	Texte::werMacht(Ask::YES, null, ['Aufbau', 'Abbau']), Texte::werMacht(Ask::NO, null, []),
]);
gleich('Stand für die Person selbst', ['Bitte zurückmelden', 'Dabei', 'Dabei: Sterne falten · Aufbau', 'Abgesagt'], [
	Texte::anfrageStand(Ask::OPEN, null, []), Texte::anfrageStand(Ask::YES, null, []),
	Texte::anfrageStand(Ask::YES, 'Sterne falten', ['Aufbau']), Texte::anfrageStand(Ask::NO, null, []),
]);
$von = function (string $name, int $count = 1, ?string $what = null): Signup {
	$s = new Signup();
	$s->setName($name);
	$s->setCount($count);
	$s->setWhat($what);
	return $s;
};
gleich('Name mit Umfang', ['Anna', 'Anna (2 Kuchen, Apfel)', 'Anna (Apfel)', 'Anna (3 Personen)', 'Anna'], [
	Texte::nameMitUmfang($von('Anna'), $kuchen), Texte::nameMitUmfang($von('Anna', 2, 'Apfel'), $kuchen), Texte::nameMitUmfang($von('Anna', 1, 'Apfel'), $kuchen),
	Texte::nameMitUmfang($von('Anna', 3), $dienst), Texte::nameMitUmfang($von('Anna', 5), $team),
]);
$basteln = new Event();
$basteln->setTitle('Adventsbasteln');
$basteln->setStartsAt(t('2026-11-25T14:00:00Z'));
$basteln->setEndsAt(t('2026-11-25T16:30:00Z'));
$vorher = t('2026-11-17T10:00:00Z');
$aufbau = $posten(['kind' => 'help', 'title' => 'Aufbau', 'target' => 4, 'slotStartsAt' => t('2026-11-25T13:00:00Z'), 'slotEndsAt' => t('2026-11-25T13:30:00Z')]);
$kekse = $posten(['kind' => 'bring', 'title' => 'Kekse']);
$kreis = [
	['name' => 'Jana Beispielhaft', 'state' => Ask::OPEN, 'answer' => null],
	['name' => 'Doris Neumann', 'state' => Ask::YES, 'answer' => 'Adventskranz binden'],
	['name' => 'Tobias Muster', 'state' => Ask::YES, 'answer' => null],
	['name' => 'Anna Beispiel', 'state' => Ask::NO, 'answer' => null],
];
gleich('Kopiertext „Wer macht was“', "Adventsbasteln\nMittwoch, 25. November 2026, 15 Uhr\n\n"
	. "Aufbau, Mi 25.11., 14–14.30 Uhr: Tobias Muster, Doris Neumann · noch offen: 2 Personen\n"
	. "Kinder abholen: noch offen: 1 Person\n"
	. "Kekse: Doris Neumann (Vanillekipferl)\n"
	. "Im Vorbereitungsteam mitmachen: noch offen\n\n"
	. "Jana Beispielhaft: ?\nDoris Neumann: Adventskranz binden\nTobias Muster: dabei\nAnna Beispiel: kann nicht",
	Texte::werMachtWas($basteln, [
		[$aufbau, Status::of($aufbau, $basteln, 2, 2, $vorher), [$von('Tobias Muster'), $von('Doris Neumann')]],
		[$intern, Status::of($intern, $basteln, 0, 0, $vorher), []],
		[$kekse, Status::of($kekse, $basteln, 1, 1, $vorher), [$von('Doris Neumann', 1, 'Vanillekipferl')]],
		[$komme, Status::of($komme, $basteln, 3, 1, $vorher), [$von('Erika', 3)]],
		[$team, Status::of($team, $basteln, 0, 0, $vorher), []],
	], $kreis));
$voll = $posten(['kind' => 'help', 'title' => 'Abbau', 'target' => 1]);
gleich('… voll: nur die Namen; vorbei und leer: niemand', "Adventsbasteln\nMittwoch, 25. November 2026, 15 Uhr\n\nAbbau: Jana\nKinder abholen: niemand", Texte::werMachtWas($basteln, [
	[$voll, Status::of($voll, $basteln, 1, 1, $vorher), [$von('Jana')]],
	[$intern, Status::of($intern, $basteln, 0, 0, $basteln->getEndsAt() + 60), []],
], []));
$ganztags = new Event();
$ganztags->setTitle('Putztag');
$ganztags->setStartsAt(t('2027-03-12T23:00:00Z'));
$ganztags->setEndsAt(t('2027-03-13T22:59:00Z'));
gleich('… ganztägig ohne Uhrzeit, nur mit Angefragten', "Putztag\nSamstag, 13. März 2027\n\nJana: ?", Texte::werMachtWas($ganztags, [], [['name' => 'Jana', 'state' => Ask::OPEN, 'answer' => null]]));
$mail = Texte::rueckmeldungText('Doris Neumann', Ask::YES, 'Adventskranz binden', [], 2, 5, $basteln, 'https://x.example/team/v/1#anfragen');
gleich('Mail ans Team: Betreff', 'Rückmeldung: Adventsbasteln', Texte::rueckmeldungBetreff($basteln));
gleich('Mail ans Team: dabei, was, Stand, Link', true,
	str_contains($mail, 'Doris Neumann hat sich für „Adventsbasteln“ (Mittwoch, 25. November 2026) zurückgemeldet:')
	&& str_contains($mail, "  Rückmeldung: ist dabei\n  Übernimmt:   Adventskranz binden\n")
	&& str_contains($mail, 'Stand jetzt: 2 von 5 Angefragten haben sich zurückgemeldet.')
	&& substr_count($mail, 'https://x.example/team/v/1#anfragen') === 2 && !str_contains($mail, 'Wieder frei'));
$mail = Texte::rueckmeldungText('Anna Beispiel', Ask::NO, null, ['Aufbau, Mi 25.11., 14–14.30 Uhr', 'Kekse'], 1, 5, $basteln, 'l');
gleich('Mail ans Team: kann nicht, Posten wieder frei, Einzahl', true,
	str_contains($mail, "  Rückmeldung: kann nicht\n  Wieder frei: Aufbau, Mi 25.11., 14–14.30 Uhr, Kekse\n")
	&& str_contains($mail, 'Stand jetzt: 1 von 5 Angefragten hat sich zurückgemeldet.') && !str_contains($mail, 'Übernimmt'));

echo "Kalenderblatt\n";
$tag = new DateTimeImmutable('2027-06-04', new DateTimeZone('Europe/Berlin'));
$svg = DateIcon::svg($tag, 'offen', 'de_DE');
gleich('Monat', true, str_contains($svg, '>JUN</text>'));
gleich('Tag', true, str_contains($svg, '>4</text>'));
gleich('Farbe für „Hier fehlt noch etwas“', true, str_contains($svg, '#8a4600'));
gleich('andere Blätter in der Hauptfarbe', true, str_contains(DateIcon::svg($tag, 'termin', 'de_DE', '#00679e'), 'fill="#00679e"'));
gleich('gültiges XML', true, simplexml_load_string($svg) !== false);

echo "Dienstplan: Zeitangaben und Termin\n";
gleich('Monat als Überschrift', 'Januar 2027', $f->month(t('2027-01-10T09:00:00Z')));
gleich('ausgeschriebener Tag', 'Sonntag, 10. Januar 2027', $f->fullDay(t('2027-01-10T09:00:00Z')));
gleich('Uhrzeit allein', '10:00', $f->time(t('2027-01-10T09:00:00Z')));
$termin = new Appointment();
$termin->setDateKey('2027-06-06');
$termin->setTimeKey('10:00');
$termin->setTitle('2. Sonntag n. Trinitatis');
$termin->setNotes('Kirchweihfest');
gleich('Beginn in Berliner Sommerzeit', t('2027-06-06T08:00:00Z'), $termin->startsAt());
gleich('Überschrift ist der Titel', '2. Sonntag n. Trinitatis', $termin->label('Termin'));
gleich('Besonderheit steht daneben', 'Kirchweihfest', $termin->extra());
$termin->setTitle(null);
gleich('ohne Titel ist die Besonderheit die Überschrift', 'Kirchweihfest', $termin->label('Termin'));
gleich('… und steht nicht doppelt da', '', $termin->extra());
$termin->setNotes(null);
$termin->setTimeKey(null);
gleich('ohne alles: das Wort für Termine', 'Probe', $termin->label('Probe'));
gleich('ohne Uhrzeit: Mitternacht in Berlin', t('2027-06-05T22:00:00Z'), $termin->startsAt());
gleich('ohne Uhrzeit zeigt der Plan nur den Tag', 'So., 6. Juni', $f->start($termin->startsAt()));
gleich('Farbpunkt für „Lila“', 'lila', RosterController::colorClass('Lila'));
gleich('unbekannte Farbe: kein Farbpunkt', '', RosterController::colorClass('kariert'));
$person = new Person();
$person->setAllowedIds([7, 3, 7]);
gleich('erlaubte Dienste ohne Doppelte, geordnet', [3, 7], $person->getAllowedIds());
$person->setAllowedIds([]);
gleich('keine erlaubten Dienste: leeres Feld', null, $person->getAllowed());

echo "Dienstplan: Tabelle einlesen\n";
$tabelle = <<<'MD'
**2031: Beispiel für die Tests**

Irgendein Satz dazwischen.

| Datum   | Uhrzeit | Sonn-/Feiertag                | Besonderheiten | Liturgie/Predigt | Lektor            | Technik | Kinderkirche                     | Farbe |
|---------|---------|-------------------------------|----------------|------------------|-------------------|---------|----------------------------------|-------|
| 5.1.    | 10:00   | 2\. So. n. Christfest         | Abendmahl      | Beispiel         | 😩                | 😟      |                                  | grün  |
| 12.1.30 | 10.00   | "1. So. n. Epiphanias (Test)" |                | Muster?          | Anna A.; Bernd B. | ohne    | KiKi im Gemeindehaus mit Basteln | weiß  |
|         |         | (Zusatz)                      | zweite Zeile   |                  |                   |         |                                  |       |
| 28.Feb  | 18:00   | Weltgebetstag                 |                | Team             |                   |         |                                  | Lila  |
| 31.2.   | 10:00   | gibt es nicht                 |                |                  |                   |         |                                  |       |
| 19.3.   |         | Ohne Uhrzeit                  |                | 😩               |                   |         |                                  |       |
MD;
gleich('Jahr aus der Überschrift', 2031, RosterImport::guessYear($tabelle));
gleich('kein Jahr in der Überschrift', null, RosterImport::guessYear("| Datum |\n|---|\n| 1.1. |"));
$plan = RosterImport::parse($tabelle, 2031);
gleich('Dienste sind alle übrigen Spalten', ['Liturgie/Predigt', 'Lektor', 'Technik', 'Kinderkirche'], $plan['duties']);
gleich('vier Gottesdienste, der 31.2. fehlt', ['2031-01-05', '2031-01-12', '2031-02-28', '2031-03-19'], array_column($plan['rows'], 'date'));
[$a, $b, $c, $d] = $plan['rows'];
gleich('Sonntag ohne Markdown-Zeichen', '2. So. n. Christfest', $a['title']);
gleich('Besonderheit und Farbe', ['Abendmahl', 'grün'], [$a['notes'], $a['color']]);
gleich('Name: eingetragen', ['state' => 'filled', 'people' => [['name' => 'Beispiel', 'note' => '']]], $a['cells']['Liturgie/Predigt']);
gleich('😩: offen', 'open', $a['cells']['Lektor']['state']);
gleich('😟: offen', 'open', $a['cells']['Technik']['state']);
gleich('leer: offen', 'open', $a['cells']['Kinderkirche']['state']);
gleich('Uhrzeit „10.00“', '10:00', $b['time']);
gleich('Anführungszeichen weg, Fortsetzungszeile angehängt', '1. So. n. Epiphanias (Test) (Zusatz)', $b['title']);
gleich('„Name?“: eingetragen mit Hinweis', [['name' => 'Muster', 'note' => 'noch unsicher']], $b['cells']['Liturgie/Predigt']['people']);
gleich('zwei Namen mit Semikolon', ['Anna A.', 'Bernd B.'], array_column($b['cells']['Lektor']['people'], 'name'));
gleich('„ohne“: nicht gebraucht', 'none', $b['cells']['Technik']['state']);
gleich('ein ganzer Satz ist kein Name: bleibt offen', 'open', $b['cells']['Kinderkirche']['state']);
gleich('… und steht bei den Besonderheiten', 'KiKi im Gemeindehaus mit Basteln zweite Zeile', $b['notes']);
gleich('„28.Feb“ und Farbe klein geschrieben', ['2031-02-28', 'lila'], [$c['date'], $c['color']]);
gleich('ohne Uhrzeit', null, $d['time']);
gleich('drei Hinweise: anderes Jahr, kein Name, falsches Datum', 3, count($plan['notices']));
gleich('Hinweis nennt die Zeile', true, str_contains(implode("\n", $plan['notices']), 'Zeile 11: Datum „31.2.“'));
$streng = RosterImport::parse($tabelle, 2031, RosterImport::EMPTY_NONE);
gleich('wahlweise: leer heißt „nicht gebraucht“', 'none', $streng['rows'][0]['cells']['Kinderkirche']['state']);
gleich('… ein Smiley bleibt offen', 'open', $streng['rows'][0]['cells']['Lektor']['state']);
$ohne = null;
try {
	RosterImport::parse("Nur Text, keine Tabelle", 2031);
} catch (InvalidArgumentException $e) {
	$ohne = $e->getMessage();
}
gleich('ohne Tabelle: verständliche Meldung', true, is_string($ohne) && str_contains($ohne, 'Keine Tabelle'));

echo "\nTeam-Bereich: Kopieren, Zeitraum, QR-Code\n";
gleich('ein Tag später, gleiche Uhrzeit', t('2027-06-05T12:00:00Z'), Zeit::shiftDays(t('2027-06-04T12:00:00Z'), 1));
gleich('über die Zeitumstellung: 15 Uhr bleibt 15 Uhr', '2027-10-30T15:00', Zeit::localInput(Zeit::shiftDays(Zeit::at('2027-10-31', '15:00'), -1)));
gleich('… in Weltzeit ist das eine Stunde anders', 25 * 3600, Zeit::at('2027-10-31', '15:00') - Zeit::shiftDays(Zeit::at('2027-10-31', '15:00'), -1));
gleich('52 Wochen später ist derselbe Wochentag', ['Fr', 'Fr'], [mb_substr(Zeit::dateShort(Zeit::at('2027-06-04', '14:00')), 0, 2), mb_substr(Zeit::dateShort((int)Zeit::shiftDays(Zeit::at('2027-06-04', '14:00'), 364)), 0, 2)]);
gleich('ohne Zeit bleibt ohne Zeit', null, Zeit::shiftDays(null, 364));
gleich('Tage zwischen zwei Kalendertagen', [364, -1, null], [Zeit::daysBetween('2027-06-04', '2028-06-02'), Zeit::daysBetween('2027-03-01', '2027-02-28'), Zeit::daysBetween('2027-02-30', '2027-03-01')]);
$fest = new Event();
$fest->setTitle('Ortsfest');
$fest->setSlug('ortsfest-2027');
$fest->setStartsAt(Zeit::at('2027-06-04', '14:00'));
$fest->setEndsAt(Zeit::at('2027-06-06', '18:00'));
gleich('Vorschlag für die Kopie', '2028-06-02', EventService::nextYear($fest));
gleich('Kurzname mit neuem Jahr', ['ortsfest-2028', 'erntedank-2028'], [EventService::slugWithYear('ortsfest-2027', '2028-06-02'), EventService::slugWithYear('erntedank', '2028-10-01')]);
gleich('sehr langer Kurzname bleibt unter 60 Zeichen', 60, strlen(EventService::slugWithYear(str_repeat('a', 60), '2028-01-01')));
gleich('Zeitraum über mehrere Tage', 'Freitag, 4. Juni 2027, 14 Uhr bis Sonntag, 6. Juni 2027, 18 Uhr', Texte::zeitraum($fest));
$fest->setEndsAt(Zeit::at('2027-06-04', '18:30'));
gleich('Zeitraum an einem Tag', 'Freitag, 4. Juni 2027, 14 bis 18.30 Uhr', Texte::zeitraum($fest));
$fest->setEndsAt($fest->getStartsAt());
gleich('Zeitraum ohne bekanntes Ende', 'Freitag, 4. Juni 2027, 14 Uhr', Texte::zeitraum($fest));
[, $zuLang] = EventRules::event(['title' => 'x', 'slug' => 'x', 'starts_at' => 1, 'ends_at' => 2, 'description' => str_repeat('ä', 4001)], static fn (): bool => false);
gleich('Beschreibung über 4000 Zeichen: zu lang', ['description' => ['length']], $zuLang);

$qr = Qr::matrix('https://example.org/apps/mitmachen/v/ortsfest');
gleich('QR-Code: 45 Zeichen brauchen Version 4 mit 33 Modulen', [33, 33], [count($qr), count($qr[0])]);
gleich('… Suchmuster in drei Ecken, Taktlinie, dunkles Modul', [true, true, true, true, false, true], [$qr[0][0], $qr[0][32], $qr[32][0], $qr[6][8], $qr[6][9], $qr[25][8]]);
gleich('… jede Adresse ergibt einen anderen Code', false, $qr === Qr::matrix('https://example.org/apps/mitmachen/v/erntedank'));
gleich('… als SVG mit ruhigem Rand und einem Pfad', true, str_starts_with(Qr::svg('abc'), '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 29 29"') && substr_count(Qr::svg('abc'), '<path') === 1);
gleich('… 213 Zeichen passen, 214 nicht', [57, 'zu lang'], [count(Qr::matrix(str_repeat('a', 213))), (static function (): string {
	try {
		Qr::matrix(str_repeat('a', 214));
		return 'passt';
	} catch (InvalidArgumentException) {
		return 'zu lang';
	}
})()]);

echo "\nErinnerung und Übernahme\n";
$jetzt = t('2027-06-01T10:00:00Z');
$va = new Event();
$va->setStartsAt($jetzt + 40 * 3600);
$va->setEndsAt($jetzt + 44 * 3600);
$po = new Item();
$po->setKind('attend');
$zu = new Signup();
$zu->setContact('frau@example.org');
$zu->setConsentAt($jetzt - 5 * 86400);
$zu->setCreatedAt($jetzt - 5 * 86400);
gleich('40 Stunden vorher: fällig', true, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
gleich('50 Stunden vorher: noch nicht', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt - 10 * 3600));
gleich('nach dem Beginn: nicht mehr', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt + 41 * 3600));
$po->setSlotStartsAt($jetzt + 60 * 3600);
gleich('Posten mit Zeitfenster: Es zählt dessen Beginn', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
$po->setSlotStartsAt(null);
$zu->setCreatedAt($jetzt - 3600);
gleich('vor einer Stunde zugesagt: keine Erinnerung gleich hinterher', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
$zu->setCreatedAt($jetzt - 5 * 86400);
$zu->setRemindedAt($jetzt - 60);
gleich('schon erinnert', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
$zu->setRemindedAt(null);
$zu->setContact('030 1234567');
gleich('nur Telefon', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
$zu->setContact('frau@example.org');
$zu->setConsentAt(null);
gleich('ohne Einwilligung', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
$zu->setConsentAt($jetzt - 5 * 86400);
$po->setKind('team');
gleich('Team-Posten: Das Team meldet sich selbst', false, Housekeeping::reminderDue($zu, $po, $va, $jetzt));
gleich('Zeiten des Exports', [t('2027-06-04T12:00:00Z'), null, null, null], [LegacyImport::time('2027-06-04T12:00:00Z'), LegacyImport::time('2027-06-04 12:00'), LegacyImport::time(null), LegacyImport::time('')]);
$kein = null;
try {
	LegacyImport::parse('{"events": []}');
} catch (InvalidArgumentException $e) {
	$kein = $e->getMessage();
}
gleich('fremde Datei: verständliche Meldung', true, is_string($kein) && str_contains($kein, 'kein Export'));
$va->setTitle('Adventsbasteln');
$va->setStartsAt(Zeit::at('2026-11-25', '15:00'));
$va->setLocation('Gemeindehaus');
$va->setPhone('030 0000000');
$bitte = Texte::anfrageText('Jana Beispielhaft', 'Adventskranz binden', 'Anna Beispiel', $va, 'https://example.org/anfragen/7', $absender);
gleich('Mail an Angefragte: wer fragt, wann, Vorschlag, Link, Telefon', true, str_contains($bitte, 'Anna Beispiel hat Sie für „Adventsbasteln“ angefragt')
	&& str_contains($bitte, 'Mittwoch, 25. November 2026, 15 Uhr') && str_contains($bitte, 'Vorschlag für Sie: Adventskranz binden')
	&& str_contains($bitte, 'https://example.org/anfragen/7') && str_contains($bitte, 'Rückfragen: 030 0000000')
	&& str_ends_with($bitte, "Herzliche Grüße\nIhr Vereinsvorstand\n"));
gleich('… ohne Namen der fragenden Person', true, str_starts_with(Texte::anfrageText('Jana', null, null, $va, 'x', $absender), "Guten Tag Jana,\n\nSie wurden für „Adventsbasteln“ angefragt"));

echo "Name, Gruß und Begriffe aus den Einstellungen\n";
$config = \OCP\Server::get(\OCP\IAppConfig::class);
$vorher = [];
foreach ([Organisation::KEY_NAME, Organisation::KEY_SIGNATURE, Organisation::KEY_TERM_ONE, Organisation::KEY_TERM_MANY] as $schluessel) {
	$vorher[$schluessel] = $config->hasKey('mitmachen', $schluessel) ? $config->getValueString('mitmachen', $schluessel) : null;
}
$farbeVorher = $config->hasKey('mitmachen', Organisation::KEY_COLOURS) ? $config->getValueBool('mitmachen', Organisation::KEY_COLOURS) : null;
try {
	$org = new Organisation($config, \OCP\Server::get(\OCP\Defaults::class));
	$org->save("  TSV \n Musterstadt ", '');
	gleich('Name: Leerraum zusammengefasst', 'TSV Musterstadt', $org->name());
	gleich('ohne Gruß gilt der Name', 'TSV Musterstadt', $org->signature());
	$org->save('TSV Musterstadt', 'Ihr Vereinsvorstand');
	gleich('Absender aus beidem', ['TSV Musterstadt', 'Ihr Vereinsvorstand'], [$org->absender()->name, $org->absender()->gruss]);
	$org->save(str_repeat('x', 200), '');
	gleich('Name höchstens 120 Zeichen', Organisation::MAX_LENGTH, mb_strlen($org->name()));
	$org->save('', '');
	gleich('ohne Einstellung: Name aus Verwaltung → Design', \OCP\Server::get(\OCP\Defaults::class)->getName(), $org->name());

	$l = \OCP\Server::get(\OCP\L10N\IFactory::class)->get('mitmachen', 'de_DE');
	$b = new Begriffe($l, $org);
	$org->saveRoster('', '', false);
	gleich('Voreinstellung: Termine, ohne Farbe', ['Termin', 'Termin anlegen', 'Es sind noch keine Termine eingetragen.', false],
		[$b->one(), $b->t('new'), $b->t('none'), $b->colours()]);
	$org->saveRoster('  Gottesdienst ', 'Gottesdienste', true);
	gleich('eigene Wörter, mit Farbe', ['Gottesdienst anlegen', 'Gottesdienst gelöscht.', 'Es sind noch keine Gottesdienste eingetragen.', true],
		[$b->t('new'), $b->t('deleted'), $b->t('none'), $b->colours()]);
	$org->saveRoster('Probe', 'Proben', false);
	gleich('… oder ganz andere', ['Probe bearbeiten', 'Probe nicht gefunden – vielleicht schon gelöscht.', false], [$b->t('edit'), $b->t('gone'), $b->colours()]);
	$org->saveRoster(str_repeat('y', 60), '', false);
	gleich('Wort höchstens 40 Zeichen, ohne Mehrzahl gilt „Termine“', [Organisation::MAX_TERM, 'Termine'], [mb_strlen($b->one()), $b->many()]);
	$ohne = [];
	foreach (['de_DE', 'de'] as $sprache) {
		$ls = \OCP\Server::get(\OCP\L10N\IFactory::class)->get('mitmachen', $sprache);
		foreach (Begriffe::keys() as $k) {
			// mit Platzhaltern übersetzt: unverändert heißt unübersetzt
			if ($ls->t(Begriffe::source($k), ['A', 'B']) === vsprintf(Begriffe::source($k), ['A', 'B'])) {
				$ohne[] = $sprache . ': ' . Begriffe::source($k);
			}
		}
	}
	gleich('jeder Satz ist übersetzt (de_DE, de)', [], $ohne);
	gleich('Farbe aus Verwaltung → Design nur, wenn weiße Schrift lesbar ist', [true, false],
		[Organisation::contrastToWhite('#00679e') >= 4.5, Organisation::contrastToWhite('#ffd800') >= 4.5]);
	gleich('dunklere Farbe für den Mauszeiger', '#323232', Organisation::darker('#646464', 0.5));
	gleich('Hauptfarbe ist immer eine gültige Farbe', 1, preg_match('/^#[0-9a-f]{6}$/', $org->colour()));
} finally {
	foreach ($vorher as $schluessel => $wert) {
		if ($wert === null) {
			$config->deleteKey('mitmachen', $schluessel);
		} else {
			$config->setValueString('mitmachen', $schluessel, $wert);
		}
	}
	if ($farbeVorher === null) {
		$config->deleteKey('mitmachen', Organisation::KEY_COLOURS);
	} else {
		$config->setValueBool('mitmachen', Organisation::KEY_COLOURS, $farbeVorher);
	}
}

$fertig = true;
echo "\n$anzahl Prüfungen, $fehler Fehler\n";
exit($fehler === 0 ? 0 : 1);
