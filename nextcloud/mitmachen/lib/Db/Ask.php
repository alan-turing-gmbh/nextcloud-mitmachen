<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Eine Anfrage: Das Team bittet ein Nextcloud-Konto um Rückmeldung zu einer
 * Veranstaltung. Wer mitmacht, steht fest; was die Person übernimmt, trägt
 * sie selbst ein.
 *
 * @method int getEventId()
 * @method void setEventId(int $eventId)
 * @method string getUid()
 * @method void setUid(string $uid)
 * @method ?string getHint()
 * @method void setHint(?string $hint)
 * @method string getState()
 * @method void setState(string $state)
 * @method ?string getAnswer()
 * @method void setAnswer(?string $answer)
 * @method ?int getAnsweredAt()
 * @method void setAnsweredAt(?int $answeredAt)
 * @method ?string getAskedBy()
 * @method void setAskedBy(?string $askedBy)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Ask extends Entity {
	public const OPEN = 'open';
	public const YES = 'yes';
	public const NO = 'no';

	protected $eventId = 0;
	protected $uid = '';
	protected $hint = null;
	// Wie in der Datenbank voreingestellt
	protected $state = self::OPEN;
	protected $answer = null;
	protected $answeredAt = null;
	protected $askedBy = null;
	protected $createdAt = 0;

	public function __construct() {
		$this->addType('eventId', 'integer');
		$this->addType('answeredAt', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function isOpen(): bool {
		return $this->getState() === self::OPEN;
	}
}
