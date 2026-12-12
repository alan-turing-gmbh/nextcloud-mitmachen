<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Assignment;
use OCA\Mitmachen\Db\AssignmentMapper;
use OCA\Mitmachen\Db\Duty;
use OCA\Mitmachen\Db\DutyMapper;
use OCA\Mitmachen\Db\Person;
use OCA\Mitmachen\Db\PersonMapper;
use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Db\AppointmentMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;

/**
 * Der Dienstplan der Termine: wer welchen Dienst übernimmt.
 *
 * Ein Dienst in einem Termin ist offen, solange niemand eingetragen ist.
 * Eintragen kann sich, wer ein Nextcloud-Konto hat, und wer ohne Konto über
 * einen persönlichen Link kommt. Manche Dienste darf nur ein bestimmter Kreis
 * übernehmen. Wer den Plan verwaltet, darf alles ändern.
 */
class RosterService {
	use TTransactional;

	/** Gruppe, die den Dienstplan verwalten darf (Administratoren dürfen es immer) */
	public const KEY_PLANNER_GROUP = 'planner_group';

	/** Farben der Markierung, wie sie in der Spalte „Farbe“ einer Tabelle stehen (auch die liturgischen Farben) */
	public const COLORS = ['grün', 'weiß', 'lila', 'rot', 'schwarz'];

	private const MAX_ACCOUNTS = 500;

	public function __construct(
		private AppointmentMapper $appointments,
		private DutyMapper $duties,
		private PersonMapper $persons,
		private AssignmentMapper $assignments,
		private IGroupManager $groups,
		private IUserManager $users,
		private IAppConfig $config,
		private ITimeFactory $time,
		private ISecureRandom $random,
		private IDBConnection $db,
		private IL10N $l,
		private Begriffe $begriffe,
	) {
	}

	/** Die Wörter des Dienstplans: wie die Termine heißen */
	public function begriffe(): Begriffe {
		return $this->begriffe;
	}

	/** Heute in Berlin, zum Beispiel „2027-01-10“ */
	public function today(): string {
		return Formatter::dateKey($this->time->getTime());
	}

	public function plannerGroup(): string {
		return $this->config->getValueString(Application::APP_ID, self::KEY_PLANNER_GROUP);
	}

	public function isPlanner(string $uid): bool {
		$group = $this->plannerGroup();
		return $this->groups->isAdmin($uid) || ($group !== '' && $this->groups->isInGroup($uid, $group));
	}

	public function userMayTake(string $uid, Duty $duty): bool {
		return !$duty->isRestricted() || $this->groups->isInGroup($uid, (string)$duty->getGroupId());
	}

	public function personMayTake(Person $person, Duty $duty): bool {
		return !$duty->isRestricted() || in_array($duty->getId(), $person->getAllowedIds(), true);
	}

	public function userName(string $uid): string {
		return $this->users->getDisplayName($uid) ?? $uid;
	}

	// ---------------------------------------------------------------- Ansicht

	/**
	 * Der Plan als Zeilen (Termine) und Zellen (Dienste), aus Sicht von
	 * jemandem mit Konto ($uid) oder ohne Konto ($person).
	 *
	 * Über den persönlichen Link stehen keine Namen anderer im Ergebnis.
	 *
	 * @param list<Appointment> $appointments
	 * @return array{duties: list<Duty>, rows: list<array>}
	 */
	public function board(array $appointments, ?string $uid = null, ?Person $person = null): array {
		$duties = $this->duties->findAll();
		$bySlot = [];
		$needPersons = false;
		foreach ($this->assignments->findForAppointments(array_map(static fn (Appointment $w): int => $w->getId(), $appointments)) as $a) {
			$bySlot[$a->getAppointmentId()][$a->getDutyId()][] = $a;
			$needPersons = $needPersons || $a->getKind() === Assignment::KIND_PERSON;
		}
		$personNames = [];
		if ($needPersons && $uid !== null) {
			foreach ($this->persons->findAll() as $p) {
				$personNames[$p->getId()] = $p->getName();
			}
		}
		$may = [];
		foreach ($duties as $duty) {
			$may[$duty->getId()] = $uid !== null
				? $this->userMayTake($uid, $duty)
				: ($person !== null && $this->personMayTake($person, $duty));
		}

		$today = $this->today();
		$rows = [];
		foreach ($appointments as $appointment) {
			$upcoming = $appointment->getDateKey() >= $today;
			$row = ['appointment' => $appointment, 'upcoming' => $upcoming, 'cells' => [], 'open' => [], 'openForMe' => [], 'mine' => []];
			foreach ($duties as $duty) {
				$cell = ['state' => 'open', 'people' => [], 'mine' => false, 'canTake' => false, 'canRelease' => false];
				foreach ($bySlot[$appointment->getId()][$duty->getId()] ?? [] as $a) {
					if ($a->getKind() === Assignment::KIND_NONE) {
						$cell['state'] = 'none';
						continue;
					}
					$me = $a->getKind() === Assignment::KIND_USER
						? ($uid !== null && $a->getUserId() === $uid)
						: ($person !== null && $a->getPersonId() === $person->getId());
					$cell['mine'] = $cell['mine'] || $me;
					if ($uid === null && !$me) {
						// Ohne Konto: Es reicht zu wissen, dass der Dienst vergeben ist.
						$cell['people'][] = ['id' => 0, 'name' => '', 'note' => null, 'me' => false, 'kind' => ''];
						continue;
					}
					$cell['people'][] = [
						'id' => $a->getId(),
						'name' => $a->getKind() === Assignment::KIND_USER
							? $this->userName((string)$a->getUserId())
							: ($personNames[$a->getPersonId()] ?? ($person?->getName() ?? '?')),
						'note' => $a->getNote(),
						'me' => $me,
						'kind' => $a->getKind(),
					];
				}
				if ($cell['people'] !== []) {
					$cell['state'] = 'filled';
				}
				$cell['canTake'] = $cell['state'] === 'open' && $upcoming && $may[$duty->getId()];
				$cell['canRelease'] = $cell['mine'] && $upcoming;
				$row['cells'][$duty->getId()] = $cell;
				if ($cell['state'] === 'open') {
					$row['open'][] = $duty;
				}
				if ($cell['canTake']) {
					$row['openForMe'][] = $duty;
				}
				if ($cell['mine']) {
					$row['mine'][] = $duty;
				}
			}
			$rows[] = $row;
		}
		return ['duties' => $duties, 'rows' => $rows];
	}

	/** @return list<Appointment> ab heute */
	public function upcoming(): array {
		return $this->appointments->findBetween($this->today(), null);
	}

	/** @return list<Appointment> auch die vergangenen */
	public function all(): array {
		return $this->appointments->findBetween(null, null);
	}

	/**
	 * Kommende Termine mit offenen Diensten, die diese Person übernehmen
	 * kann. Wer den Plan verwaltet, sieht alle offenen Dienste.
	 *
	 * @return list<array{appointment: Appointment, duties: list<Duty>}>
	 */
	public function openFor(string $uid, int $limit): array {
		$key = $this->isPlanner($uid) ? 'open' : 'openForMe';
		$list = [];
		foreach ($this->board($this->upcoming(), $uid)['rows'] as $row) {
			if ($row[$key] !== []) {
				$list[] = ['appointment' => $row['appointment'], 'duties' => $row[$key]];
				if (count($list) >= $limit) {
					break;
				}
			}
		}
		return $list;
	}

	/**
	 * Kommende Termine, in denen diese Person einen Dienst hat.
	 *
	 * @return list<array{appointment: Appointment, duties: list<Duty>}>
	 */
	public function mineFor(string $uid, int $limit): array {
		$dutyIds = [];
		foreach ($this->assignments->findForUser($uid) as $a) {
			$dutyIds[$a->getAppointmentId()][] = $a->getDutyId();
		}
		$duties = [];
		foreach ($this->duties->findAll() as $duty) {
			$duties[$duty->getId()] = $duty;
		}
		$today = $this->today();
		$appointments = array_filter(
			$this->appointments->findByIds(array_keys($dutyIds)),
			static fn (Appointment $w): bool => $w->getDateKey() >= $today,
		);
		usort($appointments, static fn (Appointment $a, Appointment $b): int
			=> [$a->getDateKey(), $a->getTimeKey() ?? '', $a->getId()] <=> [$b->getDateKey(), $b->getTimeKey() ?? '', $b->getId()]);
		$list = [];
		foreach (array_slice($appointments, 0, $limit) as $appointment) {
			$mine = array_values(array_filter($duties, static fn (Duty $d): bool => in_array($d->getId(), $dutyIds[$appointment->getId()], true)));
			$list[] = ['appointment' => $appointment, 'duties' => $mine];
		}
		return $list;
	}

	/** @throws RosterException */
	public function appointment(int $id): Appointment {
		try {
			return $this->appointments->find($id);
		} catch (DoesNotExistException) {
			throw new RosterException($this->begriffe->t('gone'));
		}
	}

	/** @return list<Duty> */
	public function allDuties(): array {
		return $this->duties->findAll();
	}

	/** @return list<Person> */
	public function allPersons(): array {
		return $this->persons->findAll();
	}

	public function personByToken(string $token): ?Person {
		return $this->persons->findByToken($token);
	}

	/**
	 * Wen die Verwaltung für diesen Dienst eintragen kann.
	 *
	 * @return array{users: array<string, string>, persons: list<Person>}
	 */
	public function candidates(Duty $duty): array {
		if ($duty->isRestricted()) {
			$users = $this->groups->displayNamesInGroup((string)$duty->getGroupId(), '', self::MAX_ACCOUNTS);
		} else {
			$users = [];
			foreach ($this->users->searchDisplayName('', self::MAX_ACCOUNTS) as $user) {
				/** @var IUser $user */
				$users[$user->getUID()] = $user->getDisplayName();
			}
		}
		$users = array_map('strval', $users);
		uasort($users, static fn (string $a, string $b): int => mb_strtolower($a) <=> mb_strtolower($b));
		$persons = array_values(array_filter($this->persons->findAll(), fn (Person $p): bool => $this->personMayTake($p, $duty)));
		return ['users' => $users, 'persons' => $persons];
	}

	// ------------------------------------------------- Selbst ein- und austragen

	/**
	 * @return array{0: Appointment, 1: Duty}
	 * @throws RosterException
	 */
	public function takeAsUser(int $appointmentId, int $dutyId, string $uid): array {
		[$appointment, $duty] = $this->slot($appointmentId, $dutyId);
		if (!$this->userMayTake($uid, $duty)) {
			throw new RosterException($this->l->t('This duty is reserved for certain people.'));
		}
		$this->claim($appointment, $duty, Assignment::KIND_USER, $uid, null);
		return [$appointment, $duty];
	}

	/**
	 * @return array{0: Appointment, 1: Duty}
	 * @throws RosterException
	 */
	public function takeAsPerson(int $appointmentId, int $dutyId, Person $person): array {
		[$appointment, $duty] = $this->slot($appointmentId, $dutyId);
		if (!$this->personMayTake($person, $duty)) {
			throw new RosterException($this->l->t('This duty is reserved for certain people.'));
		}
		$this->claim($appointment, $duty, Assignment::KIND_PERSON, null, $person->getId());
		return [$appointment, $duty];
	}

	/**
	 * @return array{0: Appointment, 1: Duty}
	 * @throws RosterException
	 */
	public function releaseAsUser(int $appointmentId, int $dutyId, string $uid): array {
		return $this->release($appointmentId, $dutyId, static fn (Assignment $a): bool
			=> $a->getKind() === Assignment::KIND_USER && $a->getUserId() === $uid);
	}

	/**
	 * @return array{0: Appointment, 1: Duty}
	 * @throws RosterException
	 */
	public function releaseAsPerson(int $appointmentId, int $dutyId, Person $person): array {
		return $this->release($appointmentId, $dutyId, static fn (Assignment $a): bool
			=> $a->getKind() === Assignment::KIND_PERSON && $a->getPersonId() === $person->getId());
	}

	/** @return array{0: Appointment, 1: Duty} */
	private function slot(int $appointmentId, int $dutyId): array {
		try {
			return [$this->appointments->find($appointmentId), $this->duties->find($dutyId)];
		} catch (DoesNotExistException) {
			throw new RosterException($this->l->t('This entry no longer exists.'));
		}
	}

	private function claim(Appointment $appointment, Duty $duty, string $kind, ?string $uid, ?int $personId): void {
		if ($appointment->getDateKey() < $this->today()) {
			throw new RosterException($this->l->t('This is already over.'));
		}
		$existing = $this->assignments->findForSlot($appointment->getId(), $duty->getId());
		foreach ($existing as $a) {
			if ($a->getKind() === Assignment::KIND_NONE) {
				throw new RosterException($this->l->t('This duty is not needed here.'));
			}
			if ($a->getKind() === $kind && $a->getUserId() === $uid && $a->getPersonId() === $personId) {
				// Schon eingetragen, zum Beispiel nach einem doppelten Klick
				return;
			}
		}
		$taken = new RosterException($this->l->t('Someone else has taken this duty in the meantime.'));
		if ($existing !== []) {
			throw $taken;
		}
		try {
			// Platz 0 gibt es je Termin und Dienst nur einmal: Die Datenbank
			// lässt von zwei gleichzeitigen Klicks nur einen durch.
			$this->insert($appointment->getId(), $duty->getId(), 0, $kind, $uid, $personId, null);
		} catch (DbException $e) {
			if ($e->getReason() === DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $taken;
			}
			throw $e;
		}
	}

	/** @return array{0: Appointment, 1: Duty} */
	private function release(int $appointmentId, int $dutyId, \Closure $isMine): array {
		[$appointment, $duty] = $this->slot($appointmentId, $dutyId);
		if ($appointment->getDateKey() < $this->today()) {
			throw new RosterException($this->l->t('This is already over.'));
		}
		foreach ($this->assignments->findForSlot($appointmentId, $dutyId) as $a) {
			if ($isMine($a)) {
				$this->assignments->delete($a);
			}
		}
		return [$appointment, $duty];
	}

	private function insert(int $appointmentId, int $dutyId, int $seat, string $kind, ?string $uid, ?int $personId, ?string $note): void {
		$a = new Assignment();
		$a->setAppointmentId($appointmentId);
		$a->setDutyId($dutyId);
		$a->setSeat($seat);
		$a->setKind($kind);
		$a->setUserId($uid);
		$a->setPersonId($personId);
		$a->setNote($note);
		$a->setCreatedAt($this->time->getTime());
		$this->assignments->insert($a);
	}

	// ------------------------------------------------------------- Verwaltung

	/**
	 * Jemanden eintragen: ein Konto („u:anna“), jemanden von der Liste ohne
	 * Konto („p:12“) oder einen neuen Namen, der auf diese Liste kommt.
	 *
	 * @throws RosterException
	 */
	public function assign(int $appointmentId, int $dutyId, string $who, string $newName, string $note): void {
		[$appointment, $duty] = $this->slot($appointmentId, $dutyId);
		$newName = self::clean($newName, 200);
		$uid = null;
		$person = null;
		if ($newName !== '') {
			$person = $this->persons->findByName($newName) ?? $this->createPerson($newName);
		} elseif (str_starts_with($who, 'u:') && $this->users->userExists(substr($who, 2))) {
			$uid = substr($who, 2);
		} elseif (str_starts_with($who, 'p:')) {
			try {
				$person = $this->persons->find((int)substr($who, 2));
			} catch (DoesNotExistException) {
				throw new RosterException($this->l->t('This entry no longer exists.'));
			}
		} else {
			throw new RosterException($this->l->t('Please choose a person or enter a name.'));
		}
		$this->put($appointment, $duty, $uid, $person, self::clean($note, 200));
	}

	/**
	 * Eintragen ohne Prüfung, ob der Termin schon vorbei ist. Auch für das Einlesen der Tabelle.
	 *
	 * @throws RosterException
	 */
	public function put(Appointment $appointment, Duty $duty, ?string $uid, ?Person $person, string $note = ''): void {
		$kind = $person !== null ? Assignment::KIND_PERSON : Assignment::KIND_USER;
		$personId = $person?->getId();
		$seat = 0;
		foreach ($this->assignments->findForSlot($appointment->getId(), $duty->getId()) as $a) {
			if ($a->getKind() === Assignment::KIND_NONE) {
				// Wer jemanden einträgt, braucht den Dienst offenbar doch.
				$this->assignments->delete($a);
				continue;
			}
			if ($a->getKind() === $kind && $a->getUserId() === $uid && $a->getPersonId() === $personId) {
				throw new RosterException($this->l->t('%s is already entered for this duty.', [$person?->getName() ?? $this->userName((string)$uid)]));
			}
			$seat = max($seat, $a->getSeat() + 1);
		}
		if ($person !== null && $duty->isRestricted() && !$this->personMayTake($person, $duty)) {
			$person->setAllowedIds([...$person->getAllowedIds(), $duty->getId()]);
			$this->persons->update($person);
		}
		for ($try = 0; ; $try++) {
			try {
				$this->insert($appointment->getId(), $duty->getId(), $seat + $try, $kind, $uid, $personId, $note === '' ? null : $note);
				return;
			} catch (DbException $e) {
				if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION || $try >= 3) {
					throw $e;
				}
			}
		}
	}

	/**
	 * @return int Nummer des Termins
	 * @throws RosterException
	 */
	public function unassign(int $assignmentId): int {
		try {
			$a = $this->assignments->find($assignmentId);
		} catch (DoesNotExistException) {
			throw new RosterException($this->l->t('This entry no longer exists.'));
		}
		$this->assignments->delete($a);
		return $a->getAppointmentId();
	}

	/**
	 * Festlegen, ob ein Dienst in diesem Termin gebraucht wird.
	 *
	 * @throws RosterException
	 */
	public function setNeeded(int $appointmentId, int $dutyId, bool $needed): void {
		[$appointment, $duty] = $this->slot($appointmentId, $dutyId);
		$existing = $this->assignments->findForSlot($appointment->getId(), $duty->getId());
		if ($needed) {
			foreach ($existing as $a) {
				if ($a->getKind() === Assignment::KIND_NONE) {
					$this->assignments->delete($a);
				}
			}
			return;
		}
		if ($existing === []) {
			try {
				$this->insert($appointment->getId(), $duty->getId(), 0, Assignment::KIND_NONE, null, null, null);
			} catch (DbException $e) {
				if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw $e;
				}
				throw new RosterException($this->l->t('Someone else has taken this duty in the meantime.'));
			}
			return;
		}
		foreach ($existing as $a) {
			if ($a->getKind() !== Assignment::KIND_NONE) {
				throw new RosterException($this->l->t('%s: Someone is entered here. Please remove the entry first.', [$duty->getName()]));
			}
		}
	}

	/**
	 * Termin anlegen ($id null) oder ändern.
	 *
	 * @param list<int>|null $neededDutyIds Dienste, die gebraucht werden; null lässt das unverändert
	 * @throws RosterException
	 */
	public function saveAppointment(?int $id, string $date, string $time, string $title, string $notes, string $color, ?array $neededDutyIds = null): Appointment {
		$date = trim($date);
		$day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($day === false || $day->format('Y-m-d') !== $date) {
			throw new RosterException($this->l->t('Please enter a valid date.'));
		}
		$time = trim($time);
		if ($time !== '' && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time) !== 1) {
			throw new RosterException($this->l->t('Please enter the time as hours and minutes, for example 10:00.'));
		}
		$appointment = $id === null ? new Appointment() : $this->appointment($id);
		$appointment->setDateKey($date);
		$appointment->setTimeKey($time === '' ? null : substr($time, 0, 5));
		$appointment->setTitle(self::clean($title, 300) ?: null);
		$appointment->setNotes(self::clean($notes, 500) ?: null);
		$appointment->setColor(self::clean($color, 20) ?: null);
		$appointment = $id === null ? $this->appointments->insert($appointment) : $this->appointments->update($appointment);

		if ($neededDutyIds !== null) {
			$needed = array_map('intval', $neededDutyIds);
			foreach ($this->duties->findAll() as $duty) {
				try {
					$this->setNeeded($appointment->getId(), $duty->getId(), in_array($duty->getId(), $needed, true));
				} catch (RosterException) {
					// Dort ist schon jemand eingetragen: Der Dienst bleibt.
				}
			}
		}
		return $appointment;
	}

	/** @throws RosterException */
	public function deleteAppointment(int $id): void {
		$appointment = $this->appointment($id);
		$this->atomic(function () use ($appointment): void {
			$this->assignments->deleteForAppointment($appointment->getId());
			$this->appointments->delete($appointment);
		}, $this->db);
	}

	/** @throws RosterException */
	public function saveDuty(?int $id, string $name, int $sortOrder, string $groupId): Duty {
		$name = self::clean($name, 100);
		if ($name === '') {
			throw new RosterException($this->l->t('Please enter a name.'));
		}
		$groupId = trim($groupId);
		if ($groupId !== '' && !$this->groups->groupExists($groupId)) {
			throw new RosterException($this->l->t('This group does not exist.'));
		}
		$all = $this->duties->findAll();
		foreach ($all as $other) {
			if ($other->getId() !== $id && mb_strtolower($other->getName()) === mb_strtolower($name)) {
				throw new RosterException($this->l->t('%s is already on the list.', [$name]));
			}
		}
		try {
			$duty = $id === null ? new Duty() : $this->duties->find($id);
		} catch (DoesNotExistException) {
			throw new RosterException($this->l->t('This entry no longer exists.'));
		}
		$restrictedBefore = $duty->isRestricted();
		$duty->setName($name);
		$duty->setGroupId($groupId === '' ? null : $groupId);
		if ($id === null) {
			$duty->setSortOrder($all === [] ? 1 : max(array_map(static fn (Duty $d): int => $d->getSortOrder(), $all)) + 1);
			return $this->duties->insert($duty);
		}
		$duty->setSortOrder($sortOrder);
		$duty = $this->duties->update($duty);
		if (!$restrictedBefore && $duty->isRestricted()) {
			// Wer ohne Konto den Dienst schon hat, bleibt dafür vorgesehen.
			$byId = [];
			foreach ($this->persons->findAll() as $person) {
				$byId[$person->getId()] = $person;
			}
			foreach ($this->assignments->findForDuty($duty->getId()) as $a) {
				$person = $byId[$a->getPersonId()] ?? null;
				if ($person !== null && !$this->personMayTake($person, $duty)) {
					$person->setAllowedIds([...$person->getAllowedIds(), $duty->getId()]);
					$this->persons->update($person);
				}
			}
		}
		return $duty;
	}

	/** @throws RosterException */
	public function deleteDuty(int $id): void {
		try {
			$duty = $this->duties->find($id);
		} catch (DoesNotExistException) {
			throw new RosterException($this->l->t('This entry no longer exists.'));
		}
		$this->atomic(function () use ($duty): void {
			$this->assignments->deleteForDuty($duty->getId());
			$this->duties->delete($duty);
		}, $this->db);
	}

	/**
	 * @param list<int> $allowedIds
	 * @throws RosterException
	 */
	public function createPerson(string $name, array $allowedIds = []): Person {
		$name = self::clean($name, 200);
		if ($name === '') {
			throw new RosterException($this->l->t('Please enter a name.'));
		}
		if ($this->persons->findByName($name) !== null) {
			throw new RosterException($this->l->t('%s is already on the list.', [$name]));
		}
		$person = new Person();
		$person->setName($name);
		$person->setToken($this->newToken());
		$person->setAllowedIds($allowedIds);
		$person->setCreatedAt($this->time->getTime());
		return $this->persons->insert($person);
	}

	/**
	 * @param list<int> $allowedIds
	 * @throws RosterException
	 */
	public function updatePerson(int $id, string $name, array $allowedIds): Person {
		$person = $this->person($id);
		$name = self::clean($name, 200);
		if ($name === '') {
			throw new RosterException($this->l->t('Please enter a name.'));
		}
		$other = $this->persons->findByName($name);
		if ($other !== null && $other->getId() !== $person->getId()) {
			throw new RosterException($this->l->t('%s is already on the list.', [$name]));
		}
		$person->setName($name);
		$person->setAllowedIds($allowedIds);
		return $this->persons->update($person);
	}

	/** Neuer persönlicher Link, der alte gilt nicht mehr. */
	public function renewToken(int $id): Person {
		$person = $this->person($id);
		$person->setToken($this->newToken());
		return $this->persons->update($person);
	}

	/** @throws RosterException */
	public function deletePerson(int $id): void {
		$person = $this->person($id);
		$this->atomic(function () use ($person): void {
			$this->assignments->deleteForPerson($person->getId());
			$this->persons->delete($person);
		}, $this->db);
	}

	/**
	 * Die Person hat jetzt ein Nextcloud-Konto: Ihre Dienste gehen auf das Konto
	 * über, der Eintrag in der Liste ohne Konto entfällt.
	 *
	 * @throws RosterException
	 */
	public function linkAccount(int $id, string $uid): void {
		$person = $this->person($id);
		if ($uid === '' || !$this->users->userExists($uid)) {
			throw new RosterException($this->l->t('Please choose an account.'));
		}
		$this->atomic(function () use ($person, $uid): void {
			foreach ($this->assignments->findForPerson($person->getId()) as $a) {
				$double = false;
				foreach ($this->assignments->findForSlot($a->getAppointmentId(), $a->getDutyId()) as $other) {
					$double = $double || ($other->getKind() === Assignment::KIND_USER && $other->getUserId() === $uid);
				}
				if ($double) {
					$this->assignments->delete($a);
					continue;
				}
				$a->setKind(Assignment::KIND_USER);
				$a->setUserId($uid);
				$a->setPersonId(null);
				$this->assignments->update($a);
			}
			$this->persons->delete($person);
		}, $this->db);
	}

	/** @return array<int, int> Zahl der Einträge je Person ohne Konto */
	public function personCounts(): array {
		$counts = [];
		foreach ($this->persons->findAll() as $person) {
			$counts[$person->getId()] = count($this->assignments->findForPerson($person->getId()));
		}
		return $counts;
	}

	/** Ein Konto wurde gelöscht: Seine Dienste sind wieder offen. */
	public function forgetUser(string $uid): void {
		$this->assignments->deleteForUser($uid);
	}

	/** @throws RosterException */
	private function person(int $id): Person {
		try {
			return $this->persons->find($id);
		} catch (DoesNotExistException) {
			throw new RosterException($this->l->t('This entry no longer exists.'));
		}
	}

	private function newToken(): string {
		return $this->random->generate(40, ISecureRandom::CHAR_ALPHANUMERIC);
	}

	private static function clean(string $text, int $max): string {
		$text = trim((string)preg_replace('/\s+/u', ' ', $text));
		return mb_substr($text, 0, $max);
	}
}
