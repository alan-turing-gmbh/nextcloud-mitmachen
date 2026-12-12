<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCA\Mitmachen\Service\Formatter;
use OCP\AppFramework\Db\Entity;

/**
 * Ein Termin im Dienstplan.
 *
 * @method string getDateKey()
 * @method void setDateKey(string $dateKey)
 * @method ?string getTimeKey()
 * @method void setTimeKey(?string $timeKey)
 * @method ?string getTitle()
 * @method void setTitle(?string $title)
 * @method ?string getNotes()
 * @method void setNotes(?string $notes)
 * @method ?string getColor()
 * @method void setColor(?string $color)
 */
class Appointment extends Entity {
	protected $dateKey = '';
	protected $timeKey = null;
	protected $title = null;
	protected $notes = null;
	protected $color = null;

	/** Beginn als Unix-Zeit. Ohne bekannte Uhrzeit: Mitternacht in Berlin. */
	public function startsAt(): int {
		$start = \DateTimeImmutable::createFromFormat(
			'!Y-m-d H:i',
			$this->dateKey . ' ' . ($this->timeKey ?? '00:00'),
			new \DateTimeZone(Formatter::TIMEZONE),
		);
		return $start === false ? 0 : $start->getTimestamp();
	}

	/** Überschrift: der Titel, sonst die Besonderheit */
	public function label(string $fallback): string {
		foreach ([$this->title, $this->notes] as $text) {
			if ($text !== null && trim($text) !== '') {
				return $text;
			}
		}
		return $fallback;
	}

	/** Die Besonderheit, wenn sie nicht schon als Überschrift dient */
	public function extra(): string {
		$hasTitle = $this->title !== null && trim($this->title) !== '';
		return $hasTitle ? trim((string)$this->notes) : '';
	}
}
