<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\Db\Duty;
use OCA\Mitmachen\Service\RosterException;
use OCA\Mitmachen\Service\RosterService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroup;

/**
 * Den Dienstplan verwalten: Termine, Einträge für andere, Personen ohne
 * Konto und die Dienste selbst. Nur für Administratoren und die Gruppe, die
 * unter Verwaltung → Mitmachen dafür eingetragen ist.
 */
class ManageController extends RosterController {
	// ------------------------------------------------------------ Termine

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function newAppointment(): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		return $this->page('termin-formular', 'neu', $this->roster->begriffe()->t('new'), [
			'appointment' => null,
			'duties' => $this->roster->allDuties(),
			'cells' => [],
			'colors' => RosterService::COLORS,
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function editAppointment(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$appointment = $this->roster->appointment($id);
		} catch (RosterException $e) {
			return $this->fail($e, 'plan.index');
		}
		$board = $this->roster->board([$appointment], $this->uid());
		return $this->page('termin-formular', 'plan', $this->roster->begriffe()->t('edit'), [
			'appointment' => $appointment,
			'duties' => $board['duties'],
			'cells' => $board['rows'][0]['cells'],
			'colors' => RosterService::COLORS,
		]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function createAppointment(string $date = '', string $time = '', string $title = '', string $notes = '', string $color = '', array $needed = []): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$appointment = $this->roster->saveAppointment(null, $date, $time, $title, $notes, $color, array_map('intval', $needed));
		} catch (RosterException $e) {
			return $this->fail($e, 'manage.newAppointment');
		}
		$this->flash->ok($this->roster->begriffe()->t('added'));
		return $this->to('plan.show', ['id' => $appointment->getId()]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function updateAppointment(int $id, string $date = '', string $time = '', string $title = '', string $notes = '', string $color = '', array $needed = []): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->saveAppointment($id, $date, $time, $title, $notes, $color, array_map('intval', $needed));
		} catch (RosterException $e) {
			return $this->fail($e, 'manage.editAppointment', ['id' => $id]);
		}
		$this->flash->ok($this->l->t('Saved.'));
		return $this->to('plan.show', ['id' => $id]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function deleteAppointment(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->deleteAppointment($id);
		} catch (RosterException $e) {
			return $this->fail($e, 'plan.index');
		}
		$this->flash->ok($this->roster->begriffe()->t('deleted'));
		return $this->to('plan.index');
	}

	// ----------------------------------------------------------------- Einträge

	#[NoAdminRequired]
	#[UseSession]
	public function assign(int $id, int $duty, string $who = '', string $newName = '', string $note = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->assign($id, $duty, $who, $newName, $note);
			$this->flash->ok($this->l->t('Saved.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('plan.show', ['id' => $id], 'dienst-' . $duty);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function unassign(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$appointmentId = $this->roster->unassign($id);
		} catch (RosterException $e) {
			return $this->fail($e, 'plan.index');
		}
		$this->flash->ok($this->l->t('The entry has been removed. The duty is open again.'));
		return $this->to('plan.show', ['id' => $appointmentId]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function needed(int $id, int $duty, int $needed = 1): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->setNeeded($id, $duty, $needed === 1);
			$this->flash->ok($this->l->t('Saved.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('plan.show', ['id' => $id], 'dienst-' . $duty);
	}

	// ------------------------------------------------------ Personen ohne Konto

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function persons(): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$links = [];
		foreach ($this->roster->allPersons() as $person) {
			$links[$person->getId()] = $this->urls->linkToRouteAbsolute('mitmachen.link.show', ['token' => $person->getToken()]);
		}
		$accounts = $this->roster->candidates(new Duty())['users'];
		return $this->page('personen', 'personen', $this->l->t('People without an account'), [
			'persons' => $this->roster->allPersons(),
			'counts' => $this->roster->personCounts(),
			'links' => $links,
			'restricted' => array_values(array_filter($this->roster->allDuties(), static fn (Duty $d): bool => $d->isRestricted())),
			'accounts' => $accounts,
		]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function createPerson(string $name = '', array $allowed = []): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$person = $this->roster->createPerson($name, array_map('intval', $allowed));
			$this->flash->ok($this->l->t('%s is now on the list.', [$person->getName()]));
			return $this->to('manage.persons', [], 'person-' . $person->getId());
		} catch (RosterException $e) {
			return $this->fail($e, 'manage.persons');
		}
	}

	#[NoAdminRequired]
	#[UseSession]
	public function updatePerson(int $id, string $name = '', array $allowed = []): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->updatePerson($id, $name, array_map('intval', $allowed));
			$this->flash->ok($this->l->t('Saved.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.persons', [], 'person-' . $id);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function renewLink(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->renewToken($id);
			$this->flash->ok($this->l->t('New personal link created. The old link no longer works.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.persons', [], 'person-' . $id);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function linkAccount(int $id, string $account = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->linkAccount($id, $account);
			$this->flash->ok($this->l->t('The duties now belong to the account of %s.', [$this->roster->userName($account)]));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.persons');
	}

	#[NoAdminRequired]
	#[UseSession]
	public function deletePerson(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->deletePerson($id);
			$this->flash->ok($this->l->t('Removed from the list. Their duties are open again.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.persons');
	}

	// ------------------------------------------------------------------ Dienste

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function duties(): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$groups = [];
		foreach ($this->groups->search('', 200) as $group) {
			/** @var IGroup $group */
			$groups[$group->getGID()] = $group->getDisplayName();
		}
		asort($groups);
		return $this->page('dienste', 'dienste', $this->l->t('Duties'), [
			'duties' => $this->roster->allDuties(),
			'groups' => $groups,
		]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function createDuty(string $name = '', string $groupId = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->saveDuty(null, $name, 0, $groupId);
			$this->flash->ok($this->l->t('Saved.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.duties');
	}

	#[NoAdminRequired]
	#[UseSession]
	public function updateDuty(int $id, string $name = '', int $sortOrder = 0, string $groupId = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->saveDuty($id, $name, $sortOrder, $groupId);
			$this->flash->ok($this->l->t('Saved.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.duties');
	}

	#[NoAdminRequired]
	#[UseSession]
	public function deleteDuty(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		try {
			$this->roster->deleteDuty($id);
			$this->flash->ok($this->l->t('The duty and all its entries have been deleted.'));
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->to('manage.duties');
	}

	private function allowed(): bool {
		return $this->roster->isPlanner($this->uid());
	}

	private function fail(RosterException $e, string $route, array $args = []): RedirectResponse {
		$this->flash->error($e->getMessage());
		return $this->to($route, $args);
	}
}
