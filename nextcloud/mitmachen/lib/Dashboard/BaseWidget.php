<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Formatter;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Gemeinsames der beiden Widgets zur Mitmach-App. Das Dashboard zeigt sie
 * selbst an (IAPIWidgetV2), die App bringt dafür kein eigenes JavaScript mit.
 * Die Links führen auf die öffentlichen Seiten.
 */
abstract class BaseWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget, IReloadableWidget {
	public function __construct(
		protected IL10N $l,
		protected IURLGenerator $urls,
		protected EventService $events,
	) {
	}

	/**
	 * @return list<array{0: Event, 1: list<string>}> Veranstaltung und was noch fehlt
	 */
	abstract protected function events(int $limit): array;

	/** @param list<string> $missing */
	abstract protected function item(Event $event, array $missing, Formatter $formatter): WidgetItem;

	abstract protected function emptyMessage(): string;

	/** Knopf unter der Liste: Route der öffentlichen Seite und Beschriftung */
	abstract protected function moreButton(): array;

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$formatter = Formatter::forL10N($this->l);
		$items = array_map(
			fn (array $pair): WidgetItem => $this->item($pair[0], $pair[1], $formatter),
			$this->events(max(1, min($limit, 30))),
		);
		return new WidgetItems($items, $this->emptyMessage());
	}

	public function getWidgetButtons(string $userId): array {
		[$route, $text] = $this->moreButton();
		return [new WidgetButton(WidgetButton::TYPE_MORE, $this->route($route), $text)];
	}

	public function getIconClass(): string {
		return 'icon-calendar-dark';
	}

	public function getIconUrl(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getUrl(): ?string {
		return $this->route('oeffentlich.start');
	}

	public function getReloadInterval(): int {
		return 600;
	}

	public function load(): void {
	}

	protected function link(Event $event): string {
		return $this->route('oeffentlich.veranstaltung', ['slug' => $event->getSlug()]);
	}

	protected function route(string $name, array $args = []): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.' . $name, $args);
	}

	protected function icon(Event $event, string $variant): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.icon.date', [
			'variant' => $variant,
			'date' => Formatter::dateKey($event->getStartsAt()),
		]);
	}
}
