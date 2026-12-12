<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Wer welchen Dienst in welchem Termin übernimmt.
 *
 * @method int getAppointmentId()
 * @method void setAppointmentId(int $appointmentId)
 * @method int getDutyId()
 * @method void setDutyId(int $dutyId)
 * @method int getSeat()
 * @method void setSeat(int $seat)
 * @method string getKind()
 * @method void setKind(string $kind)
 * @method ?string getUserId()
 * @method void setUserId(?string $userId)
 * @method ?int getPersonId()
 * @method void setPersonId(?int $personId)
 * @method ?string getNote()
 * @method void setNote(?string $note)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Assignment extends Entity {
	/** Jemand mit Nextcloud-Konto */
	public const KIND_USER = 'user';
	/** Jemand ohne Konto, siehe Person */
	public const KIND_PERSON = 'person';
	/** Der Dienst wird in diesem Termin nicht gebraucht */
	public const KIND_NONE = 'none';

	protected $appointmentId = 0;
	protected $dutyId = 0;
	protected $seat = 0;
	// Leer und nicht „user“: Die Nextcloud speichert beim Anlegen nur Felder,
	// deren Wert sich von der Voreinstellung hier unterscheidet.
	protected $kind = '';
	protected $userId = null;
	protected $personId = null;
	protected $note = null;
	protected $createdAt = 0;

	public function __construct() {
		$this->addType('appointmentId', 'integer');
		$this->addType('dutyId', 'integer');
		$this->addType('seat', 'integer');
		$this->addType('personId', 'integer');
		$this->addType('createdAt', 'integer');
	}
}
