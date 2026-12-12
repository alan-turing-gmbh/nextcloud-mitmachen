<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;

/**
 * Wer zum Team der Mitmach-App gehört: die Administratoren und die Gruppe,
 * die unter Verwaltung → Mitmachen gewählt ist. Das Team sieht Namen,
 * Kontakte und Nachrichten der Zusagen.
 */
class TeamAccess {
	public const KEY_TEAM_GROUP = 'team_group';

	public function __construct(
		private IAppConfig $config,
		private IGroupManager $groups,
	) {
	}

	public function teamGroup(): string {
		return $this->config->getValueString(Application::APP_ID, self::KEY_TEAM_GROUP);
	}

	public function isTeam(string $uid): bool {
		if ($uid === '') {
			return false;
		}
		if ($this->groups->isAdmin($uid)) {
			return true;
		}
		$group = $this->teamGroup();
		return $group !== '' && $this->groups->isInGroup($uid, $group);
	}

	/**
	 * Mitglieder des Teams, die Ansprechperson oder Vertretung sein können.
	 *
	 * @return array<string, string> Konto → Anzeigename, nach Namen sortiert
	 */
	public function members(): array {
		$members = [];
		$group = $this->teamGroup() === '' ? null : $this->groups->get($this->teamGroup());
		foreach ($group?->getUsers() ?? [] as $user) {
			$members[$user->getUID()] = $user->getDisplayName();
		}
		asort($members, SORT_NATURAL | SORT_FLAG_CASE);
		return $members;
	}
}
