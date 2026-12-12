<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\AskService;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\Texte;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IConditionalWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Anfragen an mich: Veranstaltungen, für die das Team mich um eine
 * Rückmeldung gebeten hat. Zuerst die, bei denen meine Rückmeldung noch fehlt.
 * Das Widget gibt es nur für Konten, die gerade für etwas angefragt sind.
 */
class AskedWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget, IReloadableWidget, IConditionalWidget {
	public const ID = 'mitmachen-anfragen';

	public function __construct(
		private IL10N $l,
		private IURLGenerator $urls,
		private AskService $asks,
		private IUserSession $session,
	) {
	}

	public function getId(): string {
		return self::ID;
	}

	public function getTitle(): string {
		return $this->l->t('Requests for me');
	}

	public function getOrder(): int {
		return 7;
	}

	public function isEnabled(): bool {
		$uid = $this->session->getUser()?->getUID();
		return $uid !== null && $this->asks->counts($uid)[0] > 0;
	}

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$formatter = Formatter::forL10N($this->l);
		$rows = $this->asks->forUser($userId);
		// Was noch auf meine Rückmeldung wartet, steht oben; sonst nach Beginn.
		usort($rows, static fn (array $a, array $b): int
			=> [!$a['ask']->isOpen(), $a['event']->getStartsAt(), $a['event']->getId()] <=> [!$b['ask']->isOpen(), $b['event']->getStartsAt(), $b['event']->getId()]);

		$items = [];
		foreach (array_slice($rows, 0, max(1, min($limit, 30))) as $row) {
			$ask = $row['ask'];
			$event = $row['event'];
			$posts = array_map(static fn (array $pair): string => Texte::postenZeile($pair[0]), $row['posts']);
			$items[] = new WidgetItem(
				$event->getTitle(),
				// Das Wichtige zuerst: Das Dashboard kürzt lange Zeilen ab, und der Tag steht schon im Kalenderblatt.
				Texte::anfrageStand($ask->getState(), $ask->getAnswer(), $posts) . ' · ' . $formatter->start($event->getStartsAt()),
				$this->route('ask.show', ['id' => $event->getId()]),
				$this->route('icon.date', [
					'variant' => $ask->isOpen() ? 'offen' : 'termin',
					'date' => Formatter::dateKey($event->getStartsAt()),
				]),
			);
		}
		return new WidgetItems($items, $this->l->t('There is no request for you at the moment.'));
	}

	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(WidgetButton::TYPE_MORE, $this->route('ask.index'), $this->l->t('All requests for me'))];
	}

	public function getIconClass(): string {
		return 'icon-calendar-dark';
	}

	public function getIconUrl(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getUrl(): ?string {
		return $this->route('ask.index');
	}

	public function getReloadInterval(): int {
		return 300;
	}

	public function load(): void {
	}

	private function route(string $name, array $args = []): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.' . $name, $args);
	}
}
