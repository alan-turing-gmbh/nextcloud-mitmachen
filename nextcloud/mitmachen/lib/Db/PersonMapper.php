<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Person>
 */
class PersonMapper extends QBMapper {
	public const TABLE = 'mitmachen_persons';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Person::class);
	}

	/** @throws DoesNotExistException */
	public function find(int $id): Person {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	public function findByToken(string $token): ?Person {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)
			->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));
		try {
			$person = $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
		// Noch einmal ohne Rücksicht auf die Vergleichsregeln der Datenbank
		return hash_equals($person->getToken(), $token) ? $person : null;
	}

	/** @return list<Person> nach Namen geordnet */
	public function findAll(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE);
		$list = $this->findEntities($qb);
		usort($list, static fn (Person $a, Person $b): int
			=> [mb_strtolower($a->getName()), $a->getId()] <=> [mb_strtolower($b->getName()), $b->getId()]);
		return $list;
	}

	public function findByName(string $name): ?Person {
		$wanted = mb_strtolower(trim($name));
		foreach ($this->findAll() as $person) {
			if (mb_strtolower($person->getName()) === $wanted) {
				return $person;
			}
		}
		return null;
	}
}
