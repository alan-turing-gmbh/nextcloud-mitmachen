<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Ask;

/**
 * Prüft die Eingaben zu Anfragen: den Vorschlag des Teams und die
 * Rückmeldung der angefragten Person. Fehler kommen als Codes je Feld.
 */
final class AskRules {
	public const MAX = 200;

	/**
	 * Rückmeldung: „yes“ (dabei) oder „no“ (kann nicht). Der freie Text sagt,
	 * was die Person übernimmt; bei einer Absage wird er verworfen.
	 *
	 * @return array{0: array{state: string, answer: ?string}, 1: array<string, list<string>>}
	 */
	public static function answer(mixed $state, mixed $answer): array {
		$errors = [];
		if (!in_array($state, [Ask::YES, Ask::NO], true)) {
			$errors['state'][] = 'inclusion';
		}
		$text = $state === Ask::NO ? null : self::text($answer);
		if ($text !== null && mb_strlen($text) > self::MAX) {
			$errors['answer'][] = 'length';
		}
		return [['state' => is_string($state) ? $state : '', 'answer' => $text], $errors];
	}

	/**
	 * Vorschlag des Teams, was die Person übernehmen könnte. Darf leer sein.
	 *
	 * @return array{0: ?string, 1: list<string>}
	 */
	public static function hint(mixed $hint): array {
		$text = self::text($hint);
		return [$text, $text !== null && mb_strlen($text) > self::MAX ? ['length'] : []];
	}

	private static function text(mixed $value): ?string {
		if (!is_string($value) && !is_int($value) && !is_float($value)) {
			return null;
		}
		// Eine Zeile: Zeilenumbrüche und mehrfache Leerzeichen werden zu einem Leerzeichen
		$value = trim((string)preg_replace('/\s+/u', ' ', (string)$value));
		return $value === '' ? null : $value;
	}
}
