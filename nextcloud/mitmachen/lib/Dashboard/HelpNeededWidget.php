<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Formatter;
use OCP\Dashboard\Model\WidgetItem;

/** Hier fehlt noch etwas: Termine, für die noch Hilfe oder Mitgebrachtes gesucht wird */
class HelpNeededWidget extends BaseWidget {
	public function getId(): string {
		return 'mitmachen-offen';
	}

	public function getTitle(): string {
		return $this->l->t('Help needed');
	}

	public function getOrder(): int {
		return 11;
	}

	protected function events(int $limit): array {
		$upcoming = $this->events->upcoming();
		// Wie die öffentliche Seite, auf die das Widget führt: ohne Posten „nur für Angefragte“
		$statuses = $this->events->withStatusMany($upcoming, null, true);
		$result = [];
		foreach ($upcoming as $event) {
			$missing = EventService::missingLines($event, $statuses[$event->getId()]);
			if ($missing !== []) {
				$result[] = [$event, $missing];
				if (count($result) >= $limit) {
					break;
				}
			}
		}
		return $result;
	}

	protected function item(Event $event, array $missing, Formatter $formatter): WidgetItem {
		$subtitle = $formatter->start($event->getStartsAt()) . ' · '
			. $this->l->t('Missing: %s', [implode(' · ', $missing)]);
		return new WidgetItem($event->getTitle(), $subtitle, $this->link($event), $this->icon($event, 'offen'));
	}

	protected function emptyMessage(): string {
		return $this->l->t('Nothing is missing right now.');
	}

	protected function moreButton(): array {
		return ['oeffentlich.start', $this->l->t('All calls for help')];
	}
}
