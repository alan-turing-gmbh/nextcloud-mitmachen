<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\BackgroundJob\MailJob;
use OCA\Mitmachen\Db\Ask;
use OCA\Mitmachen\Db\AskMapper;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\BackgroundJob\IJobList;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * E-Mails der Mitmach-App, als reiner Text über den Mailserver der Nextcloud.
 * Verschickt wird sofort. Scheitert der Versand, versucht es eine
 * Hintergrundaufgabe bis zu fünfmal erneut.
 * Ins Protokoll kommen Art der Mail und Ergebnis, aber keine Namen und Adressen.
 */
class Mails {
	public const MAX_ATTEMPTS = 5;

	public function __construct(
		private IMailer $mailer,
		private IURLGenerator $urls,
		private IUserManager $users,
		private LoggerInterface $logger,
		private IJobList $jobs,
		private EventService $events,
		private SignupMapper $signups,
		private AskMapper $asks,
		private Organisation $organisation,
	) {
	}

	/** Link „Meine Zusage“ (ansehen, zurücknehmen, Kontakt löschen) */
	public function signupLink(string $token): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.oeffentlich.zusage', ['token' => $token]);
	}

	public function teamLink(Event $event): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.team.event', ['id' => $event->getId()]);
	}

	public function publicLink(Event $event): string {
		return $this->urls->linkToRouteAbsolute(Application::APP_ID . '.oeffentlich.veranstaltung', ['slug' => $event->getSlug()]);
	}

	/** Bestätigung an die Person, die zugesagt hat (nur mit E-Mail-Adresse und Einwilligung) */
	public function confirmation(int $signupId, int $attempt = 1): void {
		$signup = $this->signups->findById($signupId);
		$email = $signup?->email();
		$item = $signup === null ? null : $this->events->item($signup->getItemId());
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($signup === null || $email === null || $item === null || $event === null) {
			return;
		}
		$link = $this->signupLink((string)$signup->getCancelToken());
		$sent = $this->send(
			'Bestätigung',
			[$email => (string)$signup->getName()],
			Texte::bestaetigungBetreff($item, $event),
			Texte::bestaetigungText($signup, $item, $event, $link, $this->organisation->absender()),
		);
		if (!$sent) {
			$this->retryLater(['type' => 'confirmation', 'signup' => $signupId], $attempt);
		}
	}

	/**
	 * Erinnerung an die Person, die zugesagt hat, zwei Tage vor dem Termin.
	 * Kein erneuter Versuch hier: Der Erinnerungslauf kommt stündlich wieder.
	 */
	public function reminder(int $signupId): bool {
		$signup = $this->signups->findById($signupId);
		$email = $signup?->email();
		$item = $signup === null ? null : $this->events->item($signup->getItemId());
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($signup === null || $email === null || $item === null || $event === null) {
			return false;
		}
		$link = $this->signupLink((string)$signup->getCancelToken());
		return $this->send(
			'Erinnerung',
			[$email => (string)$signup->getName()],
			Texte::erinnerungBetreff($item, $event),
			Texte::erinnerungText($signup, $item, $event, $link, $this->organisation->absender()),
		);
	}

	/** An die angefragte Person: Bitte um Rückmeldung, an die Adresse ihres Kontos */
	public function asked(int $askId, int $attempt = 1): void {
		$ask = $this->asks->findById($askId);
		$event = $ask === null ? null : $this->events->byId($ask->getEventId());
		$user = $ask === null ? null : $this->users->get($ask->getUid());
		$email = $user?->getEMailAddress();
		if ($ask === null || $event === null || $user === null || !$ask->isOpen()
			|| $email === null || $email === '' || !$this->mailer->validateMailAddress($email)) {
			return;
		}
		$by = $ask->getAskedBy() === null ? null : ($this->users->getDisplayName($ask->getAskedBy()) ?? null);
		$sent = $this->send(
			'Anfrage',
			[$email => $user->getDisplayName()],
			Texte::anfrageBetreff($event),
			Texte::anfrageText(
				$user->getDisplayName(),
				$ask->getHint(),
				$by,
				$event,
				$this->urls->linkToRouteAbsolute(Application::APP_ID . '.ask.show', ['id' => $event->getId()]),
				$this->organisation->absender(),
			),
		);
		if (!$sent) {
			$this->retryLater(['type' => 'asked', 'ask' => $askId], $attempt);
		}
	}

	/** Ansprechperson und Vertretung: neue Zusage. Wer sie selbst eingetragen hat ($actor), bekommt keine Mail. */
	public function signupCreated(int $signupId, ?string $actor, int $attempt = 1): void {
		$signup = $this->signups->findById($signupId);
		$item = $signup === null ? null : $this->events->item($signup->getItemId());
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($signup === null || $item === null || $event === null) {
			return;
		}
		$to = $this->teamRecipients($event, $actor);
		if ($to === []) {
			return;
		}
		$sent = $this->send(
			'neue Zusage (Team)',
			$to,
			Texte::neueZusageBetreff($item, $event),
			Texte::neueZusageText($signup, $item, $event, $this->status($event, $item), $this->teamLink($event)),
		);
		if (!$sent) {
			$this->retryLater(['type' => 'created', 'signup' => $signupId, 'actor' => $actor], $attempt);
		}
	}

	/**
	 * Ansprechperson und Vertretung: Absage. Die Zusage ist dann schon gelöscht,
	 * deshalb kommen die Angaben einzeln.
	 *
	 * @param array{item: int, name: string, count: int, what: ?string, by_team: bool, actor: ?string} $args
	 */
	public function signupCancelled(array $args, int $attempt = 1): void {
		$item = $this->events->item((int)$args['item']);
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($item === null || $event === null) {
			return;
		}
		$to = $this->teamRecipients($event, $args['actor']);
		if ($to === []) {
			return;
		}
		$sent = $this->send(
			'Absage (Team)',
			$to,
			Texte::absageBetreff($item, $event),
			Texte::absageText($args['name'], $args['count'], $args['what'], $args['by_team'], $item, $event, $this->status($event, $item), $this->teamLink($event)),
		);
		if (!$sent) {
			$this->retryLater(['type' => 'cancelled'] + $args, $attempt);
		}
	}

	/**
	 * Ansprechperson und Vertretung: Eine angefragte Person hat sich zurückgemeldet.
	 * Wer sich selbst zurückmeldet, bekommt darüber keine Mail.
	 *
	 * @param list<string> $released Posten, die mit einer Absage wieder frei geworden sind
	 */
	public function askAnswered(int $askId, array $released = [], int $attempt = 1): void {
		$ask = $this->asks->findById($askId);
		$event = $ask === null ? null : $this->events->byId($ask->getEventId());
		if ($ask === null || $event === null || $ask->isOpen()) {
			return;
		}
		$to = $this->teamRecipients($event, $ask->getUid());
		if ($to === []) {
			return;
		}
		$all = $this->asks->findByEvent($event->getId());
		$answered = count(array_filter($all, static fn (Ask $a): bool => !$a->isOpen()));
		$sent = $this->send(
			'Rückmeldung (Team)',
			$to,
			Texte::rueckmeldungBetreff($event),
			Texte::rueckmeldungText(
				$this->users->getDisplayName($ask->getUid()) ?? $ask->getUid(),
				$ask->getState(),
				$ask->getAnswer(),
				$released,
				$answered,
				count($all),
				$event,
				$this->teamLink($event) . '#anfragen',
			),
		);
		if (!$sent) {
			$this->retryLater(['type' => 'answered', 'ask' => $askId, 'released' => $released], $attempt);
		}
	}

	/** Erneuter Versuch aus der Hintergrundaufgabe */
	public function retry(array $args): void {
		$attempt = (int)($args['attempt'] ?? 2);
		match ($args['type'] ?? '') {
			'confirmation' => $this->confirmation((int)$args['signup'], $attempt),
			'created' => $this->signupCreated((int)$args['signup'], $args['actor'] ?? null, $attempt),
			'cancelled' => $this->signupCancelled([
				'item' => (int)$args['item'],
				'name' => (string)$args['name'],
				'count' => (int)$args['count'],
				'what' => $args['what'] ?? null,
				'by_team' => (bool)$args['by_team'],
				'actor' => $args['actor'] ?? null,
			], $attempt),
			'asked' => $this->asked((int)$args['ask'], $attempt),
			'answered' => $this->askAnswered((int)$args['ask'], array_values(array_map('strval', (array)($args['released'] ?? []))), $attempt),
			default => null,
		};
	}

	/** @return array{taken: int, signups: int} */
	private function status(Event $event, Item $item): array {
		foreach ($this->events->withStatus($event) as [$i, $status]) {
			if ($i->getId() === $item->getId()) {
				return $status;
			}
		}
		return ['taken' => 0, 'signups' => 0];
	}

	/** @return array<string, string> E-Mail-Adresse → Name */
	private function teamRecipients(Event $event, ?string $actor): array {
		$to = [];
		foreach (array_unique(array_filter([$event->getContactUid(), $event->getDeputyUid()])) as $uid) {
			if ($uid === $actor) {
				continue;
			}
			$user = $this->users->get($uid);
			$email = $user?->getEMailAddress();
			if ($user !== null && $email !== null && $email !== '' && $this->mailer->validateMailAddress($email)) {
				$to[$email] = $user->getDisplayName();
			}
		}
		return $to;
	}

	private function retryLater(array $args, int $attempt): void {
		if ($attempt >= self::MAX_ATTEMPTS) {
			$this->logger->error('Mitmachen: Mail ' . $args['type'] . ' nach ' . $attempt . ' Versuchen aufgegeben', ['app' => Application::APP_ID]);
			return;
		}
		$this->jobs->add(MailJob::class, $args + ['attempt' => $attempt + 1]);
	}

	/** @param array<string, string> $to */
	private function send(string $kind, array $to, string $subject, string $body): bool {
		try {
			$message = $this->mailer->createMessage();
			$message->setFrom([Util::getDefaultEmailAddress('no-reply') => $this->organisation->name()]);
			$message->setTo($to);
			$message->setSubject($subject);
			$message->setPlainBody($body);
			$failed = $this->mailer->send($message);
			if ($failed !== []) {
				$this->logger->warning('Mitmachen: Mail ' . $kind . ': ' . count($failed) . ' Empfänger abgelehnt', ['app' => Application::APP_ID]);
				return false;
			}
			$this->logger->info('Mitmachen: Mail ' . $kind . ': vom Mailserver angenommen', ['app' => Application::APP_ID]);
			return true;
		} catch (\Throwable $e) {
			$this->logger->error('Mitmachen: Mail ' . $kind . ': Versand gescheitert: ' . self::redact($e->getMessage()), ['app' => Application::APP_ID]);
			return false;
		}
	}

	/** Entfernt E-Mail-Adressen aus einem Text fürs Protokoll und kürzt ihn. */
	public static function redact(string $text): string {
		return mb_substr((string)preg_replace('/[^\s<>"\',;:()\[\]{}]+@[^\s<>"\',;:()\[\]{}]+/u', '…@…', $text), 0, 500);
	}
}
