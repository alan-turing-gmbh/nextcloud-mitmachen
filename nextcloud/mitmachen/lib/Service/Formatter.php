<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCP\IL10N;

/**
 * Zeitangaben für die Widgets, immer in deutscher Zeit (Europe/Berlin): Die
 * Termine finden vor Ort statt, egal wo das Dashboard gerade geöffnet wird.
 */
final class Formatter {
	public const TIMEZONE = 'Europe/Berlin';

	private \DateTimeZone $tz;
	private string $dayPattern;
	private string $timePattern;

	public function __construct(
		private string $locale,
		private string $allDayText,
	) {
		$this->tz = new \DateTimeZone(self::TIMEZONE);
		$patterns = new \IntlDatePatternGenerator($locale);
		$this->dayPattern = $patterns->getBestPattern('EEEdMMM') ?: 'EEE d MMM';
		$this->timePattern = $patterns->getBestPattern('Hm') ?: 'HH:mm';
	}

	public static function forL10N(IL10N $l): self {
		return new self($l->getLocaleCode() ?: $l->getLanguageCode(), $l->t('all day'));
	}

	/** „Fr., 4. Juni“ */
	public function day(int $timestamp): string {
		return $this->format($this->local($timestamp), $this->dayPattern);
	}

	/** „10:00“ */
	public function time(int $timestamp): string {
		return $this->format($this->local($timestamp), $this->timePattern);
	}

	/** „Januar 2027“ */
	public function month(int $timestamp): string {
		return $this->format($this->local($timestamp), 'LLLL y');
	}

	/** „Sonntag, 10. Januar 2027“ */
	public function fullDay(int $timestamp): string {
		$pattern = (new \IntlDatePatternGenerator($this->locale))->getBestPattern('EEEEdMMMMy') ?: 'EEEE, d. MMMM y';
		return $this->format($this->local($timestamp), $pattern);
	}

	/** „Do., 24. Dez., 15:00“, ohne Uhrzeit wenn der Termin um Mitternacht beginnt (ganztägig) */
	public function start(int $timestamp): string {
		$s = $this->local($timestamp);
		$day = $this->format($s, $this->dayPattern);
		return $s->format('H:i') === '00:00' ? $day : $day . ', ' . $this->format($s, $this->timePattern);
	}

	/**
	 * „Fr., 4. Juni, 14:00–18:00“, „Do., 24. Dez., ganztägig“, „So., 7. Feb., 10:00“
	 * oder über mehrere Tage „Fr., 4. Juni, 14:00 – So., 6. Juni, 18:00“.
	 */
	public function when(int $start, int $end): string {
		$s = $this->local($start);
		$e = $this->local($end);
		$fromMidnight = $s->format('H:i') === '00:00';
		$toMidnight = $e->format('H:i') === '23:59';

		if ($s->format('Y-m-d') === $e->format('Y-m-d')) {
			$day = $this->format($s, $this->dayPattern);
			if ($fromMidnight && $toMidnight) {
				return $day . ', ' . $this->allDayText;
			}
			if ($start === $end) {
				return $day . ', ' . $this->format($s, $this->timePattern);
			}
			return $day . ', ' . $this->format($s, $this->timePattern) . '–' . $this->format($e, $this->timePattern);
		}

		$from = $this->format($s, $this->dayPattern) . ($fromMidnight ? '' : ', ' . $this->format($s, $this->timePattern));
		$to = $this->format($e, $this->dayPattern) . ($toMidnight ? '' : ', ' . $this->format($e, $this->timePattern));
		return $from . ' – ' . $to;
	}

	/** Kalendertag in Berlin, z. B. „2027-06-04“ */
	public static function dateKey(int $timestamp): string {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
	}

	private function local(int $timestamp): \DateTimeImmutable {
		return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->tz);
	}

	private function format(\DateTimeImmutable $time, string $pattern): string {
		$formatter = new \IntlDateFormatter($this->locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $this->tz, \IntlDateFormatter::GREGORIAN, $pattern);
		return (string)$formatter->format($time);
	}
}
