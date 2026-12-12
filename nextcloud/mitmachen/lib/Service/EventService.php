<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\AskMapper;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\EventMapper;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\ItemMapper;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Veranstaltungen und ihre Posten: lesen, mit Stand versehen, anlegen, ändern,
 * kopieren und löschen.
 *
 * @psalm-import-type ItemStatus from Status
 */
class EventService {
	use TTransactional;

	public function __construct(
		private IDBConnection $db,
		private EventMapper $events,
		private ItemMapper $items,
		private SignupMapper $signups,
		private ITimeFactory $time,
		private AskMapper $asks,
	) {
	}

	public function now(): int {
		return $this->time->getTime();
	}

	/** @return list<Event> */
	public function upcoming(?int $limit = null): array {
		return $this->events->findUpcoming($this->now(), $limit);
	}

	/**
	 * Veranstaltungen, die ganz oder teilweise im Jahr $year (Ortszeit) liegen.
	 *
	 * @return list<Event>
	 */
	public function year(int $year): array {
		$from = Zeit::at(sprintf('%04d-01-01', $year), '00:00');
		$to = Zeit::at(sprintf('%04d-01-01', $year + 1), '00:00');
		return $this->events->findBetween((int)$from, (int)$to);
	}

	/** Erstes und letztes Jahr mit Veranstaltungen (Ortszeit), oder null */
	public function yearRange(): ?array {
		$span = $this->events->span();
		return $span === null ? null : [Zeit::year($span[0]), Zeit::year($span[1])];
	}

	public function bySlug(string $slug): ?Event {
		return $this->events->findBySlug($slug);
	}

	public function byId(int $id): ?Event {
		return $this->events->findById($id);
	}

	public function item(int $id): ?Item {
		return $this->items->findById($id);
	}

	/** @return list<Item> */
	public function items(Event $event): array {
		return $this->items->findByEvent($event->getId());
	}

	/**
	 * Posten einer Veranstaltung mit ihrem Stand.
	 *
	 * @return list<array{0: Item, 1: ItemStatus}>
	 */
	public function withStatus(Event $event, ?int $now = null): array {
		return $this->withStatusMany([$event], $now)[$event->getId()];
	}

	/**
	 * Wie withStatus(), für viele Veranstaltungen mit zwei Abfragen.
	 *
	 * @param list<Event> $events
	 * @param bool $publicOnly ohne die Posten „nur für Angefragte“: für alles, was öffentlich zu sehen ist
	 * @return array<int, list<array{0: Item, 1: ItemStatus}>> Veranstaltungs-ID → Posten mit Stand
	 */
	public function withStatusMany(array $events, ?int $now = null, bool $publicOnly = false): array {
		$now ??= $this->now();
		$byEvent = $this->items->findByEvents(array_map(static fn (Event $e): int => $e->getId(), $events));
		$itemIds = [];
		foreach ($byEvent as $items) {
			foreach ($items as $item) {
				$itemIds[] = $item->getId();
			}
		}
		$sums = $this->signups->sums($itemIds);

		$result = [];
		foreach ($events as $event) {
			$withStatus = array_map(static function (Item $item) use ($event, $sums, $now): array {
				[$taken, $n] = $sums[$item->getId()] ?? [0, 0];
				return [$item, Status::of($item, $event, $taken, $n, $now)];
			}, $byEvent[$event->getId()] ?? []);
			$result[$event->getId()] = $publicOnly ? self::publicOnly($withStatus) : $withStatus;
		}
		return $result;
	}

	/**
	 * Lässt die Posten „nur für Angefragte“ weg.
	 *
	 * @param list<array{0: Item, 1: ItemStatus}> $withStatus
	 * @return list<array{0: Item, 1: ItemStatus}>
	 */
	public static function publicOnly(array $withStatus): array {
		return array_values(array_filter($withStatus, static fn (array $pair): bool => !$pair[0]->isInternal()));
	}

	/**
	 * Was noch fehlt, als Texte. Bei externer Anmeldung nichts.
	 *
	 * @param list<array{0: Item, 1: ItemStatus}> $withStatus
	 * @return list<string>
	 */
	public static function missingLines(Event $event, array $withStatus): array {
		if ($event->getExternalUrl() !== null) {
			return [];
		}
		return array_map(static fn (array $pair): string => $pair[1], Status::missing($withStatus));
	}

	/**
	 * @param list<int> $itemIds
	 * @return array<int, list<array{what: string, count: int}>>
	 */
	public function whats(array $itemIds): array {
		return $this->signups->whats($itemIds);
	}

	/**
	 * Zusagen der Posten, in der Reihenfolge des Eingangs (nur für das Team).
	 *
	 * @param list<int> $itemIds
	 * @return array<int, list<\OCA\Mitmachen\Db\Signup>>
	 */
	public function signupsByItem(array $itemIds): array {
		return $this->signups->findByItems($itemIds);
	}

	/** @return list<Event> */
	public function all(): array {
		return $this->events->findAllNewestFirst();
	}

	public function count(): int {
		return $this->events->count();
	}

	public function slugTaken(string $slug, ?int $exceptId = null): bool {
		$event = $this->events->findBySlug($slug);
		return $event !== null && $event->getId() !== $exceptId;
	}

	/**
	 * Legt eine Veranstaltung mit ihren Posten an (alles oder nichts).
	 *
	 * @param array<string, mixed> $eventIn Felder wie in EventRules::event()
	 * @param list<array<string, mixed>> $itemsIn Felder wie in EventRules::item()
	 * @throws InvalidInput
	 */
	public function create(array $eventIn, array $itemsIn): Event {
		[$values, $errors] = EventRules::event($eventIn, fn (string $slug): bool => $this->slugTaken($slug));
		$items = [];
		foreach ($itemsIn as $i => $itemIn) {
			[$itemValues, $itemErrors] = EventRules::item($itemIn);
			foreach ($itemErrors as $field => $codes) {
				$errors['items.' . $i . '.' . $field] = $codes;
			}
			$items[] = $itemValues;
		}
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}

		return $this->atomic(function () use ($values, $items): Event {
			$now = $this->now();
			$event = new Event();
			$event->setCreatedAt($now);
			$event->setUpdatedAt($now);
			$event = $this->events->insert(self::fillEvent($event, $values));
			foreach ($items as $position => $itemValues) {
				$item = new Item();
				$item->setEventId($event->getId());
				$item->setPosition($position);
				$this->items->insert(self::fillItem($item, $itemValues));
			}
			return $event;
		}, $this->db);
	}

	/**
	 * Ändert die Angaben einer Veranstaltung. Posten und Zusagen bleiben.
	 *
	 * @param array<string, mixed> $in Felder wie in EventRules::event()
	 * @throws InvalidInput
	 */
	public function update(Event $event, array $in): Event {
		[$values, $errors] = EventRules::event($in, fn (string $slug): bool => $this->slugTaken($slug, $event->getId()));
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}
		$event->setUpdatedAt($this->now());
		return $this->events->update(self::fillEvent($event, $values));
	}

	/**
	 * Löscht die Veranstaltung mit allen Posten, Zusagen und Anfragen.
	 *
	 * @return int Zahl der gelöschten Zusagen
	 */
	public function delete(Event $event): int {
		return $this->atomic(function () use ($event): int {
			$itemIds = array_map(static fn (Item $i): int => $i->getId(), $this->items->findByEvent($event->getId()));
			$signups = array_sum(array_map('count', $this->signups->findByItems($itemIds)));
			$this->signups->deleteByItems($itemIds);
			$this->items->deleteByEvent($event->getId());
			$this->asks->deleteByEvents([$event->getId()]);
			$this->events->delete($event);
			return $signups;
		}, $this->db);
	}

	/**
	 * Hängt einen Posten an die Veranstaltung an.
	 *
	 * @param array<string, mixed> $in Felder wie in EventRules::item()
	 * @throws InvalidInput
	 */
	public function addItem(Event $event, array $in): Item {
		[$values, $errors] = EventRules::item($in);
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}
		$item = new Item();
		$item->setEventId($event->getId());
		$item->setPosition($this->items->nextPosition($event->getId()));
		return $this->items->insert(self::fillItem($item, $values));
	}

	/**
	 * Ändert einen Posten. Die Zusagen bleiben; ist die neue Zielmenge kleiner
	 * als das schon Zugesagte, ist der Posten voll.
	 *
	 * @param array<string, mixed> $in
	 * @throws InvalidInput
	 */
	public function updateItem(Item $item, array $in): Item {
		[$values, $errors] = EventRules::item($in);
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}
		return $this->items->update(self::fillItem($item, $values));
	}

	/**
	 * Löscht einen Posten mit seinen Zusagen.
	 *
	 * @return int Zahl der gelöschten Zusagen
	 */
	public function deleteItem(Item $item): int {
		return $this->atomic(function () use ($item): int {
			$signups = count($this->signups->findByItems([$item->getId()])[$item->getId()]);
			$this->signups->deleteByItems([$item->getId()]);
			$this->items->delete($item);
			return $signups;
		}, $this->db);
	}

	/**
	 * Kopiert eine Veranstaltung mit allen Posten auf einen neuen ersten Tag,
	 * ohne Zusagen und ohne Anfragen. Ende, Zeitfenster und Fristen verschieben
	 * sich um dieselbe Zahl von Tagen (Ortszeit).
	 *
	 * @throws InvalidInput Felder start_date, slug
	 */
	public function copy(Event $event, string $startDate, string $slug): Event {
		$days = Zeit::daysBetween(Zeit::dayKey($event->getStartsAt()), trim($startDate));
		if ($days === null) {
			throw new InvalidInput(['start_date' => ['required']]);
		}
		$items = array_map(static fn (Item $item): array => [
			'kind' => $item->getKind(),
			'title' => $item->getTitle(),
			'hint' => $item->getHint(),
			'target' => $item->getTarget(),
			'unit' => $item->getUnit(),
			'slot_starts_at' => Zeit::shiftDays($item->getSlotStartsAt(), $days),
			'slot_ends_at' => Zeit::shiftDays($item->getSlotEndsAt(), $days),
			'deadline' => Zeit::shiftDays($item->getDeadline(), $days),
			'internal' => $item->isInternal(),
		], $this->items->findByEvent($event->getId()));

		return $this->create([
			'title' => $event->getTitle(),
			'slug' => $slug,
			'starts_at' => Zeit::shiftDays($event->getStartsAt(), $days),
			'ends_at' => Zeit::shiftDays($event->getEndsAt(), $days),
			'location' => $event->getLocation(),
			'description' => $event->getDescription(),
			'phone' => $event->getPhone(),
			'external_url' => $event->getExternalUrl(),
			'contact_uid' => $event->getContactUid(),
			'deputy_uid' => $event->getDeputyUid(),
		], $items);
	}

	/** Vorschlag für die Kopie: 52 Wochen später, also derselbe Wochentag */
	public static function nextYear(Event $event): string {
		return Zeit::dayKey((int)Zeit::shiftDays($event->getStartsAt(), 364));
	}

	/** „ortsfest-2027“ und der neue Tag „2028-06-02“ ergeben „ortsfest-2028“ */
	public static function slugWithYear(string $slug, string $day): string {
		return substr((string)preg_replace('/-\d{4}$/', '', $slug), 0, 55) . '-' . substr($day, 0, 4);
	}

	/** @param array<string, mixed> $values geprüfte Werte aus EventRules::event() */
	private static function fillEvent(Event $event, array $values): Event {
		$event->setSlug($values['slug']);
		$event->setTitle($values['title']);
		$event->setStartsAt($values['starts_at']);
		$event->setEndsAt($values['ends_at']);
		$event->setLocation($values['location']);
		$event->setDescription($values['description']);
		$event->setPhone($values['phone']);
		$event->setExternalUrl($values['external_url']);
		$event->setContactUid($values['contact_uid']);
		$event->setDeputyUid($values['deputy_uid']);
		return $event;
	}

	/** @param array<string, mixed> $values geprüfte Werte aus EventRules::item() */
	private static function fillItem(Item $item, array $values): Item {
		$item->setKind($values['kind']);
		$item->setTitle($values['title']);
		$item->setHint($values['hint']);
		$item->setTarget($values['target']);
		$item->setUnit($values['unit']);
		$item->setSlotStartsAt($values['slot_starts_at']);
		$item->setSlotEndsAt($values['slot_ends_at']);
		$item->setDeadline($values['deadline']);
		$item->setInternal($values['internal']);
		return $item;
	}
}
