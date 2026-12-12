<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Ein Posten einer Veranstaltung. Jeder Posten hat genau eine Art:
 *
 *  - attend: Teilnehmen („Ich komme“, mit Personenzahl)
 *  - bring:  Mitbringen (mit oder ohne Zielmenge)
 *  - help:   Helfen (Aufgabe mit Zeitfenster und Personenzahl)
 *  - team:   Im Team mitmachen (Interesse bekunden, Kontakt Pflicht)
 *
 * Ein Posten „nur für Angefragte“ (internal) steht nicht auf den öffentlichen
 * Seiten. Ihn übernehmen nur Personen, die das Team für die Veranstaltung
 * angefragt hat.
 *
 * @method int getEventId()
 * @method void setEventId(int $eventId)
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method ?string getHint()
 * @method void setHint(?string $hint)
 * @method ?int getTarget()
 * @method void setTarget(?int $target)
 * @method ?string getUnit()
 * @method void setUnit(?string $unit)
 * @method ?int getSlotStartsAt()
 * @method void setSlotStartsAt(?int $slotStartsAt)
 * @method ?int getSlotEndsAt()
 * @method void setSlotEndsAt(?int $slotEndsAt)
 * @method ?int getDeadline()
 * @method void setDeadline(?int $deadline)
 * @method int getPosition()
 * @method void setPosition(int $position)
 * @method ?bool getInternal()
 * @method void setInternal(bool $internal)
 */
class Item extends Entity {
	public const KINDS = ['attend', 'bring', 'help', 'team'];

	protected $eventId = 0;
	protected $kind = '';
	protected $title = '';
	protected $hint = null;
	protected $target = null;
	protected $unit = null;
	protected $slotStartsAt = null;
	protected $slotEndsAt = null;
	protected $deadline = null;
	protected $position = 0;
	// Wie in der Datenbank voreingestellt
	protected $internal = false;

	public function __construct() {
		$this->addType('eventId', 'integer');
		$this->addType('target', 'integer');
		$this->addType('slotStartsAt', 'integer');
		$this->addType('slotEndsAt', 'integer');
		$this->addType('deadline', 'integer');
		$this->addType('position', 'integer');
		$this->addType('internal', 'boolean');
	}

	public function isInternal(): bool {
		return (bool)$this->getInternal();
	}
}
