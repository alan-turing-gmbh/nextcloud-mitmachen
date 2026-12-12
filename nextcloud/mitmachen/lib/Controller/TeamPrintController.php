<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\Mails;
use OCA\Mitmachen\Service\Organisation;
use OCA\Mitmachen\Service\Qr;
use OCA\Mitmachen\Service\TeamAccess;
use OCA\Mitmachen\Service\Zeit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Team-Bereich, zum Drucken: der A4-Aushang mit QR-Code und die Liste zum
 * Abhaken. Beide Seiten kommen ohne die Kopfzeile der Nextcloud.
 */
class TeamPrintController extends TeamBase {
	public function __construct(
		IRequest $request,
		EventService $events,
		TeamAccess $team,
		IUserSession $session,
		IUserManager $users,
		IURLGenerator $urls,
		IL10N $l,
		INavigationManager $navigation,
		Flash $flash,
		private Mails $mails,
		private Organisation $organisation,
	) {
		parent::__construct($request, $events, $team, $session, $users, $urls, $l, $navigation, $flash);
	}

	/** Aushang: was noch fehlt, QR-Code, Adresse und Telefonnummer */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function aushang(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$publicUrl = $this->mails->publicLink($event);
		try {
			$qr = Qr::svg($publicUrl);
		} catch (\InvalidArgumentException) {
			$qr = null;
		}
		// Auf dem Aushang steht nur, was auch auf der öffentlichen Seite steht
		$public = EventService::publicOnly($this->events->withStatus($event));
		return $this->sheet('team-aushang', $event, [
			'missing' => EventService::missingLines($event, $public),
			'hasItems' => $public !== [],
			'qr' => $qr,
			'address' => (string)preg_replace('~^https?://~', '', $publicUrl),
			'name' => $this->organisation->name(),
		]);
	}

	/** Liste zum Abhaken: alle Zusagen je Posten, mit leeren Zeilen für offene Plätze */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function liste(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$withStatus = $this->events->withStatus($event);
		$now = $this->events->now();
		return $this->sheet('team-liste', $event, [
			'withStatus' => $withStatus,
			'signups' => $this->events->signupsByItem(array_map(static fn (array $pair): int => $pair[0]->getId(), $withStatus)),
			'asOf' => Zeit::dateNumeric($now) . ', ' . Zeit::time($now) . ' Uhr',
		]);
	}

	/** @param array<string, mixed> $params */
	private function sheet(string $template, Event $event, array $params): TemplateResponse {
		$asset = fn (string $file): string => $this->urls->linkTo(Application::APP_ID, $file) . '?v=' . (@filemtime(__DIR__ . '/../../' . $file) ?: 0);
		$response = new TemplateResponse(Application::APP_ID, $template, $params + [
			'event' => $event,
			'css' => $asset('css/druck.css'),
			'js' => $asset('js/drucken.js'),
			'back' => $this->urls->linkToRoute(Application::APP_ID . '.team.event', ['id' => $event->getId()]),
		], TemplateResponse::RENDER_AS_BLANK);
		$response->addHeader('Cache-Control', 'no-store');
		$response->addHeader('X-Robots-Tag', 'noindex, nofollow');
		return $response;
	}
}
