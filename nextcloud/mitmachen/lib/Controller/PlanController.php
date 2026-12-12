<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\Service\RosterException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;

/** Der Dienstplan: ansehen, einen Dienst übernehmen, einen Dienst abgeben */
class PlanController extends RosterController {
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function index(string $zeige = '', string $frueher = ''): TemplateResponse {
		$view = in_array($zeige, self::VIEWS, true) ? $zeige : '';
		$past = $frueher === '1';
		$board = $this->roster->board($past ? $this->roster->all() : $this->roster->upcoming(), $this->uid());

		$open = 0;
		$mine = 0;
		$months = [];
		$formatter = $this->formatter();
		foreach ($board['rows'] as $row) {
			if ($row['upcoming']) {
				$open += count($row['open']);
				$mine += count($row['mine']);
			}
			if (($view === 'offen' && ($row['open'] === [] || !$row['upcoming'])) || ($view === 'meine' && $row['mine'] === [])) {
				continue;
			}
			$months[substr($row['appointment']->getDateKey(), 0, 7)][] = $row;
		}

		return $this->page('plan', 'plan', $this->l->t('Duty roster'), [
			'duties' => $board['duties'],
			'months' => $months,
			'total' => count($board['rows']),
			'open' => $open,
			'mine' => $mine,
			'view' => $view,
			'past' => $past,
			'f' => $formatter,
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function show(int $id): TemplateResponse|RedirectResponse {
		try {
			$appointment = $this->roster->appointment($id);
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
			return $this->to('plan.index');
		}
		$board = $this->roster->board([$appointment], $this->uid());
		$planner = $this->roster->isPlanner($this->uid());
		$candidates = [];
		$groupNames = [];
		foreach ($board['duties'] as $duty) {
			if ($planner) {
				$candidates[$duty->getId()] = $this->roster->candidates($duty);
			}
			if ($duty->isRestricted()) {
				$groupNames[$duty->getId()] = $this->groups->getDisplayName((string)$duty->getGroupId()) ?? (string)$duty->getGroupId();
			}
		}
		return $this->page('termin', 'plan', $appointment->label($this->roster->begriffe()->one()), [
			'appointment' => $appointment,
			'duties' => $board['duties'],
			'row' => $board['rows'][0],
			'candidates' => $candidates,
			'groupNames' => $groupNames,
		]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function take(int $id, int $duty, string $view = '', string $back = ''): RedirectResponse {
		try {
			[$appointment, $taken] = $this->roster->takeAsUser($id, $duty, $this->uid());
			$this->flash->ok(
				$this->l->t('Entered: %1$s, %2$s.', [$taken->getName(), $this->when($appointment)]),
				['action' => 'release', 'id' => $id, 'duty' => $duty, 'view' => $view, 'back' => $back],
			);
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->back($id, $view, $back);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function release(int $id, int $duty, string $view = '', string $back = ''): RedirectResponse {
		try {
			[$appointment, $released] = $this->roster->releaseAsUser($id, $duty, $this->uid());
			$this->flash->ok(
				$this->l->t('Handed back: %1$s, %2$s. The duty is open again.', [$released->getName(), $this->when($appointment)]),
				['action' => 'take', 'id' => $id, 'duty' => $duty, 'view' => $view, 'back' => $back],
			);
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return $this->back($id, $view, $back);
	}

	private function back(int $id, string $view, string $back): RedirectResponse {
		if ($back === 'termin') {
			return $this->to('plan.show', ['id' => $id]);
		}
		$view = in_array($view, self::VIEWS, true) ? $view : '';
		return $this->to('plan.index', $view === '' ? [] : ['zeige' => $view], 'termin-' . $id);
	}
}
