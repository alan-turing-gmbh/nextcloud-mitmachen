<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Appointment>
 */
class AppointmentMapper extends QBMapper {
	public const TABLE = 'mitmachen_appointments';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Appointment::class);
	}

	/** @throws DoesNotExistException */
	public function find(int $id): Appointment {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Termine in einem Zeitraum, der früheste zuerst. Beide Grenzen gehören
	 * dazu und sind Tage wie „2027-01-10“; null heißt ohne Grenze.
	 *
	 * @return list<Appointment>
	 */
	public function findBetween(?string $from, ?string $to): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE);
		if ($from !== null) {
			$qb->andWhere($qb->expr()->gte('date_key', $qb->createNamedParameter($from)));
		}
		if ($to !== null) {
			$qb->andWhere($qb->expr()->lte('date_key', $qb->createNamedParameter($to)));
		}
		$list = $this->findEntities($qb);
		// In PHP sortiert: Die Datenbanken ordnen fehlende Uhrzeiten verschieden ein.
		usort($list, static fn (Appointment $a, Appointment $b): int
			=> [$a->getDateKey(), $a->getTimeKey() ?? '', $a->getId()] <=> [$b->getDateKey(), $b->getTimeKey() ?? '', $b->getId()]);
		return $list;
	}

	/**
	 * @param list<int> $ids
	 * @return list<Appointment>
	 */
	public function findByIds(array $ids): array {
		$list = [];
		foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from(self::TABLE)
				->where($qb->expr()->in('id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)));
			array_push($list, ...$this->findEntities($qb));
		}
		return $list;
	}

	public function findAt(string $dateKey, ?string $timeKey): ?Appointment {
		foreach ($this->findBetween($dateKey, $dateKey) as $appointment) {
			if ($appointment->getTimeKey() === $timeKey) {
				return $appointment;
			}
		}
		return null;
	}
}
