<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Event>
 */
class EventMapper extends QBMapper {
	public const TABLE = 'mitmachen_events';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Event::class);
	}

	public function findById(int $id): ?Event {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @param list<int> $ids
	 * @return list<Event> nach Beginn geordnet
	 */
	public function findByIds(array $ids): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($ids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from(self::TABLE)
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			array_push($found, ...$this->findEntities($qb));
		}
		usort($found, static fn (Event $a, Event $b): int => [$a->getStartsAt(), $a->getId()] <=> [$b->getStartsAt(), $b->getId()]);
		return $found;
	}

	public function findBySlug(string $slug): ?Event {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('slug', $qb->createNamedParameter(strtolower($slug))));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Alle Veranstaltungen, die noch nicht vorbei sind, nach Beginn sortiert.
	 *
	 * @return list<Event>
	 */
	public function findUpcoming(int $now, ?int $limit = null): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->gte('ends_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->orderBy('starts_at', 'ASC')
			->addOrderBy('id', 'ASC');
		if ($limit !== null) {
			$qb->setMaxResults($limit);
		}
		return $this->findEntities($qb);
	}

	/**
	 * Veranstaltungen, die ganz oder teilweise zwischen $from und $to liegen.
	 *
	 * @return list<Event>
	 */
	public function findBetween(int $from, int $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->lt('starts_at', $qb->createNamedParameter($to, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gte('ends_at', $qb->createNamedParameter($from, IQueryBuilder::PARAM_INT)))
			->orderBy('starts_at', 'ASC')
			->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Alle Veranstaltungen, neueste zuerst.
	 *
	 * @return list<Event>
	 */
	public function findAllNewestFirst(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->orderBy('starts_at', 'DESC')->addOrderBy('id', 'DESC');
		return $this->findEntities($qb);
	}

	/**
	 * Veranstaltungen, die vor $cutoff zu Ende gegangen sind.
	 *
	 * @return list<Event>
	 */
	public function findEndedBefore(int $cutoff): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->lt('ends_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** Frühester Beginn und spätestes Ende, oder null ohne Veranstaltungen */
	public function span(): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->min('starts_at'), $qb->func()->max('ends_at'))->from(self::TABLE);
		$result = $qb->executeQuery();
		$row = $result->fetch(\PDO::FETCH_NUM);
		$result->closeCursor();
		if (!is_array($row) || $row[0] === null) {
			return null;
		}
		return [(int)$row[0], (int)$row[1]];
	}

	public function count(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))->from(self::TABLE);
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();
		return $count;
	}

	/** @return list<string> */
	public function allSlugs(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('slug')->from(self::TABLE);
		$result = $qb->executeQuery();
		$slugs = array_map('strval', $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();
		return $slugs;
	}
}
