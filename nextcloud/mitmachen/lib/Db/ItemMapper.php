<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Item>
 */
class ItemMapper extends QBMapper {
	public const TABLE = 'mitmachen_items';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Item::class);
	}

	public function findById(int $id): ?Item {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Den Posten lesen und bis zum Ende der Transaktion sperren. So können
	 * gleichzeitige Zusagen die Zielmenge nicht überschreiten.
	 */
	public function lock(int $id): ?Item {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->forUpdate();
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Posten der Veranstaltungen, nach Reihenfolge.
	 *
	 * @param list<int> $eventIds
	 * @return array<int, list<Item>> Veranstaltungs-ID → Posten
	 */
	public function findByEvents(array $eventIds): array {
		$byEvent = array_fill_keys($eventIds, []);
		foreach (array_chunk(array_values(array_unique($eventIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(self::TABLE)
				->where($qb->expr()->in('event_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('position', 'ASC')
				->addOrderBy('id', 'ASC');
			foreach ($this->findEntities($qb) as $item) {
				$byEvent[$item->getEventId()][] = $item;
			}
		}
		return $byEvent;
	}

	/** @return list<Item> */
	public function findByEvent(int $eventId): array {
		return $this->findByEvents([$eventId])[$eventId];
	}

	public function nextPosition(int $eventId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->max('position'))
			->from(self::TABLE)
			->where($qb->expr()->eq('event_id', $qb->createNamedParameter($eventId, IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$max = $result->fetchOne();
		$result->closeCursor();
		return $max === null || $max === false ? 0 : (int)$max + 1;
	}

	public function deleteByEvent(int $eventId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq('event_id', $qb->createNamedParameter($eventId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
