<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\Signup;

/**
 * Öffentliche Darstellung von Veranstaltungen für die Oberfläche. Enthält nur
 * Mengen und bei Mitbringen das „Was genau?“ – nie Namen, Kontakte oder Nachrichten.
 * Posten „nur für Angefragte“ fehlen hier.
 * Aufbau wie bisher in der Elixir-App (frontend/src/types.ts).
 *
 * @psalm-import-type ItemStatus from Status
 */
class PublicJson {
	public function __construct(
		private EventService $events,
	) {
	}

	public function event(Event $event, int $now): array {
		return $this->events([$event], $now)[0];
	}

	/**
	 * Viele Veranstaltungen mit wenigen Abfragen (Startseite).
	 *
	 * @param list<Event> $events
	 * @return list<array<string, mixed>>
	 */
	public function events(array $events, int $now): array {
		$statuses = $this->events->withStatusMany($events, $now, true);
		$bringIds = [];
		foreach ($events as $event) {
			if ($event->getExternalUrl() !== null) {
				continue;
			}
			foreach ($statuses[$event->getId()] as [$item]) {
				if ($item->getKind() === 'bring') {
					$bringIds[] = $item->getId();
				}
			}
		}
		$whats = $bringIds === [] ? [] : $this->events->whats($bringIds);

		return array_map(static function (Event $event) use ($statuses, $whats): array {
			$base = [
				'slug' => $event->getSlug(),
				'title' => $event->getTitle(),
				'starts_at' => Zeit::iso($event->getStartsAt()),
				'ends_at' => Zeit::iso($event->getEndsAt()),
				'location' => $event->getLocation(),
				'description' => $event->getDescription(),
				'phone' => $event->getPhone(),
				'external_url' => $event->getExternalUrl(),
			];
			if ($event->getExternalUrl() !== null) {
				return $base + ['items' => [], 'missing' => []];
			}
			$withStatus = $statuses[$event->getId()];
			return $base + [
				'items' => array_map(static fn (array $pair): array => self::item($pair[0], $pair[1], $whats), $withStatus),
				'missing' => array_map(
					static fn (array $pair): array => ['item_id' => $pair[0]->getId(), 'text' => $pair[1]],
					Status::missing($withStatus),
				),
			];
		}, $events);
	}

	/**
	 * Kurzfassung für den Kalender: Zeit, Ort, Beschreibung und was noch fehlt.
	 * „items“ ist die Zahl der Posten, „open“ die Zahl der noch offenen.
	 *
	 * @param list<array{0: Item, 1: ItemStatus}> $withStatus
	 */
	public static function calendarEvent(Event $event, array $withStatus, int $now): array {
		if ($event->getExternalUrl() !== null) {
			$withStatus = [];
		}
		return [
			'slug' => $event->getSlug(),
			'title' => $event->getTitle(),
			'starts_at' => Zeit::iso($event->getStartsAt()),
			'ends_at' => Zeit::iso($event->getEndsAt()),
			'location' => $event->getLocation(),
			'description' => $event->getDescription(),
			'external_url' => $event->getExternalUrl(),
			'past' => $event->isPast($now),
			'items' => count($withStatus),
			'open' => count(array_filter($withStatus, static fn (array $pair): bool => $pair[1]['open'])),
			'missing' => array_map(static fn (array $pair): string => $pair[1], Status::missing($withStatus)),
		];
	}

	/**
	 * @param ItemStatus $status
	 * @param array<int, list<array{what: string, count: int}>> $whats
	 */
	public static function item(Item $item, array $status, array $whats = []): array {
		return [
			'id' => $item->getId(),
			'kind' => $item->getKind(),
			'title' => $item->getTitle(),
			'hint' => $item->getHint(),
			'target' => $item->getTarget(),
			'unit' => $item->getUnit(),
			'slot_starts_at' => Zeit::iso($item->getSlotStartsAt()),
			'slot_ends_at' => Zeit::iso($item->getSlotEndsAt()),
			'deadline' => Zeit::iso($item->getDeadline()),
			'taken' => $status['taken'],
			'signups' => $status['signups'],
			'remaining' => $status['remaining'],
			'open' => $status['open'],
			'closed_reason' => $status['closed_reason'],
			'whats' => $whats[$item->getId()] ?? [],
		];
	}

	/** Nur für die Person mit dem Link „Meine Zusage“: ihre eigenen Angaben */
	public static function ownSignup(Signup $signup, Item $item, Event $event, bool $cancellable): array {
		return [
			'name' => $signup->getName(),
			'count' => $signup->getCount(),
			'what' => $signup->getWhat(),
			'message' => $signup->getMessage(),
			'contact' => $signup->getContact(),
			'cancellable' => $cancellable,
			'item' => [
				'id' => $item->getId(),
				'kind' => $item->getKind(),
				'title' => $item->getTitle(),
				'unit' => $item->getUnit(),
				'slot_starts_at' => Zeit::iso($item->getSlotStartsAt()),
				'slot_ends_at' => Zeit::iso($item->getSlotEndsAt()),
			],
			'event' => [
				'slug' => $event->getSlug(),
				'title' => $event->getTitle(),
				'starts_at' => Zeit::iso($event->getStartsAt()),
				'ends_at' => Zeit::iso($event->getEndsAt()),
				'location' => $event->getLocation(),
				'phone' => $event->getPhone(),
			],
		];
	}
}
