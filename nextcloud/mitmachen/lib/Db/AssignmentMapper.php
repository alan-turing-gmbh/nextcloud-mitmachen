<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Assignment>
 */
class AssignmentMapper extends QBMapper {
	public const TABLE = 'mitmachen_assign';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Assignment::class);
	}

	/** @throws DoesNotExistException */
	public function find(int $id): Assignment {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * @param list<int> $appointmentIds
	 * @return list<Assignment>
	 */
	public function findForAppointments(array $appointmentIds): array {
		$list = [];
		foreach (array_chunk(array_values(array_unique($appointmentIds)), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from(self::TABLE)
				->where($qb->expr()->in('appointment_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('seat', 'ASC')->addOrderBy('id', 'ASC');
			array_push($list, ...$this->findEntities($qb));
		}
		return $list;
	}

	/** @return list<Assignment> */
	public function findForSlot(int $appointmentId, int $dutyId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('appointment_id', $qb->createNamedParameter($appointmentId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('duty_id', $qb->createNamedParameter($dutyId, IQueryBuilder::PARAM_INT)))
			->orderBy('seat', 'ASC')->addOrderBy('id', 'ASC');
		return $this->findEntities($qb);
	}

	/** @return list<Assignment> */
	public function findForUser(string $userId): array {
		return $this->findWhere('user_id', $userId, IQueryBuilder::PARAM_STR);
	}

	/** @return list<Assignment> */
	public function findForPerson(int $personId): array {
		return $this->findWhere('person_id', $personId, IQueryBuilder::PARAM_INT);
	}

	/** @return list<Assignment> */
	public function findForDuty(int $dutyId): array {
		return $this->findWhere('duty_id', $dutyId, IQueryBuilder::PARAM_INT);
	}

	public function deleteForAppointment(int $appointmentId): void {
		$this->deleteWhere('appointment_id', $appointmentId, IQueryBuilder::PARAM_INT);
	}

	public function deleteForDuty(int $dutyId): void {
		$this->deleteWhere('duty_id', $dutyId, IQueryBuilder::PARAM_INT);
	}

	public function deleteForPerson(int $personId): void {
		$this->deleteWhere('person_id', $personId, IQueryBuilder::PARAM_INT);
	}

	public function deleteForUser(string $userId): void {
		$this->deleteWhere('user_id', $userId, IQueryBuilder::PARAM_STR);
	}

	/** @return list<Assignment> */
	private function findWhere(string $column, int|string $value, int|string $type): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)));
		return $this->findEntities($qb);
	}

	private function deleteWhere(string $column, int|string $value, int|string $type): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->eq($column, $qb->createNamedParameter($value, $type)))
			->executeStatement();
	}
}
