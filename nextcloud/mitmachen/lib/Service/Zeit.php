<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Zeitangaben in deutscher Zeit (Europe/Berlin), so wie sie auf Aushängen
 * und in den E-Mails stehen. Gespeichert wird Unix-Zeit.
 */
final class Zeit {
	public const ZONE = 'Europe/Berlin';

	private const WOCHENTAGE = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
	private const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

	public static function zone(): \DateTimeZone {
		return new \DateTimeZone(self::ZONE);
	}

	/** Ortszeit („2027-06-04“, „14:00“) als Unix-Zeit; null bei ungültigen Angaben */
	public static function at(string $date, string $time): ?int {
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) {
			return null;
		}
		$dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, self::zone());
		// Ungültige Tage („2027-02-31“) rechnet PHP in den nächsten Monat um: ablehnen.
		// Uhrzeiten in der Lücke der Sommerzeit-Umstellung rücken eine Stunde vor.
		if ($dt === false || $dt->format('Y-m-d') !== $date || (int)substr($time, 0, 2) > 23 || (int)substr($time, 3, 2) > 59) {
			return null;
		}
		return $dt->getTimestamp();
	}

	/** Eingabe aus einem Formular („2027-06-04T14:00“) als Unix-Zeit; null bei leer oder ungültig */
	public static function parseLocal(?string $value): ?int {
		$value = trim((string)$value);
		if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(?::\d{2})?$/', $value, $m)) {
			return null;
		}
		return self::at($m[1], $m[2]);
	}

	/**
	 * Verschiebt um ganze Tage in Ortszeit: „Samstag 15 Uhr“ bleibt 15 Uhr,
	 * auch wenn dazwischen die Uhr umgestellt wird.
	 */
	public static function shiftDays(?int $timestamp, int $days): ?int {
		if ($timestamp === null) {
			return null;
		}
		$local = self::local($timestamp);
		$day = $local->setTime(12, 0)->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
		return self::at($day, $local->format('H:i'));
	}

	/** Ganze Tage von einem Kalendertag zum anderen (Ortszeit) */
	public static function daysBetween(string $fromDay, string $toDay): ?int {
		$from = \DateTimeImmutable::createFromFormat('!Y-m-d', $fromDay, new \DateTimeZone('UTC'));
		$to = \DateTimeImmutable::createFromFormat('!Y-m-d', $toDay, new \DateTimeZone('UTC'));
		if ($from === false || $to === false || $from->format('Y-m-d') !== $fromDay || $to->format('Y-m-d') !== $toDay) {
			return null;
		}
		return (int)round(($to->getTimestamp() - $from->getTimestamp()) / 86400);
	}

	public static function local(int $timestamp): \DateTimeImmutable {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(self::zone());
	}

	/** Für Eingabefelder: „2027-06-04T14:00“ */
	public static function localInput(?int $timestamp): string {
		return $timestamp === null ? '' : self::local($timestamp)->format('Y-m-d\TH:i');
	}

	/** Für die JSON-Schnittstelle: „2027-06-04T12:00:00Z“ */
	public static function iso(?int $timestamp): ?string {
		return $timestamp === null ? null : gmdate('Y-m-d\TH:i:s\Z', $timestamp);
	}

	/** Kalendertag in Berlin: „2027-06-04“ */
	public static function dayKey(int $timestamp): string {
		return self::local($timestamp)->format('Y-m-d');
	}

	public static function year(int $timestamp): int {
		return (int)self::local($timestamp)->format('Y');
	}

	/** „Samstag, 3. Oktober 2027“ */
	public static function dateLong(int $timestamp): string {
		$d = self::local($timestamp);
		return self::WOCHENTAGE[(int)$d->format('N') - 1] . ', ' . $d->format('j') . '. '
			. self::MONATE[(int)$d->format('n') - 1] . ' ' . $d->format('Y');
	}

	/** „Sa 3.10.“ */
	public static function dateShort(int $timestamp): string {
		$d = self::local($timestamp);
		return mb_substr(self::WOCHENTAGE[(int)$d->format('N') - 1], 0, 2) . ' ' . $d->format('j') . '.' . $d->format('n') . '.';
	}

	/** Uhrzeit wie auf einem Aushang: „9.30“ oder „14“ (volle Stunde) */
	public static function time(int $timestamp): string {
		$d = self::local($timestamp);
		return $d->format('i') === '00' ? $d->format('G') : $d->format('G') . '.' . $d->format('i');
	}

	/** „Sa 3.10., 15–17 Uhr“, „Sa 3.10., 15 Uhr“ oder null ohne Zeitfenster */
	public static function slot(?int $start, ?int $end): ?string {
		if ($start === null) {
			return null;
		}
		if ($end === null) {
			return self::dateShort($start) . ', ' . self::time($start) . ' Uhr';
		}
		return self::dateShort($start) . ', ' . self::time($start) . '–' . self::time($end) . ' Uhr';
	}

	/** „Juni 2027“ */
	public static function monthName(int $timestamp): string {
		$d = self::local($timestamp);
		return self::MONATE[(int)$d->format('n') - 1] . ' ' . $d->format('Y');
	}

	/** „14.11.2027“ */
	public static function dateNumeric(int $timestamp): string {
		return self::local($timestamp)->format('d.m.Y');
	}
}
