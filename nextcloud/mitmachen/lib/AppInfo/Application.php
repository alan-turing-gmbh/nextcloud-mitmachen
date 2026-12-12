<?php

declare(strict_types=1);

namespace OCA\Mitmachen\AppInfo;

use OCA\Mitmachen\Dashboard\AskedWidget;
use OCA\Mitmachen\Dashboard\HelpNeededWidget;
use OCA\Mitmachen\Dashboard\MyDutiesWidget;
use OCA\Mitmachen\Dashboard\OpenDutiesWidget;
use OCA\Mitmachen\Dashboard\UpcomingWidget;
use OCA\Mitmachen\Listener\UserDeletedListener;
use OCA\Mitmachen\Service\TeamAccess;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\User\Events\UserDeletedEvent;

class Application extends App implements IBootstrap {
	public const APP_ID = 'mitmachen';

	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	public function register(IRegistrationContext $context): void {
		$context->registerDashboardWidget(AskedWidget::class);
		$context->registerDashboardWidget(OpenDutiesWidget::class);
		$context->registerDashboardWidget(MyDutiesWidget::class);
		$context->registerDashboardWidget(UpcomingWidget::class);
		$context->registerDashboardWidget(HelpNeededWidget::class);
		$context->registerEventListener(UserDeletedEvent::class, UserDeletedListener::class);
	}

	public function boot(IBootContext $context): void {
		$context->injectFn($this->registerTeamNavigation(...));
	}

	/**
	 * Eintrag „Mitmachen“ in der oberen Leiste, nur für das Team. Die Nextcloud
	 * ruft die Funktion erst auf, wenn alle Apps geladen sind und die Anmeldung
	 * feststeht; null heißt: kein Eintrag.
	 */
	private function registerTeamNavigation(INavigationManager $navigation, IUserSession $session, TeamAccess $team, IURLGenerator $urls): void {
		$navigation->add(static function () use ($session, $team, $urls): ?array {
			$uid = $session->getUser()?->getUID();
			if ($uid === null || !$team->isTeam($uid)) {
				return null;
			}
			return [
				'id' => 'mitmachen-team',
				'app' => self::APP_ID,
				'order' => 4,
				'href' => $urls->linkToRoute(self::APP_ID . '.team.index'),
				'icon' => $urls->imagePath(self::APP_ID, 'team.svg'),
				'name' => 'Mitmachen',
				'type' => 'link',
			];
		});
	}
}
