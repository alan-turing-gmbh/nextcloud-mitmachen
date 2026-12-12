<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Service\AskRules;
use OCA\Mitmachen\Service\AskService;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\Flash;
use OCA\Mitmachen\Service\InvalidInput;
use OCA\Mitmachen\Service\RosterService;
use OCA\Mitmachen\Service\SignupException;
use OCA\Mitmachen\Service\Texte;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

/**
 * „Anfragen an mich“: Veranstaltungen, für die das Team mich um eine
 * Rückmeldung gebeten hat. Hier sage ich, ob ich dabei bin und was ich
 * übernehme. Nur die angefragte Person selbst kommt auf ihre Seite.
 */
class AskController extends RosterController {
	public function __construct(
		IRequest $request,
		RosterService $roster,
		Flash $flash,
		IURLGenerator $urls,
		IL10N $l,
		IUserSession $userSession,
		IGroupManager $groups,
		AskService $asks,
		private EventService $events,
	) {
		parent::__construct($request, $roster, $flash, $urls, $l, $userSession, $groups, $asks);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function index(): TemplateResponse {
		return $this->askPage('anfragen', $this->l->t('Requests for me'), [
			'rows' => $this->asks->forUser($this->uid()),
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function show(int $id): TemplateResponse|RedirectResponse {
		[$ask, $event] = $this->mine($id);
		if ($ask === null || $event === null) {
			return $this->notAsked();
		}
		$uid = $this->uid();
		$now = $this->events->now();
		// Mit externer Anmeldung gibt es hier keine Posten zum Übernehmen.
		$withStatus = $event->getExternalUrl() !== null ? [] : $this->events->withStatus($event, $now);
		$signups = $this->events->signupsByItem(array_map(static fn (array $pair): int => $pair[0]->getId(), $withStatus));

		// Je Posten: meine Zusage und die Namen der anderen Angefragten. Wer über
		// die öffentliche Seite zugesagt hat, bleibt hier ungenannt.
		$mine = [];
		$others = [];
		foreach ($signups as $itemId => $list) {
			foreach ($list as $signup) {
				if ($signup->getUid() === $uid) {
					$mine[$itemId] = $signup;
				} elseif ($signup->getUid() !== null) {
					$others[$itemId][] = (string)$signup->getName();
				}
			}
		}

		return $this->askPage('anfrage', $event->getTitle(), [
			'ask' => $ask,
			'event' => $event,
			'past' => $event->isPast($now),
			'withStatus' => $withStatus,
			'mine' => $mine,
			'others' => $others,
			'board' => $this->asks->board($event, $withStatus, $signups),
			'uid' => $uid,
			'contact' => $event->getContactUid() === null ? null : $this->asks->name($event->getContactUid()),
		]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function answer(int $id, string $state = '', string $answer = ''): RedirectResponse {
		[$ask, $event] = $this->mine($id);
		if ($ask === null || $event === null) {
			return $this->notAsked();
		}
		try {
			$saved = $this->asks->answer($ask, $event, $state, $answer);
			$this->flash->ok($saved->getState() === Ask::NO
				? $this->l->t('Saved: You cannot make it. Thank you for letting us know.')
				: $this->l->t('Saved: You are taking part. Thank you!'));
		} catch (InvalidInput $e) {
			$this->flash->error(isset($e->fields['answer'])
				? $this->l->t('The text is too long. Please use at most %s characters.', [(string)AskRules::MAX])
				: $this->l->t('Please choose “I am taking part” or “I cannot make it”.'));
		} catch (SignupException) {
			$this->flash->error($this->l->t('This event is over.'));
		}
		return $this->to('ask.show', ['id' => $id]);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function take(int $id, int $item = 0, string $count = '', string $what = ''): RedirectResponse {
		[$ask, $event] = $this->mine($id);
		if ($ask === null || $event === null) {
			return $this->notAsked();
		}
		try {
			[$signup, $taken] = $this->asks->take($ask, $event, $item, $count, $what);
			$this->flash->ok($this->l->t('Entered: %s. Thank you!', [
				Texte::postenZeile($taken) . ($taken->getKind() === 'team' ? '' : ' – ' . Texte::umfang($taken, $signup->getCount(), $signup->getWhat())),
			]));
		} catch (InvalidInput $e) {
			$this->flash->error(isset($e->fields['count'])
				? $this->l->t('Please enter a number from 1 to 100.')
				: $this->l->t('The text is too long. Please use at most %s characters.', ['80']));
		} catch (SignupException $e) {
			$this->flash->error($this->why($e));
		}
		return $this->to('ask.show', ['id' => $id], 'posten-' . $item);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function release(int $id, int $item = 0): RedirectResponse {
		[$ask, $event] = $this->mine($id);
		if ($ask === null || $event === null) {
			return $this->notAsked();
		}
		try {
			$released = $this->asks->release($ask, $event, $item);
			$this->flash->ok($this->l->t('Handed back: %s. This is open again.', [Texte::postenZeile($released)]));
		} catch (SignupException $e) {
			$this->flash->error($this->why($e));
		}
		return $this->to('ask.show', ['id' => $id], 'posten-' . $item);
	}

	/** @return array{0: ?Ask, 1: ?Event} meine Anfrage zu dieser Veranstaltung */
	private function mine(int $eventId): array {
		$ask = $this->asks->find($eventId, $this->uid());
		return $ask === null ? [null, null] : [$ask, $this->events->byId($eventId)];
	}

	/** Ob es die Veranstaltung gibt, erfährt nur, wer angefragt ist. */
	private function notAsked(): RedirectResponse {
		$this->flash->error($this->l->t('You have not been asked for this event.'));
		return $this->to('ask.index');
	}

	private function why(SignupException $e): string {
		return match (true) {
			$e->error === 'duplicate' => $this->l->t('You have already taken this on.'),
			$e->error === 'too_many' => $this->l->n('Only %n is still open.', 'Only %n are still open.', (int)$e->remaining),
			$e->error === 'closed' && $e->reason === 'full' => $this->l->t('Someone else was faster: Nothing is open here any more.'),
			$e->error === 'closed' && $e->reason === 'deadline' => $this->l->t('The deadline has passed.'),
			$e->error === 'closed' && $e->reason === 'past' => $this->l->t('This event is over.'),
			default => $this->l->t('This is not possible (any more).'),
		};
	}

	/** @param array<string, mixed> $params */
	private function askPage(string $template, string $title, array $params): TemplateResponse {
		$response = $this->page($template, 'anfragen', $title, $params);
		// Nach dienstplan.css, weil team.css dessen Regeln ergänzt
		Util::addStyle(Application::APP_ID, 'team');
		return $response;
	}
}
