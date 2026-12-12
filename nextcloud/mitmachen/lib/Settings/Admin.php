<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Settings;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Organisation;
use OCA\Mitmachen\Service\RosterService;
use OCA\Mitmachen\Service\TeamAccess;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {
	public function __construct(
		private IURLGenerator $urls,
		private IGroupManager $groups,
		private RosterService $roster,
		private TeamAccess $team,
		private EventService $events,
		private Organisation $organisation,
	) {
	}

	public function getForm(): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'admin');
		$app = Application::APP_ID;
		$groups = [];
		foreach ($this->groups->search('', 200) as $group) {
			$groups[$group->getGID()] = $group->getDisplayName();
		}
		asort($groups);

		return new TemplateResponse($app, 'admin', [
			'orgName' => $this->organisation->storedName(),
			'orgNameDefault' => $this->organisation->name(),
			'signature' => $this->organisation->storedSignature(),
			'signatureDefault' => $this->organisation->signature(),
			'maxLength' => Organisation::MAX_LENGTH,
			'generalUrl' => $this->urls->linkToRoute($app . '.settings.saveGeneral'),
			'importRosterUrl' => $this->urls->linkToRoute($app . '.einlesen.dienstplan'),
			'importEventsUrl' => $this->urls->linkToRoute($app . '.einlesen.termine'),
			'importLegacyUrl' => $this->urls->linkToRoute($app . '.einlesen.alt'),
			'termOne' => $this->organisation->storedTermOne(),
			'termMany' => $this->organisation->storedTermMany(),
			'colours' => $this->organisation->colours(),
			'maxTerm' => Organisation::MAX_TERM,
			'b' => $this->roster->begriffe(),
			'groups' => $groups,
			'teamGroup' => $this->team->teamGroup(),
			'teamUrl' => $this->urls->linkToRoute($app . '.settings.saveTeam'),
			'teamPage' => $this->urls->linkToRoute($app . '.team.index'),
			'publicUrl' => $this->urls->linkToRouteAbsolute($app . '.oeffentlich.start'),
			'eventCount' => $this->events->count(),
			'plannerGroup' => $this->roster->plannerGroup(),
			'plannerUrl' => $this->urls->linkToRoute($app . '.settings.savePlanner'),
			'planUrl' => $this->urls->linkToRoute($app . '.plan.index'),
		], '');
	}

	public function getSection(): string {
		return Application::APP_ID;
	}

	public function getPriority(): int {
		return 10;
	}
}
