<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Eine Veranstaltung, z. B. das Ortsfest. Hat Posten, bei denen man mitmachen kann.
 *
 * @method string getSlug()
 * @method void setSlug(string $slug)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method int getStartsAt()
 * @method void setStartsAt(int $startsAt)
 * @method int getEndsAt()
 * @method void setEndsAt(int $endsAt)
 * @method ?string getLocation()
 * @method void setLocation(?string $location)
 * @method ?string getDescription()
 * @method void setDescription(?string $description)
 * @method ?string getPhone()
 * @method void setPhone(?string $phone)
 * @method ?string getExternalUrl()
 * @method void setExternalUrl(?string $externalUrl)
 * @method ?string getContactUid()
 * @method void setContactUid(?string $contactUid)
 * @method ?string getDeputyUid()
 * @method void setDeputyUid(?string $deputyUid)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Event extends Entity {
	protected $slug = '';
	protected $title = '';
	protected $startsAt = 0;
	protected $endsAt = 0;
	protected $location = null;
	protected $description = null;
	protected $phone = null;
	protected $externalUrl = null;
	protected $contactUid = null;
	protected $deputyUid = null;
	protected $createdAt = 0;
	protected $updatedAt = 0;

	public function __construct() {
		$this->addType('startsAt', 'integer');
		$this->addType('endsAt', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	public function isPast(int $now): bool {
		return $now > $this->getEndsAt();
	}
}
