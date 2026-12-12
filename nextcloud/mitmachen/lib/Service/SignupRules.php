<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Prüft die Angaben einer neuen Zusage. Pflicht ist nur der Name. Ein Kontakt
 * (E-Mail oder Telefon) wird nur mit Einwilligung gespeichert.
 * Fehler kommen als Codes je Feld („required“, „length“, „number“, „format“,
 * „consent“, „cast“); die Texte dazu stehen in der Oberfläche.
 */
final class SignupRules {
	/**
	 * @param array<string, mixed> $params Eingaben (name, count, what, message, contact, consent)
	 * @param string $kind Art des Postens
	 * @param bool $account Zusage mit Nextcloud-Konto: Das Team erreicht die Person über ihr Konto, ein Kontakt ist nicht nötig
	 * @return array{0: array{name: string, count: int, what: ?string, message: ?string, contact: ?string, consent: bool}, 1: array<string, list<string>>}
	 */
	public static function validate(array $params, string $kind, bool $account = false): array {
		$errors = [];
		$name = self::text($params['name'] ?? null);
		$what = self::text($params['what'] ?? null);
		$message = self::text($params['message'] ?? null);
		$contact = self::text($params['contact'] ?? null);
		$consent = self::bool($params['consent'] ?? false);

		if ($name === null) {
			$errors['name'][] = 'required';
		} elseif (mb_strlen($name) > 80) {
			$errors['name'][] = 'length';
		}

		$count = 1;
		if (array_key_exists('count', $params)) {
			$raw = $params['count'];
			if ($raw === null || $raw === '') {
				$errors['count'][] = 'required';
			} elseif (is_int($raw) || (is_string($raw) && preg_match('/^\s*-?\d{1,9}\s*$/', $raw))) {
				$count = (int)$raw;
				if ($count <= 0 || $count > 100) {
					$errors['count'][] = 'number';
				}
			} else {
				$errors['count'][] = 'cast';
			}
		}

		if ($what !== null && mb_strlen($what) > 80) {
			$errors['what'][] = 'length';
		}
		if ($message !== null && mb_strlen($message) > 1000) {
			$errors['message'][] = 'length';
		}

		// „Was genau?“ gibt es nur beim Mitbringen; beim Team zählt jede Rückmeldung als eine.
		if ($kind !== 'bring') {
			$what = null;
			unset($errors['what']);
		}
		if ($kind === 'team') {
			$count = 1;
			unset($errors['count']);
		}

		if ($kind === 'team' && $contact === null && !$account) {
			$errors['contact'][] = 'required';
		}
		if ($contact !== null) {
			if (mb_strlen($contact) > 120) {
				$errors['contact'][] = 'length';
			} elseif (!self::isEmail($contact) && !self::isPhone($contact)) {
				$errors['contact'][] = 'format';
			}
			if (!$consent) {
				$errors['consent'][] = 'consent';
			}
		} else {
			$consent = false;
		}

		return [[
			'name' => (string)$name,
			'count' => $count,
			'what' => $what,
			'message' => $message,
			'contact' => $contact,
			'consent' => $consent,
		], $errors];
	}

	public static function isEmail(string $contact): bool {
		return preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $contact) === 1;
	}

	public static function isPhone(string $contact): bool {
		return preg_match('/^\+?[0-9 ()\/\-]{5,}$/', $contact) === 1;
	}

	/** Schlüssel für den Link „Meine Zusage“: 18 Zufallsbytes, 24 Zeichen */
	public static function newToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
	}

	private static function text(mixed $value): ?string {
		if (!is_string($value) && !is_int($value) && !is_float($value)) {
			return null;
		}
		$value = trim((string)$value);
		return $value === '' ? null : $value;
	}

	private static function bool(mixed $value): bool {
		return $value === true || $value === 1 || (is_string($value) && in_array(strtolower($value), ['true', '1', 'on', 'yes'], true));
	}
}
