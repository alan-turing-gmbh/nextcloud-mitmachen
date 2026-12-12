<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Ein Dienst im Termin, zum Beispiel Technik oder Kasse.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method ?string getGroupId()
 * @method void setGroupId(?string $groupId)
 */
class Duty extends Entity {
	protected $name = '';
	protected $sortOrder = 0;
	protected $groupId = null;

	public function __construct() {
		$this->addType('sortOrder', 'integer');
	}

	/** Darf den Dienst nur ein bestimmter Kreis übernehmen? */
	public function isRestricted(): bool {
		return $this->groupId !== null && $this->groupId !== '';
	}
}
