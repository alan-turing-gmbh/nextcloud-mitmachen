<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Liest Veranstaltungen im JSON-Format der früheren Mitmach-App, wie in beispiel-termine.json:
 * {"events": [{"slug", "title", "start", "end", "location", "description",
 * "phone", "external_url", "contact", "deputy", "items": [{"kind", "title",
 * "hint", "target", "unit", "slot_start", "slot_end", "deadline", "internal"}],
 * "asked": ["konto", {"uid": "konto", "hint": "Vorschlag"}]}]}
 *
 * Zeiten sind Ortszeit. Ein Datum ohne Uhrzeit bedeutet ganztägig (0.00 bis
 * 23.59 Uhr), ein Beginn ohne Ende gilt nur als Anfangszeit (Ende = Beginn).
 * „contact“ und „deputy“ sind Nextcloud-Konten, ebenso die Angefragten
 * unter „asked“ (wer feststeht und zurückmelden soll, was er übernimmt).
 * Ein Posten mit "internal": true ist nur für die Angefragten da und steht
 * nicht auf den öffentlichen Seiten.
 */
final class EventImport {
	/**
	 * @return list<array{event: array<string, mixed>, items: list<array<string, mixed>>, asked: list<array{uid: string, hint: ?string}>, problems: list<string>}>
	 * @throws \InvalidArgumentException wenn die Datei kein passendes JSON ist
	 */
	public static function parse(string $json): array {
		try {
			$data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new \InvalidArgumentException('Die Datei ist kein gültiges JSON: ' . $e->getMessage());
		}
		$list = is_array($data) && array_is_list($data) ? $data : ($data['events'] ?? null);
		if (!is_array($list) || !array_is_list($list)) {
			throw new \InvalidArgumentException('Erwartet wird {"events": [...]} oder eine Liste von Terminen.');
		}

		$result = [];
		foreach ($list as $i => $raw) {
			$problems = [];
			if (!is_array($raw)) {
				$result[] = ['event' => ['slug' => '#' . ($i + 1)], 'items' => [], 'asked' => [], 'problems' => ['kein Termin']];
				continue;
			}
			[$start, $end] = self::span($raw['start'] ?? null, $raw['end'] ?? null, $problems, 'start/end');
			$event = [
				'slug' => $raw['slug'] ?? null,
				'title' => $raw['title'] ?? null,
				'starts_at' => $start,
				'ends_at' => $end,
				'location' => $raw['location'] ?? null,
				'description' => $raw['description'] ?? null,
				'phone' => $raw['phone'] ?? null,
				'external_url' => $raw['external_url'] ?? null,
				'contact_uid' => $raw['contact'] ?? null,
				'deputy_uid' => $raw['deputy'] ?? null,
			];

			$items = [];
			foreach (is_array($raw['items'] ?? null) ? $raw['items'] : [] as $j => $item) {
				if (!is_array($item)) {
					$problems[] = 'Posten ' . ($j + 1) . ': kein Posten';
					continue;
				}
				$slotStart = $slotEnd = null;
				if (($item['slot_start'] ?? null) !== null) {
					[$slotStart, $slotEnd] = self::span($item['slot_start'], $item['slot_end'] ?? null, $problems, 'Posten ' . ($j + 1) . ' slot');
					if ($slotEnd === $slotStart) {
						$slotEnd = null;
					}
				}
				$deadline = ($item['deadline'] ?? null) !== null
					? self::moment((string)$item['deadline'], '23:59', $problems, 'Posten ' . ($j + 1) . ' deadline')
					: null;
				$items[] = [
					'kind' => $item['kind'] ?? null,
					'title' => $item['title'] ?? null,
					'hint' => $item['hint'] ?? null,
					'target' => $item['target'] ?? null,
					'unit' => $item['unit'] ?? null,
					'slot_starts_at' => $slotStart,
					'slot_ends_at' => $slotEnd,
					'deadline' => $deadline,
					'internal' => $item['internal'] ?? false,
				];
			}

			$asked = [];
			foreach (is_array($raw['asked'] ?? null) ? $raw['asked'] : [] as $k => $entry) {
				$uid = is_array($entry) ? ($entry['uid'] ?? null) : $entry;
				if (!is_string($uid) || trim($uid) === '') {
					$problems[] = 'Angefragt ' . ($k + 1) . ': Konto fehlt';
					continue;
				}
				[$hint, $hintErrors] = AskRules::hint(is_array($entry) ? ($entry['hint'] ?? null) : null);
				if ($hintErrors !== []) {
					$problems[] = 'Angefragt ' . ($k + 1) . ': Vorschlag zu lang';
				}
				$asked[] = ['uid' => trim($uid), 'hint' => $hint];
			}
			$result[] = ['event' => $event, 'items' => $items, 'asked' => $asked, 'problems' => $problems];
		}
		return $result;
	}

	/**
	 * Beginn und Ende aus Ortszeit-Angaben wie „2026-12-24T13:30“ oder „2026-12-24“.
	 *
	 * @param list<string> $problems
	 * @return array{0: ?int, 1: ?int}
	 */
	public static function span(mixed $start, mixed $end, array &$problems = [], string $what = 'Zeit'): array {
		if (!is_string($start) || $start === '') {
			$problems[] = $what . ': Beginn fehlt';
			return [null, null];
		}
		if ($end === null || $end === '') {
			return str_contains($start, 'T')
				? [self::moment($start, null, $problems, $what), self::moment($start, null, $problems, $what)]
				: [self::moment($start, '00:00', $problems, $what), self::moment($start, '23:59', $problems, $what)];
		}
		return [self::moment($start, '00:00', $problems, $what), self::moment((string)$end, '23:59', $problems, $what)];
	}

	/** @param list<string> $problems */
	private static function moment(string $value, ?string $defaultTime, array &$problems, string $what): ?int {
		$parts = explode('T', $value, 2);
		$time = $parts[1] ?? $defaultTime;
		$ts = $time === null ? null : Zeit::at($parts[0], substr($time, 0, 5));
		if ($ts === null) {
			$problems[] = $what . ': „' . $value . '“ ist keine gültige Zeit';
		}
		return $ts;
	}
}
