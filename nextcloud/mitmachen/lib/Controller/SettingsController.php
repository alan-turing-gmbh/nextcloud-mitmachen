<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\Organisation;
use OCA\Mitmachen\Service\RosterService;
use OCA\Mitmachen\Service\TeamAccess;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Formulare unter Verwaltung → Mitmachen. Nur für Administratoren
 * (die Voreinstellung jedes Controllers ohne #[NoAdminRequired]).
 */
class SettingsController extends Controller {
	public function __construct(
		IRequest $request,
		private IAppConfig $config,
		private IURLGenerator $urls,
		private IGroupManager $groups,
		private Organisation $organisation,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Name der Organisation und Gruß unter den E-Mails; leer heißt: Voreinstellung */
	public function saveGeneral(string $orgName = '', string $signature = ''): RedirectResponse {
		$this->organisation->save($orgName, $signature);
		return $this->back();
	}

	/**
	 * Wer außer den Administratoren den Dienstplan verwaltet, wie seine Termine heißen
	 * und ob sie eine Farbmarkierung haben. Wörter und Farbe nur, wenn das Formular
	 * sie mitschickt (Feld „roster“).
	 */
	public function savePlanner(string $plannerGroup = '', string $roster = '', string $termOne = '', string $termMany = '', string $colours = ''): RedirectResponse {
		$this->saveGroup(RosterService::KEY_PLANNER_GROUP, $plannerGroup);
		if ($roster !== '') {
			$this->organisation->saveRoster($termOne, $termMany, $colours !== '');
		}
		return $this->back();
	}

	/** Wer außer den Administratoren zum Team der Mitmach-App gehört */
	public function saveTeam(string $teamGroup = ''): RedirectResponse {
		$this->saveGroup(TeamAccess::KEY_TEAM_GROUP, $teamGroup);
		return $this->back();
	}

	private function saveGroup(string $key, string $group): void {
		$group = trim($group);
		if ($group === '' || !$this->groups->groupExists($group)) {
			$this->config->deleteKey(Application::APP_ID, $key);
		} else {
			$this->config->setValueString(Application::APP_ID, $key, $group);
		}
	}

	private function back(): RedirectResponse {
		return new RedirectResponse($this->urls->linkToRoute('settings.AdminSettings.index', ['section' => Application::APP_ID]));
	}
}
