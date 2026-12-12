<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Item;

/**
 * Prüft Veranstaltungen und Posten (Einlesen und Formulare des Teams).
 * Fehler als Codes je Feld wie bei den Zusagen.
 */
final class EventRules {
	/**
	 * @param array{title?: mixed, slug?: mixed, starts_at?: ?int, ends_at?: ?int, location?: mixed, description?: mixed, phone?: mixed, external_url?: mixed, contact_uid?: mixed, deputy_uid?: mixed} $in
	 * @param callable(string): bool $slugTaken
	 * @return array{0: array{title: string, slug: string, starts_at: int, ends_at: int, location: ?string, description: ?string, phone: ?string, external_url: ?string, contact_uid: ?string, deputy_uid: ?string}, 1: array<string, list<string>>}
	 */
	public static function event(array $in, callable $slugTaken): array {
		$errors = [];
		$title = self::text($in['title'] ?? null);
		$slug = self::text($in['slug'] ?? null);
		$slug = $slug === null ? null : strtolower($slug);
		$start = $in['starts_at'] ?? null;
		$end = $in['ends_at'] ?? null;
		$url = self::text($in['external_url'] ?? null);

		if ($title === null) {
			$errors['title'][] = 'required';
		} elseif (mb_strlen($title) > 255) {
			$errors['title'][] = 'length';
		}
		if ($slug === null) {
			$errors['slug'][] = 'required';
		} elseif (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
			$errors['slug'][] = 'format';
		} elseif (strlen($slug) > 60) {
			$errors['slug'][] = 'length';
		} elseif ($slugTaken($slug)) {
			$errors['slug'][] = 'unique';
		}
		if ($start === null) {
			$errors['starts_at'][] = 'required';
		}
		if ($end === null) {
			$errors['ends_at'][] = 'required';
		}
		if ($start !== null && $end !== null && $end < $start) {
			$errors['ends_at'][] = 'order';
		}
		if ($url !== null && (!preg_match('~^https?://\S+$~i', $url) || strlen($url) > 500)) {
			$errors['external_url'][] = 'format';
		}
		foreach (['location' => 255, 'phone' => 50, 'description' => 4000] as $field => $max) {
			$value = self::text($in[$field] ?? null);
			if ($value !== null && mb_strlen($value) > $max) {
				$errors[$field][] = 'length';
			}
		}

		return [[
			'title' => (string)$title,
			'slug' => (string)$slug,
			'starts_at' => (int)$start,
			'ends_at' => (int)$end,
			'location' => self::text($in['location'] ?? null),
			'description' => self::text($in['description'] ?? null),
			'phone' => self::text($in['phone'] ?? null),
			'external_url' => $url,
			'contact_uid' => self::text($in['contact_uid'] ?? null),
			'deputy_uid' => self::text($in['deputy_uid'] ?? null),
		], $errors];
	}

	/**
	 * @param array{kind?: mixed, title?: mixed, hint?: mixed, target?: mixed, unit?: mixed, slot_starts_at?: ?int, slot_ends_at?: ?int, deadline?: ?int} $in
	 * @return array{0: array{kind: string, title: string, hint: ?string, target: ?int, unit: ?string, slot_starts_at: ?int, slot_ends_at: ?int, deadline: ?int}, 1: array<string, list<string>>}
	 */
	public static function item(array $in): array {
		$errors = [];
		$kind = self::text($in['kind'] ?? null);
		$title = self::text($in['title'] ?? null);
		$unit = self::text($in['unit'] ?? null);
		$start = $in['slot_starts_at'] ?? null;
		$end = $in['slot_ends_at'] ?? null;

		if ($kind === null) {
			$errors['kind'][] = 'required';
		} elseif (!in_array($kind, Item::KINDS, true)) {
			$errors['kind'][] = 'inclusion';
		}
		if ($title === null) {
			$errors['title'][] = 'required';
		} elseif (mb_strlen($title) > 255) {
			$errors['title'][] = 'length';
		}

		$target = null;
		$rawTarget = $in['target'] ?? null;
		if ($rawTarget !== null && $rawTarget !== '') {
			if (is_int($rawTarget) || (is_string($rawTarget) && preg_match('/^\s*-?\d{1,9}\s*$/', $rawTarget))) {
				$target = (int)$rawTarget;
				if ($target <= 0) {
					$errors['target'][] = 'number';
				}
			} else {
				$errors['target'][] = 'cast';
			}
		}

		if ($start === null && $end !== null) {
			$errors['slot_starts_at'][] = 'required';
		} elseif ($start !== null && $end !== null && $end <= $start) {
			$errors['slot_ends_at'][] = 'order';
		}
		$hint = self::text($in['hint'] ?? null);
		if ($hint !== null && mb_strlen($hint) > 1000) {
			$errors['hint'][] = 'length';
		}
		if ($unit !== null && mb_strlen($unit) > 50) {
			$errors['unit'][] = 'length';
		}

		// Beim Team gibt es keine Zielmenge: Interesse ist immer willkommen.
		if ($kind === 'team') {
			$target = null;
			unset($errors['target']);
		}
		// Bei Teilnehmen und Helfen wird in Personen gezählt.
		if ($kind === 'attend' || $kind === 'help') {
			$unit = 'Personen';
		}

		return [[
			'kind' => (string)$kind,
			'title' => (string)$title,
			'hint' => self::text($in['hint'] ?? null),
			'target' => $target,
			'unit' => $unit,
			'slot_starts_at' => $start,
			'slot_ends_at' => $end,
			'deadline' => $in['deadline'] ?? null,
			// Nur für Angefragte: nicht auf den öffentlichen Seiten
			'internal' => in_array($in['internal'] ?? false, [true, 1, '1', 'true', 'on'], true),
		], $errors];
	}

	private static function text(mixed $value): ?string {
		if (!is_string($value) && !is_int($value) && !is_float($value)) {
			return null;
		}
		$value = trim((string)$value);
		return $value === '' ? null : $value;
	}
}
