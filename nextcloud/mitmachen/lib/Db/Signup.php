<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Eine Zusage zu einem Posten. Pflicht ist nur der Name. Ein Kontakt
 * (E-Mail oder Telefon) wird nur mit Einwilligung gespeichert; der Zeitpunkt
 * der Einwilligung steht in consent_at. Sagt eine angefragte Person mit
 * ihrem Nextcloud-Konto zu, steht das Konto in uid.
 *
 * @method int getItemId()
 * @method void setItemId(int $itemId)
 * @method ?string getName()
 * @method void setName(?string $name)
 * @method int getCount()
 * @method void setCount(int $count)
 * @method ?string getWhat()
 * @method void setWhat(?string $what)
 * @method ?string getMessage()
 * @method void setMessage(?string $message)
 * @method ?string getContact()
 * @method void setContact(?string $contact)
 * @method ?int getConsentAt()
 * @method void setConsentAt(?int $consentAt)
 * @method ?string getCancelToken()
 * @method void setCancelToken(?string $cancelToken)
 * @method ?bool getByTeam()
 * @method void setByTeam(bool $byTeam)
 * @method ?int getRemindedAt()
 * @method void setRemindedAt(?int $remindedAt)
 * @method ?int getAnonymizedAt()
 * @method void setAnonymizedAt(?int $anonymizedAt)
 * @method ?string getUid()
 * @method void setUid(?string $uid)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Signup extends Entity {
	protected $itemId = 0;
	protected $name = null;
	// Wie in der Datenbank voreingestellt: 1
	protected $count = 1;
	protected $what = null;
	protected $message = null;
	protected $contact = null;
	protected $consentAt = null;
	protected $cancelToken = null;
	protected $byTeam = false;
	protected $remindedAt = null;
	protected $anonymizedAt = null;
	// Nextcloud-Konto, wenn eine angefragte Person selbst zugesagt hat
	protected $uid = null;
	protected $createdAt = 0;

	public function __construct() {
		$this->addType('itemId', 'integer');
		$this->addType('count', 'integer');
		$this->addType('consentAt', 'integer');
		$this->addType('byTeam', 'boolean');
		$this->addType('remindedAt', 'integer');
		$this->addType('anonymizedAt', 'integer');
		$this->addType('createdAt', 'integer');
	}

	public function isByTeam(): bool {
		return (bool)$this->getByTeam();
	}

	/** E-Mail-Adresse, falls der Kontakt eine E-Mail ist und eingewilligt wurde */
	public function email(): ?string {
		$contact = $this->getContact();
		if ($contact === null || $this->getConsentAt() === null) {
			return null;
		}
		return \OCA\Mitmachen\Service\SignupRules::isEmail($contact) ? $contact : null;
	}
}
