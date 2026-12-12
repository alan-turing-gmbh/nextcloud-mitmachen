<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\TeamAccess;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Util;

/**
 * Gemeinsames der Seiten im Team-Bereich: wer hinein darf, das Gerüst der
 * Seiten und die Texte zu Eingabefehlern.
 */
abstract class TeamBase extends Controller {
	public function __construct(
		IRequest $request,
		protected EventService $events,
		protected TeamAccess $team,
		protected IUserSession $session,
		protected IUserManager $users,
		protected IURLGenerator $urls,
		protected IL10N $l,
		protected INavigationManager $navigation,
		protected Flash $flash,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	protected function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}

	protected function allowed(): bool {
		return $this->team->isTeam($this->uid());
	}

	protected function displayName(?string $uid): ?string {
		if ($uid === null) {
			return null;
		}
		return $this->users->getDisplayName($uid) ?? $uid;
	}

	/** Zurück zur Veranstaltung im Team-Bereich, auf Wunsch zu einer Stelle der Seite */
	protected function toEvent(int $id, string $anchor = ''): RedirectResponse {
		return new RedirectResponse($this->urls->linkToRoute(Application::APP_ID . '.team.event', ['id' => $id]) . ($anchor === '' ? '' : '#' . $anchor));
	}

	protected function toIndex(): RedirectResponse {
		return new RedirectResponse($this->urls->linkToRoute(Application::APP_ID . '.team.index'));
	}

	/** @param array<string, mixed> $params */
	protected function page(string $template, string $title, array $params, int $status = Http::STATUS_OK): TemplateResponse {
		Util::addStyle(Application::APP_ID, 'dienstplan');
		Util::addStyle(Application::APP_ID, 'team');
		$this->navigation->setActiveEntry('mitmachen-team');
		$response = new TemplateResponse(Application::APP_ID, $template, $params + [
			'url' => fn (string $name, array $args = []): string => $this->urls->linkToRoute(Application::APP_ID . '.' . $name, $args),
			'flash' => $this->flash->take(),
			'pageTitle' => $title,
		]);
		$response->setStatus($status);
		return $response;
	}

	protected function notFound(): TemplateResponse {
		$response = new TemplateResponse('core', '404', [], TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus(Http::STATUS_NOT_FOUND);
		return $response;
	}

	protected function forbidden(): TemplateResponse {
		$response = new TemplateResponse('core', '403', [
			'message' => $this->l->t('Only the Mitmach team can open this page.'),
		], TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus(Http::STATUS_FORBIDDEN);
		return $response;
	}

	/**
	 * Texte zu den Fehlercodes der Prüfregeln, je Feld der erste.
	 *
	 * @param array<string, list<string>> $errors
	 * @return array<string, string>
	 */
	protected function errorTexts(array $errors): array {
		$special = [
			'slug.format' => $this->l->t('Only lower-case letters, digits and hyphens, for example ortsfest-2027.'),
			'slug.unique' => $this->l->t('This short name is already taken.'),
			'ends_at.order' => $this->l->t('The end is before the start.'),
			'slot_ends_at.order' => $this->l->t('The end is before the start.'),
			'slot_starts_at.required' => $this->l->t('Please also enter the start.'),
			'external_url.format' => $this->l->t('Please enter a complete address starting with https://.'),
			'start_date.required' => $this->l->t('Please enter a date.'),
			'contact.required' => $this->l->t('For “Join the team” a contact is needed, so that the team can get in touch.'),
			'contact.format' => $this->l->t('Please enter an email address or a phone number.'),
		];
		$general = [
			'required' => $this->l->t('Please fill this in.'),
			'number' => $this->l->t('Please enter a number greater than 0.'),
			'length' => $this->l->t('This is too long.'),
			'consent' => $this->l->t('Please confirm the consent – or leave the contact empty.'),
			'date' => $this->l->t('Please enter date and time.'),
		];
		$texts = [];
		foreach ($errors as $field => $codes) {
			$code = $codes[0] ?? '';
			$texts[$field] = $special[$field . '.' . $code] ?? $general[$code] ?? $this->l->t('Please check this.');
		}
		return $texts;
	}
}
