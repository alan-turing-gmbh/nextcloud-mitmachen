<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Dashboard;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Duty;
use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\RosterService;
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
 * Gemeinsames der beiden Widgets zum Dienstplan. Jeder Eintrag ist ein
 * Termin und führt auf seine Seite, wo man sich ein- oder austrägt.
 */
abstract class DutyWidget implements IAPIWidgetV2, IIconWidget, IButtonWidget, IReloadableWidget {
	public function __construct(
		protected IL10N $l,
		protected IURLGenerator $urls,
		protected RosterService $roster,
	) {
	}

	/** @return list<array{appointment: Appointment, duties: list<Duty>}> */
	abstract protected function entries(string $userId, int $limit): array;

	/** @param list<Duty> $duties */
	abstract protected function item(Appointment $appointment, array $duties, Formatter $formatter): WidgetItem;

	abstract protected function emptyMessage(): string;

	/** Filter des Dienstplans, auf den der Knopf unter der Liste führt */
	abstract protected function view(): string;

	public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems {
		$formatter = Formatter::forL10N($this->l);
		$items = [];
		foreach ($this->entries($userId, max(1, min($limit, 30))) as $entry) {
			$items[] = $this->item($entry['appointment'], $entry['duties'], $formatter);
		}
		return new WidgetItems($items, $this->emptyMessage());
	}

	public function getWidgetButtons(string $userId): array {
		return [new WidgetButton(
			WidgetButton::TYPE_MORE,
			$this->urls->linkToRouteAbsolute(Application::APP_ID . '.plan.index', ['zeige' => $this->view()]),
			$this->l->t('Open the duty roster'),
		)];
	}

	public function getIconClass(): string {
		return 'icon-calendar-dark';
	}

	public function getIconUrl(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath(Application::APP_ID, 'app-dark.svg'));
	}

	public function getUrl(): ?string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.plan.index');
	}

	public function getReloadInterval(): int {
		return 300;
	}

	public function load(): void {
	}

	protected function link(Appointment $appointment): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.plan.show', ['id' => $appointment->getId()]);
	}

	protected function icon(Appointment $appointment, string $variant): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.icon.date', [
			'variant' => $variant,
			'date' => $appointment->getDateKey(),
		]);
	}

	/** @param list<Duty> $duties */
	protected static function names(array $duties): string {
		return implode(' · ', array_map(static fn (Duty $d): string => $d->getName(), $duties));
	}
}
