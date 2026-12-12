<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Ask>
 */
class AskMapper extends QBMapper {
	public const TABLE = 'mitmachen_asks';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Ask::class);
	}

	public function findById(int $id): ?Ask {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->one($qb);
	}

	public function find(int $eventId, string $uid): ?Ask {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('event_id', $qb->createNamedParameter($eventId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('uid', $qb->createNamedParameter($uid)));
		$ask = $this->one($qb);
		// Kontonamen genau vergleichen, auch wenn die Datenbank Groß- und Kleinschreibung nicht unterscheidet
		return $ask !== null && $ask->getUid() === $uid ? $ask : null;
	}

	/** @return list<Ask> in der Reihenfolge, in der angefragt wurde */
	public function findByEvent(int $eventId): array {
		return $this->findByEvents([$eventId])[$eventId];
	}

	/**
	 * @param list<int> $eventIds
	 * @return array<int, list<Ask>> Veranstaltungs-ID → Anfragen
	 */
	public function findByEvents(array $eventIds): array {
		$byEvent = array_fill_keys($eventIds, []);
		foreach (array_chunk(array_values(array_unique($eventIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from(self::TABLE)
				->where($qb->expr()->in('event_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('id', 'ASC');
			foreach ($this->findEntities($qb) as $ask) {
				$byEvent[$ask->getEventId()][] = $ask;
			}
		}
		return $byEvent;
	}

	/** @return list<Ask> alle Anfragen an ein Konto */
	public function findByUid(string $uid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)));
		return array_values(array_filter($this->findEntities($qb), static fn (Ask $a): bool => $a->getUid() === $uid));
	}

	public function deleteByUid(string $uid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))->executeStatement();
	}

	/** @param list<int> $eventIds */
	public function countByEvents(array $eventIds): int {
		return array_sum(array_map('count', $this->findByEvents($eventIds)));
	}

	/** @param list<int> $eventIds */
	public function deleteByEvents(array $eventIds): int {
		$deleted = 0;
		foreach (array_chunk(array_values(array_unique($eventIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$deleted += $qb->delete(self::TABLE)
				->where($qb->expr()->in('event_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
		}
		return $deleted;
	}

	private function one(IQueryBuilder $qb): ?Ask {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}
}
