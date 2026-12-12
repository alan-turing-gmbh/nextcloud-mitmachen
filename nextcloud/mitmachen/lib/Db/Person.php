<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Jemand ohne Nextcloud-Konto, der Dienste übernimmt. Das kann auch ein Kreis
 * sein („Jugendgruppe“). Gespeichert wird nur der Name.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method string getToken()
 * @method void setToken(string $token)
 * @method ?string getAllowed()
 * @method void setAllowed(?string $allowed)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Person extends Entity {
	protected $name = '';
	protected $token = '';
	protected $allowed = null;
	protected $createdAt = 0;

	public function __construct() {
		$this->addType('createdAt', 'integer');
	}

	/** @return list<int> Dienste mit Einschränkung, die diese Person übernehmen darf */
	public function getAllowedIds(): array {
		$list = json_decode($this->allowed ?? '[]', true);
		return is_array($list) ? array_values(array_unique(array_map('intval', $list))) : [];
	}

	/** @param list<int> $ids */
	public function setAllowedIds(array $ids): void {
		$ids = array_values(array_unique(array_map('intval', $ids)));
		sort($ids);
		$this->setAllowed($ids === [] ? null : json_encode($ids));
	}
}
