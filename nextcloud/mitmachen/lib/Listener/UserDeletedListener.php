<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Listener;

use OCA\Mitmachen\Service\AskService;
use OCA\Mitmachen\Service\RosterService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;

/**
 * Wird ein Nextcloud-Konto gelöscht, verschwinden auch seine Einträge im
 * Dienstplan, die Anfragen an das Konto und die Posten, die es damit
 * übernommen hat. Dienste und Posten sind dann wieder offen.
 *
 * @template-implements IEventListener<UserDeletedEvent>
 */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private RosterService $roster,
		private AskService $asks,
	) {
	}

	public function handle(Event $event): void {
		if ($event instanceof UserDeletedEvent) {
			$this->roster->forgetUser($event->getUser()->getUID());
			$this->asks->forgetUser($event->getUser()->getUID());
		}
	}
}
