<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Service\Formatter;
use OCP\Dashboard\Model\WidgetItem;

/** Meine Dienste: die nächsten Termine, in denen ich eingetragen bin */
class MyDutiesWidget extends DutyWidget {
	public function getId(): string {
		return 'mitmachen-dienste-meine';
	}

	public function getTitle(): string {
		return $this->l->t('My duties');
	}

	public function getOrder(): int {
		return 9;
	}

	protected function entries(string $userId, int $limit): array {
		return $this->roster->mineFor($userId, $limit);
	}

	protected function item(Appointment $appointment, array $duties, Formatter $formatter): WidgetItem {
		$subtitle = $formatter->start($appointment->startsAt()) . ' · ' . $appointment->label($this->roster->begriffe()->one());
		return new WidgetItem(self::names($duties), $subtitle, $this->link($appointment), $this->icon($appointment, 'termin'));
	}

	protected function emptyMessage(): string {
		return $this->l->t('No duty entered yet.');
	}

	protected function view(): string {
		return 'meine';
	}
}
