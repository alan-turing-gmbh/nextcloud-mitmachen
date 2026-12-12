<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Kleines Kalenderblatt für die Einträge im Dashboard: Monat und Tag.
 * Das Dashboard zeigt es rund an, deshalb steht alles in der Mitte.
 */
final class DateIcon {
	/** Braun für „Hier wird Hilfe gebraucht“, wie auf den öffentlichen Seiten */
	private const HELP = '#8a4600';

	/** @param string $primary Hauptfarbe für alle anderen Blätter, siehe Organisation::colour() */
	public static function svg(\DateTimeImmutable $date, string $variant, string $locale, string $primary = Organisation::DEFAULT_COLOUR): string {
		$color = $variant === 'offen' ? self::HELP : $primary;
		$month = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $date->getTimezone(), \IntlDateFormatter::GREGORIAN, 'LLL');
		$monthText = mb_strtoupper(rtrim((string)$month->format($date), '.'));
		$day = $date->format('j');

		return '<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 44 44">'
			. '<rect width="44" height="44" rx="10" fill="' . $color . '"/>'
			. '<text x="22" y="18" text-anchor="middle" font-family="sans-serif" font-size="9" font-weight="700" letter-spacing=".6" fill="#fff">'
			. htmlspecialchars($monthText, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</text>'
			. '<text x="22" y="34" text-anchor="middle" font-family="sans-serif" font-size="16" font-weight="700" fill="#fff">'
			. $day . '</text>'
			. '</svg>';
	}
}
