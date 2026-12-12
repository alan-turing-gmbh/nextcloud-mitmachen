<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Person;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\Formatter;
use OCA\Mitmachen\Service\RosterException;
use OCA\Mitmachen\Service\RosterService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Template\PublicTemplateResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * Der Weg ohne Nextcloud-Konto: Wer auf der Liste „Personen ohne Konto“ steht,
 * hat einen persönlichen Link. Die Seite dahinter zeigt die eigenen Dienste und
 * was noch offen ist, aber keine Namen anderer.
 *
 * Wer Links durchprobiert, wird von der Nextcloud ausgebremst.
 */
class LinkController extends Controller {
	public function __construct(
		IRequest $request,
		private RosterService $roster,
		private Flash $flash,
		private IURLGenerator $urls,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[UseSession]
	#[BruteForceProtection(action: 'mitmachen-link')]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function show(string $token): TemplateResponse {
		$person = $this->roster->personByToken($token);
		if ($person === null) {
			return $this->unknown();
		}
		$formatter = Formatter::forL10N($this->l);
		$mine = [];
		$open = [];
		foreach ($this->roster->board($this->roster->upcoming(), null, $person)['rows'] as $row) {
			if ($row['mine'] !== []) {
				$mine[] = $row;
			}
			if ($row['openForMe'] !== []) {
				$open[] = $row;
			}
		}

		Util::addStyle(Application::APP_ID, 'dienstplan');
		$response = new PublicTemplateResponse(Application::APP_ID, 'link', [
			'person' => $person,
			'mine' => $mine,
			'open' => $open,
			'flash' => $this->flash->take(),
			'f' => $formatter,
			'takeUrl' => $this->route('take', $token),
			'releaseUrl' => $this->route('release', $token),
			'b' => $this->roster->begriffe(),
		]);
		$response->setHeaderTitle($this->l->t('Duty roster'));
		$response->setFooterVisible(false);
		return $response;
	}

	#[PublicPage]
	#[UseSession]
	#[BruteForceProtection(action: 'mitmachen-link')]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function take(string $token, int $appointment = 0, int $duty = 0): TemplateResponse|RedirectResponse {
		return $this->act($token, function (Person $person) use ($appointment, $duty): void {
			[$w, $d] = $this->roster->takeAsPerson($appointment, $duty, $person);
			$this->flash->ok(
				$this->l->t('Entered: %1$s, %2$s.', [$d->getName(), Formatter::forL10N($this->l)->start($w->startsAt())]),
				['action' => 'release', 'appointment' => $appointment, 'duty' => $duty],
			);
		});
	}

	#[PublicPage]
	#[UseSession]
	#[BruteForceProtection(action: 'mitmachen-link')]
	#[AnonRateLimit(limit: 30, period: 60)]
	public function release(string $token, int $appointment = 0, int $duty = 0): TemplateResponse|RedirectResponse {
		return $this->act($token, function (Person $person) use ($appointment, $duty): void {
			[$w, $d] = $this->roster->releaseAsPerson($appointment, $duty, $person);
			$this->flash->ok(
				$this->l->t('Handed back: %1$s, %2$s. The duty is open again.', [$d->getName(), Formatter::forL10N($this->l)->start($w->startsAt())]),
				['action' => 'take', 'appointment' => $appointment, 'duty' => $duty],
			);
		});
	}

	private function act(string $token, \Closure $do): TemplateResponse|RedirectResponse {
		$person = $this->roster->personByToken($token);
		if ($person === null) {
			return $this->unknown();
		}
		try {
			$do($person);
		} catch (RosterException $e) {
			$this->flash->error($e->getMessage());
		}
		return new RedirectResponse($this->route('show', $token));
	}

	private function route(string $name, string $token): string {
		return $this->urls->linkToRoute(Application::APP_ID . '.link.' . $name, ['token' => $token]);
	}

	/** Unbekannter oder erneuerter Link: Seite nicht gefunden, und der Versuch zählt. */
	private function unknown(): TemplateResponse {
		$response = new TemplateResponse('core', '404', [], TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus(Http::STATUS_NOT_FOUND);
		$response->throttle(['action' => 'mitmachen-link']);
		return $response;
	}
}
