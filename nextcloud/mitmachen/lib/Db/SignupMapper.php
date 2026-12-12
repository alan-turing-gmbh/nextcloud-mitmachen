<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Signup>
 */
class SignupMapper extends QBMapper {
	public const TABLE = 'mitmachen_signups';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, self::TABLE, Signup::class);
	}

	public function findById(int $id): ?Signup {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	public function findByToken(string $token): ?Signup {
		if ($token === '') {
			return null;
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from(self::TABLE)->where($qb->expr()->eq('cancel_token', $qb->createNamedParameter($token)));
		try {
			$signup = $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
		// Vergleich ohne Zeitunterschiede, auch wenn die Datenbank Groß- und Kleinschreibung nicht unterscheidet
		return hash_equals((string)$signup->getCancelToken(), $token) ? $signup : null;
	}

	/**
	 * Summe der zugesagten Anzahlen und Zahl der Zusagen je Posten.
	 *
	 * @param list<int> $itemIds
	 * @return array<int, array{0: int, 1: int}> Posten-ID → [Summe, Zusagen]
	 */
	public function sums(array $itemIds): array {
		$sums = [];
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('item_id')
				->selectAlias($qb->func()->sum('count'), 'taken')
				->selectAlias($qb->func()->count('id'), 'n')
				->from(self::TABLE)
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->groupBy('item_id');
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$sums[(int)$row['item_id']] = [(int)$row['taken'], (int)$row['n']];
			}
			$result->closeCursor();
		}
		return $sums;
	}

	/**
	 * Die öffentlich sichtbaren „Was genau?“-Angaben je Posten, in der Reihenfolge der ersten Zusage.
	 *
	 * @param list<int> $itemIds
	 * @return array<int, list<array{what: string, count: int}>>
	 */
	public function whats(array $itemIds): array {
		$whats = [];
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('item_id', 'what')
				->selectAlias($qb->func()->sum('count'), 'n')
				->selectAlias($qb->func()->min('id'), 'first')
				->from(self::TABLE)
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->isNotNull('what'))
				->groupBy('item_id', 'what')
				->orderBy('first', 'ASC');
			$result = $qb->executeQuery();
			while ($row = $result->fetch()) {
				$whats[(int)$row['item_id']][] = ['what' => (string)$row['what'], 'count' => (int)$row['n']];
			}
			$result->closeCursor();
		}
		return $whats;
	}

	/**
	 * Zusagen der Posten, in der Reihenfolge des Eingangs.
	 *
	 * @param list<int> $itemIds
	 * @return array<int, list<Signup>> Posten-ID → Zusagen
	 */
	public function findByItems(array $itemIds): array {
		$byItem = array_fill_keys($itemIds, []);
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(self::TABLE)
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('created_at', 'ASC')
				->addOrderBy('id', 'ASC');
			foreach ($this->findEntities($qb) as $signup) {
				$byItem[$signup->getItemId()][] = $signup;
			}
		}
		return $byItem;
	}

	/**
	 * Zusagen eines Kontos zu diesen Posten.
	 *
	 * @param list<int> $itemIds
	 * @return list<Signup>
	 */
	public function findByUid(string $uid, array $itemIds): array {
		$found = [];
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')
				->from(self::TABLE)
				->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))
				->andWhere($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->orderBy('id', 'ASC');
			foreach ($this->findEntities($qb) as $signup) {
				if ($signup->getUid() === $uid) {
					$found[] = $signup;
				}
			}
		}
		return $found;
	}

	/**
	 * Zusagen mit E-Mail-Adresse und Einwilligung, die noch nicht erinnert
	 * wurden, zu Veranstaltungen, die bis $until beginnen und noch nicht vorbei sind.
	 * Ob der Posten selbst in dieses Fenster fällt, prüft der Aufrufer.
	 *
	 * @return list<Signup>
	 */
	public function findUnreminded(int $now, int $until): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('s.*')
			->from(self::TABLE, 's')
			->innerJoin('s', ItemMapper::TABLE, 'i', $qb->expr()->eq('i.id', 's.item_id'))
			->innerJoin('i', EventMapper::TABLE, 'e', $qb->expr()->eq('e.id', 'i.event_id'))
			->where($qb->expr()->isNull('s.reminded_at'))
			->andWhere($qb->expr()->isNotNull('s.consent_at'))
			->andWhere($qb->expr()->isNotNull('s.contact'))
			->andWhere($qb->expr()->isNull('e.external_url'))
			->andWhere($qb->expr()->neq('i.kind', $qb->createNamedParameter('team')))
			->andWhere($qb->expr()->lte('e.starts_at', $qb->createNamedParameter($until, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gte('e.ends_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->orderBy('s.id', 'ASC');
		return $this->findEntities($qb);
	}

	/**
	 * Löscht Name, Kontakt, Nachricht, Konto und den Schlüssel für „Meine Zusage“.
	 * Anzahl und „Was genau?“ bleiben für die Planung.
	 *
	 * @param list<int> $itemIds
	 * @return int Zahl der geänderten Zusagen
	 */
	public function anonymizeByItems(array $itemIds, int $now): int {
		$changed = 0;
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->update(self::TABLE)
				->set('name', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('contact', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('consent_at', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('message', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('cancel_token', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('uid', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
				->set('anonymized_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT))
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->isNull('anonymized_at'));
			$changed += $qb->executeStatement();
		}
		return $changed;
	}

	/** @param list<int> $itemIds */
	public function countNamed(array $itemIds): int {
		$count = 0;
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->func()->count('*'))->from(self::TABLE)
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->isNull('anonymized_at'));
			$result = $qb->executeQuery();
			$count += (int)$result->fetchOne();
			$result->closeCursor();
		}
		return $count;
	}

	public function deleteByUid(string $uid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)))->executeStatement();
	}

	/** @param list<int> $itemIds */
	public function deleteByItems(array $itemIds): void {
		foreach (array_chunk(array_values(array_unique($itemIds)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->in('item_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
		}
	}
}
