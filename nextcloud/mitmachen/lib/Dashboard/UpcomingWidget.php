<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\Formatter;
use OCP\Dashboard\Model\WidgetItem;

/** Nächste Termine: was als Nächstes ansteht */
class UpcomingWidget extends BaseWidget {
	public function getId(): string {
		return 'mitmachen-termine';
	}

	public function getTitle(): string {
		return $this->l->t('Upcoming events');
	}

	public function getOrder(): int {
		return 10;
	}

	protected function events(int $limit): array {
		return array_map(static fn (Event $e): array => [$e, []], $this->events->upcoming($limit));
	}

	protected function item(Event $event, array $missing, Formatter $formatter): WidgetItem {
		$subtitle = $formatter->when($event->getStartsAt(), $event->getEndsAt());
		if ($event->getLocation() !== null) {
			$subtitle .= ' · ' . $event->getLocation();
		}
		return new WidgetItem($event->getTitle(), $subtitle, $this->link($event), $this->icon($event, 'termin'));
	}

	protected function emptyMessage(): string {
		return $this->l->t('No upcoming events.');
	}

	protected function moreButton(): array {
		return ['oeffentlich.kalender', $this->l->t('Open calendar')];
	}
}
