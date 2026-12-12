<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Service\Formatter;
use OCP\Dashboard\Model\WidgetItem;

/**
 * Offene Dienste: die nächsten Termine, in denen noch jemand fehlt.
 * Gezeigt wird, was die angemeldete Person selbst übernehmen kann; wer den
 * Plan verwaltet, sieht alles Offene.
 */
class OpenDutiesWidget extends DutyWidget {
	public function getId(): string {
		return 'mitmachen-dienste-offen';
	}

	public function getTitle(): string {
		return $this->l->t('Open duties');
	}

	public function getOrder(): int {
		return 8;
	}

	protected function entries(string $userId, int $limit): array {
		return $this->roster->openFor($userId, $limit);
	}

	protected function item(Appointment $appointment, array $duties, Formatter $formatter): WidgetItem {
		$subtitle = $formatter->start($appointment->startsAt()) . ' · ' . $this->l->t('Missing: %s', [self::names($duties)]);
		return new WidgetItem($appointment->label($this->roster->begriffe()->one()), $subtitle, $this->link($appointment), $this->icon($appointment, 'offen'));
	}

	protected function emptyMessage(): string {
		return $this->l->t('Every duty is taken. Thank you!');
	}

	protected function view(): string {
		return 'offen';
	}
}
