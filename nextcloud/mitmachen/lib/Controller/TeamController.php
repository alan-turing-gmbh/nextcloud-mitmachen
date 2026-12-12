<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\AskService;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\InvalidInput;
use OCA\Mitmachen\Service\Mails;
use OCA\Mitmachen\Service\SignupException;
use OCA\Mitmachen\Service\SignupService;
use OCA\Mitmachen\Service\TeamAccess;
use OCA\Mitmachen\Service\Texte;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Team-Bereich der Mitmach-App in der Nextcloud: alle Veranstaltungen und wer
 * zugesagt hat, mit Kontakten und Nachrichten. Dazu die Anfragen an bestimmte
 * Personen: wer angefragt ist und was zurückgemeldet wurde. Nur für das Team.
 */
class TeamController extends TeamBase {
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
		private AskService $asks,
		private SignupService $signupService,
	) {
		parent::__construct($request, $events, $team, $session, $users, $urls, $l, $navigation, $flash);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function index(string $frueher = ''): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$now = $this->events->now();
		$past = $frueher === '1';
		$list = $past
			? array_values(array_filter($this->events->all(), static fn (Event $e): bool => $e->isPast($now)))
			: $this->events->upcoming();
		$statuses = $this->events->withStatusMany($list, $now);
		$asks = $this->asks->countsByEvent($list);

		$rows = [];
		foreach ($list as $event) {
			$withStatus = $statuses[$event->getId()];
			$rows[] = [
				'event' => $event,
				'signups' => array_sum(array_map(static fn (array $pair): int => $pair[1]['signups'], $withStatus)),
				'items' => count($withStatus),
				'missing' => EventService::missingLines($event, $withStatus),
				// [angefragt, davon ohne Rückmeldung]
				'asks' => $asks[$event->getId()] ?? [0, 0],
			];
		}

		return $this->page('team-uebersicht', $past ? $this->l->t('Past events') : $this->l->t('Upcoming events'), [
			'rows' => $rows,
			'past' => $past,
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function event(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$now = $this->events->now();
		$withStatus = $this->events->withStatus($event, $now);
		$itemIds = array_map(static fn (array $pair): int => $pair[0]->getId(), $withStatus);
		// Der Text „Es fehlt noch“ ist für Abkündigung und Aushang: ohne Posten „nur für Angefragte“
		$missing = EventService::missingLines($event, EventService::publicOnly($withStatus));
		$publicUrl = $this->mails->publicLink($event);
		$signups = $this->events->signupsByItem($itemIds);
		$past = $event->isPast($now);

		// Anfragen an bestimmte Personen und der Kopiertext „Wer macht was“
		$board = $this->asks->board($event, $withStatus, $signups);
		$whoDoesWhat = Texte::werMachtWas(
			$event,
			$event->getExternalUrl() !== null ? [] : array_map(static fn (array $pair): array => [$pair[0], $pair[1], $signups[$pair[0]->getId()] ?? []], $withStatus),
			array_map(static fn (array $row): array => [
				'name' => $row['name'],
				'state' => $row['ask']->getState(),
				'answer' => $row['ask']->getAnswer(),
			], $board),
		);

		return $this->page('team-veranstaltung', $event->getTitle(), [
			'event' => $event,
			'withStatus' => $withStatus,
			'signups' => $signups,
			'board' => $board,
			'whoDoesWhat' => $whoDoesWhat,
			'candidates' => $past ? ['users' => [], 'groups' => []] : $this->asks->candidates(array_map(static fn (array $row): string => $row['ask']->getUid(), $board)),
			'missingText' => Texte::esFehltNoch($event, $missing, $publicUrl),
			// Gibt es Posten, die auf der öffentlichen Seite stehen?
			'hasPublicItems' => EventService::publicOnly($withStatus) !== [],
			'publicUrl' => $publicUrl,
			'contact' => $this->displayName($event->getContactUid()),
			'deputy' => $this->displayName($event->getDeputyUid()),
			'past' => $past,
		]);
	}

	/**
	 * Eine Person oder alle Mitglieder einer Gruppe für die Veranstaltung anfragen.
	 * Sie sehen die Veranstaltung dann unter „Anfragen an mich“.
	 */
	#[NoAdminRequired]
	#[UseSession]
	public function ask(int $id, string $who = '', string $group = '', string $hint = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$by = (string)$this->session->getUser()?->getUID();
		try {
			if ($event->isPast($this->events->now())) {
				$this->flash->error($this->l->t('This event is over.'));
			} elseif ($who !== '') {
				[$ask, $new] = $this->asks->ask($event, $who, $hint, $by);
				$name = $this->asks->name($ask->getUid());
				$this->flash->ok($new
					? $this->l->t('Asked: %s. The event now appears on this person’s dashboard under “Requests for me”.', [$name])
					: $this->l->t('%s had already been asked.', [$name]));
			} elseif ($group !== '') {
				[$new, $known] = $this->asks->askGroup($event, $group, $hint, $by);
				$this->flash->ok($this->l->n('%n person asked.', '%n people asked.', $new)
					. ($known > 0 ? ' ' . $this->l->n('%n had already been asked.', '%n had already been asked.', $known) : ''));
			} else {
				$this->flash->error($this->l->t('Please choose a person or a group.'));
			}
		} catch (InvalidInput $e) {
			$this->flash->error(isset($e->fields['hint'])
				? $this->l->t('The text is too long. Please use at most %s characters.', ['200'])
				: $this->l->t('This account or group does not exist.'));
		}
		return $this->toEvent($id, 'anfragen');
	}

	/** Eine Anfrage zurücknehmen, samt Rückmeldung und übernommenen Posten der Person */
	#[NoAdminRequired]
	#[UseSession]
	public function unask(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$removed = $this->asks->remove($id);
		if ($removed === null) {
			$this->flash->error($this->l->t('This request does not exist (any more).'));
			return new RedirectResponse($this->urls->linkToRoute(Application::APP_ID . '.team.index'));
		}
		[$ask, $signups] = $removed;
		$this->flash->ok($this->l->t('%s is no longer asked.', [$this->asks->name($ask->getUid())])
			. ($signups > 0 ? ' ' . $this->l->n('%n sign-up of this person was removed.', '%n sign-ups of this person were removed.', $signups) : ''));
		return $this->toEvent($ask->getEventId(), 'anfragen');
	}

	/**
	 * Eine Zusage für jemanden eintragen, zum Beispiel nach einem Anruf oder
	 * von einem Zettel. {id} ist der Posten.
	 */
	#[NoAdminRequired]
	#[UseSession]
	public function enter(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$item = $this->events->item($id);
		if ($item === null) {
			return $this->notFound();
		}
		$params = [];
		foreach (['name', 'count', 'what', 'message', 'contact', 'consent'] as $field) {
			$value = $this->request->getParam($field);
			if ($value !== null) {
				$params[$field] = $value;
			}
		}
		try {
			[$signup] = $this->signupService->create($id, $params, $this->uid());
			$this->flash->ok($this->l->t('Entered: %s.', [(string)$signup->getName()]));
		} catch (InvalidInput $e) {
			$labels = [
				'name' => $this->l->t('Name'),
				'count' => $this->l->t('How many?'),
				'what' => $this->l->t('What exactly?'),
				'message' => $this->l->t('Message'),
				'contact' => $this->l->t('Email or phone'),
				'consent' => $this->l->t('Consent'),
			];
			$lines = [];
			foreach ($this->errorTexts($e->fields) as $field => $text) {
				$lines[] = ($labels[$field] ?? $field) . ': ' . $text;
			}
			$this->flash->error($this->l->t('Not entered.') . ' ' . implode(' ', $lines));
		} catch (SignupException $e) {
			$this->flash->error(match (true) {
				$e->error === 'too_many' => $this->l->n('Not entered: Only %n is still free.', 'Not entered: Only %n are still free.', (int)$e->remaining),
				$e->reason === 'full' => $this->l->t('Not entered: This item is full.'),
				$e->reason === 'deadline' => $this->l->t('Not entered: The deadline has passed.'),
				$e->reason === 'past' => $this->l->t('Not entered: The event is over.'),
				default => $this->l->t('Not entered: No sign-ups are possible here.'),
			});
		}
		return $this->toEvent($item->getEventId(), 'posten-' . $item->getId());
	}

	/** Eine Zusage zurücknehmen: Sie wird gelöscht. {id} ist die Zusage. */
	#[NoAdminRequired]
	#[UseSession]
	public function cancel(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$found = $this->signupService->byId($id);
		if ($found === null) {
			$this->flash->error($this->l->t('This sign-up does not exist (any more).'));
			return $this->toIndex();
		}
		[$signup, $item, $event] = $found;
		$this->signupService->cancel($signup, $this->uid());
		$this->flash->ok($this->l->t('Withdrawn: the sign-up of %s.', [(string)($signup->getName() ?? $this->l->t('(name deleted)'))]));
		return $this->toEvent($event->getId(), 'posten-' . $item->getId());
	}
}
