<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\EventMapper;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\ItemMapper;
use OCA\Mitmachen\Db\Signup;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Zusagen: anlegen (ohne Überbuchung), ansehen, zurücknehmen, Kontakt löschen.
 */
class SignupService {
	use TTransactional;

	public function __construct(
		private IDBConnection $db,
		private ItemMapper $items,
		private EventMapper $events,
		private SignupMapper $signups,
		private ITimeFactory $time,
		private Mails $mails,
	) {
	}

	/**
	 * Legt eine Zusage an. Der Posten wird dabei gesperrt, damit gleichzeitige
	 * Zusagen die Zielmenge nicht überschreiten.
	 *
	 * @param array<string, mixed> $params name, count, what, message, contact, consent
	 * @param ?string $actor Nextcloud-Konto, das die Zusage für jemanden einträgt (Team-Bereich)
	 * @param ?string $uid Nextcloud-Konto, das selbst zusagt (angefragte Person); je Posten nur einmal
	 * @return array{0: Signup, 1: Item, 2: Event}
	 * @throws SignupException|InvalidInput
	 */
	public function create(int $itemId, array $params, ?string $actor = null, ?string $uid = null): array {
		$now = $this->time->getTime();
		/** @var array{0: Signup, 1: Item, 2: Event} $result */
		$result = $this->atomic(function () use ($itemId, $params, $actor, $uid, $now): array {
			$item = $this->items->lock($itemId);
			$event = $item === null ? null : $this->events->findById($item->getEventId());
			if ($item === null || $event === null) {
				throw new SignupException('not_found');
			}
			// Posten „nur für Angefragte“ gibt es für die öffentliche Seite nicht.
			if ($item->isInternal() && $uid === null && $actor === null) {
				throw new SignupException('not_found');
			}
			// Mit externem Anmeldelink werden keine eigenen Zusagen angenommen.
			if ($event->getExternalUrl() !== null) {
				throw new SignupException('closed', 'external');
			}

			[$values, $errors] = SignupRules::validate($params, $item->getKind(), $uid !== null);
			if ($errors !== []) {
				throw new InvalidInput($errors);
			}
			if ($uid !== null && $this->signups->findByUid($uid, [$item->getId()]) !== []) {
				throw new SignupException('duplicate');
			}

			[$taken, $n] = $this->signups->sums([$item->getId()])[$item->getId()] ?? [0, 0];
			$status = Status::of($item, $event, $taken, $n, $now);
			if (!$status['open']) {
				throw new SignupException('closed', $status['closed_reason']);
			}
			if ($status['remaining'] !== null && $values['count'] > $status['remaining']) {
				throw new SignupException('too_many', null, $status['remaining']);
			}

			$signup = new Signup();
			$signup->setItemId($item->getId());
			$signup->setName($values['name']);
			$signup->setCount($values['count']);
			$signup->setWhat($values['what']);
			$signup->setMessage($values['message']);
			$signup->setContact($values['contact']);
			$signup->setConsentAt($values['contact'] !== null && $values['consent'] ? $now : null);
			$signup->setCancelToken(SignupRules::newToken());
			$signup->setByTeam($actor !== null);
			$signup->setUid($uid);
			$signup->setCreatedAt($now);
			return [$this->signups->insert($signup), $item, $event];
		}, $this->db);

		// Erst nach dem Speichern: Bestätigung und Nachricht an das Team
		$signup = $result[0];
		if ($signup->email() !== null) {
			$this->mails->confirmation($signup->getId());
		}
		// Wer selbst gehandelt hat, bekommt keine Nachricht über sich selbst.
		$this->mails->signupCreated($signup->getId(), $actor ?? $uid);
		return $result;
	}

	/**
	 * Zusage über den Schlüssel im Link „Meine Zusage“, mit Posten und Veranstaltung.
	 *
	 * @return ?array{0: Signup, 1: Item, 2: Event}
	 */
	public function byToken(string $token): ?array {
		return $this->withParents($this->signups->findByToken($token));
	}

	/** @return ?array{0: Signup, 1: Item, 2: Event} */
	public function byId(int $id): ?array {
		return $this->withParents($this->signups->findById($id));
	}

	/** @return ?array{0: Signup, 1: Item, 2: Event} */
	private function withParents(?Signup $signup): ?array {
		$item = $signup === null ? null : $this->items->findById($signup->getItemId());
		$event = $item === null ? null : $this->events->findById($item->getEventId());
		return $signup === null || $item === null || $event === null ? null : [$signup, $item, $event];
	}

	/** Kann die Zusage noch zurückgenommen werden? Bis zum Ende der Veranstaltung. */
	public function cancellable(Event $event): bool {
		return !$event->isPast($this->time->getTime());
	}

	/**
	 * Nimmt eine Zusage zurück: Sie wird vollständig gelöscht. Ansprechperson
	 * und Vertretung werden benachrichtigt (außer $actor, wer es selbst getan hat).
	 * Mit $notify = false unterbleibt die Nachricht, wenn der Aufrufer selbst eine schickt.
	 */
	public function cancel(Signup $signup, ?string $actor = null, bool $notify = true): void {
		$this->signups->delete($signup);
		if (!$notify) {
			return;
		}
		$this->mails->signupCancelled([
			'item' => $signup->getItemId(),
			'name' => (string)($signup->getName() ?? '(Name gelöscht)'),
			'count' => $signup->getCount(),
			'what' => $signup->getWhat(),
			'by_team' => $actor !== null,
			'actor' => $actor ?? $signup->getUid(),
		]);
	}

	/** Löscht Kontakt und Einwilligung, die Zusage bleibt bestehen. */
	public function forgetContact(Signup $signup): Signup {
		$signup->setContact(null);
		$signup->setConsentAt(null);
		return $this->signups->update($signup);
	}
}
