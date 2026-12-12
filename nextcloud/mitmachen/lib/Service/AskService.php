<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Db\AskMapper;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\EventMapper;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\ItemMapper;
use OCA\Mitmachen\Db\Signup;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * Anfragen an bestimmte Personen. Das Team legt für eine Veranstaltung fest,
 * wer gefragt ist (Nextcloud-Konten). Jede angefragte Person meldet zurück,
 * was sie übernimmt: als freien Text, mit einem Klick auf einen Posten der
 * Veranstaltung oder beides. Ein übernommener Posten ist eine gewöhnliche
 * Zusage und zählt deshalb auch auf den öffentlichen Seiten mit.
 *
 * @psalm-import-type ItemStatus from Status
 */
class AskService {
	use TTransactional;

	public function __construct(
		private IDBConnection $db,
		private AskMapper $asks,
		private EventMapper $events,
		private ItemMapper $items,
		private SignupMapper $signups,
		private SignupService $signupService,
		private IUserManager $users,
		private IGroupManager $groups,
		private ITimeFactory $time,
		private Mails $mails,
	) {
	}

	public function name(string $uid): string {
		return $this->users->getDisplayName($uid) ?? $uid;
	}

	// ------------------------------------------------------------------ Team

	/**
	 * Fragt ein Konto für eine Veranstaltung an. Ist es schon angefragt, wird
	 * höchstens der Vorschlag ersetzt; die Rückmeldung bleibt.
	 *
	 * @return array{0: Ask, 1: bool} die Anfrage und ob sie neu ist
	 * @throws InvalidInput Felder uid, hint
	 */
	public function ask(Event $event, string $uid, mixed $hint, ?string $by): array {
		[$hint, $errors] = AskRules::hint($hint);
		$fields = $errors === [] ? [] : ['hint' => $errors];
		// Das Konto so schreiben, wie die Nextcloud es führt
		$user = $uid === '' ? null : $this->users->get($uid);
		if ($user === null) {
			$fields['uid'] = ['inclusion'];
		}
		if ($fields !== []) {
			throw new InvalidInput($fields);
		}
		$uid = $user->getUID();

		$existing = $this->asks->find($event->getId(), $uid);
		if ($existing === null) {
			$ask = new Ask();
			$ask->setEventId($event->getId());
			$ask->setUid($uid);
			$ask->setHint($hint);
			$ask->setAskedBy($by);
			$ask->setCreatedAt($this->time->getTime());
			try {
				$ask = $this->asks->insert($ask);
				// Wer sich selbst anfragt, braucht keine Mail; beim Einlesen ($by ist null) auch nicht.
				if ($by !== null && $by !== $uid) {
					$this->mails->asked($ask->getId());
				}
				return [$ask, true];
			} catch (DbException $e) {
				// Gleichzeitig von jemand anderem angefragt
				$existing = $this->asks->find($event->getId(), $uid);
				if ($existing === null) {
					throw $e;
				}
			}
		}
		if ($hint !== null && $hint !== $existing->getHint()) {
			$existing->setHint($hint);
			$this->asks->update($existing);
		}
		return [$existing, false];
	}

	/**
	 * Fragt alle aktiven Mitglieder einer Gruppe an.
	 *
	 * @return array{0: int, 1: int} neu angefragt, waren schon angefragt
	 * @throws InvalidInput Felder group, hint
	 */
	public function askGroup(Event $event, string $gid, mixed $hint, ?string $by): array {
		$group = $gid === '' ? null : $this->groups->get($gid);
		if ($group === null) {
			throw new InvalidInput(['group' => ['inclusion']]);
		}
		$new = $known = 0;
		foreach ($group->getUsers() as $user) {
			if (!$user->isEnabled()) {
				continue;
			}
			[, $created] = $this->ask($event, $user->getUID(), $hint, $by);
			$created ? $new++ : $known++;
		}
		return [$new, $known];
	}

	/**
	 * Nimmt eine Anfrage zurück. Die Rückmeldung und die Posten, die die
	 * Person für diese Veranstaltung übernommen hat, werden gelöscht.
	 *
	 * @return ?array{0: Ask, 1: int} die gelöschte Anfrage und die Zahl der gelöschten Zusagen
	 */
	public function remove(int $askId): ?array {
		return $this->atomic(function () use ($askId): ?array {
			$ask = $this->asks->findById($askId);
			if ($ask === null) {
				return null;
			}
			$own = $this->ownSignups($ask->getEventId(), $ask->getUid());
			foreach ($own as $signup) {
				$this->signups->delete($signup);
			}
			$this->asks->delete($ask);
			return [$ask, count($own)];
		}, $this->db);
	}

	/**
	 * Konten und Gruppen, die das Team anfragen kann.
	 *
	 * @param list<string> $exceptUids schon angefragt
	 * @return array{users: array<string, string>, groups: array<string, string>} jeweils ID → Anzeigename
	 */
	public function candidates(array $exceptUids): array {
		$users = [];
		foreach ($this->users->searchDisplayName('', 500) as $user) {
			if ($user->isEnabled() && !in_array($user->getUID(), $exceptUids, true)) {
				$users[$user->getUID()] = $user->getDisplayName();
			}
		}
		asort($users, SORT_NATURAL | SORT_FLAG_CASE);
		$groups = [];
		foreach ($this->groups->search('', 200) as $group) {
			if ($group->getGID() !== 'admin') {
				$groups[$group->getGID()] = $group->getDisplayName();
			}
		}
		asort($groups, SORT_NATURAL | SORT_FLAG_CASE);
		return ['users' => $users, 'groups' => $groups];
	}

	// --------------------------------------------------------------- Ansehen

	public function find(int $eventId, string $uid): ?Ask {
		return $uid === '' ? null : $this->asks->find($eventId, $uid);
	}

	public function byId(int $id): ?Ask {
		return $this->asks->findById($id);
	}

	/**
	 * Kommende Veranstaltungen, für die das Konto angefragt ist, nach Beginn
	 * geordnet, mit den Posten, die es dort schon übernommen hat.
	 *
	 * @return list<array{ask: Ask, event: Event, posts: list<array{0: Item, 1: Signup}>}>
	 */
	public function forUser(string $uid): array {
		$pairs = $this->upcoming($uid);
		if ($pairs === []) {
			return [];
		}
		$itemsByEvent = $this->items->findByEvents(array_map(static fn (array $p): int => $p[1]->getId(), $pairs));
		$items = [];
		foreach ($itemsByEvent as $list) {
			foreach ($list as $item) {
				$items[$item->getId()] = $item;
			}
		}
		$posts = [];
		foreach ($this->signups->findByUid($uid, array_keys($items)) as $signup) {
			$item = $items[$signup->getItemId()];
			$posts[$item->getEventId()][] = [$item, $signup];
		}
		return array_map(static fn (array $p): array => [
			'ask' => $p[0],
			'event' => $p[1],
			'posts' => $posts[$p[1]->getId()] ?? [],
		], $pairs);
	}

	/**
	 * Wie viele kommende Anfragen das Konto hat und wie viele davon noch ohne Rückmeldung sind.
	 *
	 * @return array{0: int, 1: int} alle, offene
	 */
	public function counts(string $uid): array {
		$pairs = $this->upcoming($uid);
		return [count($pairs), count(array_filter($pairs, static fn (array $p): bool => $p[0]->isOpen()))];
	}

	/** @return list<array{0: Ask, 1: Event}> */
	private function upcoming(string $uid): array {
		if ($uid === '') {
			return [];
		}
		$asks = [];
		foreach ($this->asks->findByUid($uid) as $ask) {
			$asks[$ask->getEventId()] = $ask;
		}
		if ($asks === []) {
			return [];
		}
		$now = $this->time->getTime();
		$pairs = [];
		foreach ($this->events->findByIds(array_keys($asks)) as $event) {
			if (!$event->isPast($now)) {
				$pairs[] = [$asks[$event->getId()], $event];
			}
		}
		return $pairs;
	}

	/**
	 * Die Angefragten einer Veranstaltung mit Namen und übernommenen Posten, nach Namen geordnet.
	 *
	 * @param list<array{0: Item, 1: ItemStatus}> $withStatus Posten der Veranstaltung
	 * @param array<int, list<Signup>> $signupsByItem alle Zusagen je Posten
	 * @return list<array{ask: Ask, name: string, posts: list<array{0: Item, 1: Signup}>}>
	 */
	public function board(Event $event, array $withStatus, array $signupsByItem): array {
		$posts = [];
		foreach ($withStatus as [$item]) {
			foreach ($signupsByItem[$item->getId()] ?? [] as $signup) {
				if ($signup->getUid() !== null) {
					$posts[$signup->getUid()][] = [$item, $signup];
				}
			}
		}
		$rows = [];
		foreach ($this->asks->findByEvent($event->getId()) as $ask) {
			$rows[] = ['ask' => $ask, 'name' => $this->name($ask->getUid()), 'posts' => $posts[$ask->getUid()] ?? []];
		}
		usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['ask']->getId()] <=> [mb_strtolower($b['name']), $b['ask']->getId()]);
		return $rows;
	}

	/**
	 * Zahl der Anfragen und der noch offenen je Veranstaltung (Team-Übersicht).
	 *
	 * @param list<Event> $events
	 * @return array<int, array{0: int, 1: int}> Veranstaltungs-ID → [alle, offene]
	 */
	public function countsByEvent(array $events): array {
		$counts = [];
		foreach ($this->asks->findByEvents(array_map(static fn (Event $e): int => $e->getId(), $events)) as $eventId => $asks) {
			$counts[$eventId] = [count($asks), count(array_filter($asks, static fn (Ask $a): bool => $a->isOpen()))];
		}
		return $counts;
	}

	// ----------------------------------------------------------- Rückmelden

	/**
	 * Speichert die Rückmeldung. Bei „kann nicht“ werden die Posten wieder
	 * frei, die die Person für diese Veranstaltung übernommen hatte.
	 * Ansprechperson und Vertretung bekommen eine Nachricht, wenn sich etwas geändert hat.
	 *
	 * @throws InvalidInput Felder state, answer
	 * @throws SignupException closed/past, wenn die Veranstaltung vorbei ist
	 */
	public function answer(Ask $ask, Event $event, mixed $state, mixed $text): Ask {
		$this->assertUpcoming($event);
		[$values, $errors] = AskRules::answer($state, $text);
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}
		$changed = $values['state'] !== $ask->getState() || $values['answer'] !== $ask->getAnswer();

		$released = [];
		if ($values['state'] === Ask::NO) {
			$items = [];
			foreach ($this->items->findByEvent($event->getId()) as $item) {
				$items[$item->getId()] = $item;
			}
			foreach ($this->signups->findByUid($ask->getUid(), array_keys($items)) as $signup) {
				$this->signupService->cancel($signup, null, false);
				$released[] = Texte::postenZeile($items[$signup->getItemId()]);
			}
		}

		if ($changed) {
			$ask->setState($values['state']);
			$ask->setAnswer($values['answer']);
			$ask->setAnsweredAt($this->time->getTime());
			$ask = $this->asks->update($ask);
		}
		if ($changed || $released !== []) {
			$this->mails->askAnswered($ask->getId(), $released);
		}
		return $ask;
	}

	/**
	 * Die angefragte Person übernimmt einen Posten der Veranstaltung. Das
	 * gilt zugleich als Rückmeldung „dabei“.
	 *
	 * @return array{0: Signup, 1: Item}
	 * @throws SignupException|InvalidInput
	 */
	public function take(Ask $ask, Event $event, int $itemId, mixed $count, mixed $what): array {
		$item = $this->items->findById($itemId);
		if ($item === null || $item->getEventId() !== $event->getId()) {
			throw new SignupException('not_found');
		}
		$params = ['name' => mb_substr($this->name($ask->getUid()), 0, 80), 'what' => $what];
		if ($count !== null && $count !== '') {
			$params['count'] = $count;
		}
		[$signup] = $this->signupService->create($itemId, $params, null, $ask->getUid());

		if ($ask->getState() !== Ask::YES) {
			$ask->setState(Ask::YES);
			$ask->setAnsweredAt($this->time->getTime());
			$this->asks->update($ask);
		}
		return [$signup, $item];
	}

	/**
	 * Die angefragte Person gibt einen Posten wieder ab.
	 *
	 * @throws SignupException not_found, closed/past
	 */
	public function release(Ask $ask, Event $event, int $itemId): Item {
		$this->assertUpcoming($event);
		$item = $this->items->findById($itemId);
		$own = $item === null || $item->getEventId() !== $event->getId() ? [] : $this->signups->findByUid($ask->getUid(), [$itemId]);
		if ($item === null || $own === []) {
			throw new SignupException('not_found');
		}
		foreach ($own as $signup) {
			$this->signupService->cancel($signup);
		}
		return $item;
	}

	// ------------------------------------------------------------ Aufräumen

	/** Ein gelöschtes Konto: Seine Anfragen und die damit übernommenen Posten verschwinden. */
	public function forgetUser(string $uid): void {
		$this->atomic(function () use ($uid): void {
			$this->signups->deleteByUid($uid);
			$this->asks->deleteByUid($uid);
		}, $this->db);
	}

	/** @return list<Signup> */
	private function ownSignups(int $eventId, string $uid): array {
		$itemIds = array_map(static fn (Item $i): int => $i->getId(), $this->items->findByEvent($eventId));
		return $this->signups->findByUid($uid, $itemIds);
	}

	private function assertUpcoming(Event $event): void {
		if ($event->isPast($this->time->getTime())) {
			throw new SignupException('closed', 'past');
		}
	}
}
