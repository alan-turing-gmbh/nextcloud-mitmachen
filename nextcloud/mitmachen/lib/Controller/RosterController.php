<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Appointment;
use OCA\Mitmachen\Service\AskService;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\RosterService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

/** Gemeinsames der Seiten des Dienstplans für angemeldete Benutzer */
abstract class RosterController extends Controller {
	/** Erlaubte Werte für den Filter über dem Plan */
	protected const VIEWS = ['', 'offen', 'meine'];

	public function __construct(
		IRequest $request,
		protected RosterService $roster,
		protected Flash $flash,
		protected IURLGenerator $urls,
		protected IL10N $l,
		protected IUserSession $userSession,
		protected IGroupManager $groups,
		protected AskService $asks,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	protected function uid(): string {
		return (string)$this->userSession->getUser()?->getUID();
	}

	protected function formatter(): Formatter {
		return Formatter::forL10N($this->l);
	}

	protected function route(string $name, array $args = []): string {
		return $this->urls->linkToRoute(Application::APP_ID . '.' . $name, $args);
	}

	protected function to(string $name, array $args = [], string $anchor = ''): RedirectResponse {
		return new RedirectResponse($this->route($name, $args) . ($anchor === '' ? '' : '#' . $anchor));
	}

	/** @param array<string, mixed> $params */
	protected function page(string $template, string $active, string $title, array $params): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'dienstplan');
		$response = new TemplateResponse(Application::APP_ID, $template, $params + [
			'active' => $active,
			'planner' => $this->roster->isPlanner($this->uid()),
			'flash' => $this->flash->take(),
			'url' => fn (string $name, array $args = []): string => $this->route($name, $args),
			'mitmachUrl' => $this->route('oeffentlich.start'),
			// [alle, offene] kommende Anfragen an mich: für den Reiter „Anfragen an mich“
			'asks' => $this->asks->counts($this->uid()),
			'f' => $this->formatter(),
			'pageTitle' => $title,
			'b' => $this->roster->begriffe(),
		]);
		return $response;
	}

	protected function forbidden(): TemplateResponse {
		$response = new TemplateResponse('core', '403', [
			'message' => $this->l->t('Only the people who manage the duty roster can open this page.'),
		], TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus(Http::STATUS_FORBIDDEN);
		return $response;
	}

	/** „So., 10. Jan., 10:00“ */
	protected function when(Appointment $appointment): string {
		return $this->formatter()->start($appointment->startsAt());
	}

	/** Farbmarkierung als Klassenname für den Farbpunkt */
	public static function colorClass(?string $color): string {
		return match (mb_strtolower(trim((string)$color))) {
			'grün' => 'gruen',
			'weiß', 'weiss' => 'weiss',
			'lila', 'violett' => 'lila',
			'rot' => 'rot',
			'schwarz' => 'schwarz',
			'rosa' => 'rosa',
			default => '',
		};
	}
}
