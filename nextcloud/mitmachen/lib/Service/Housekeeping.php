<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\AskMapper;
use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\EventMapper;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\ItemMapper;
use OCA\Mitmachen\Db\Signup;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

/**
 * Was die App von selbst erledigt:
 *
 *  - Erinnern: Zwei Tage vor dem Termin bekommt eine E-Mail, wer zugesagt und
 *    eine E-Mail-Adresse mit Einwilligung angegeben hat.
 *  - Aufräumen: 30 Tage nach einer Veranstaltung werden Namen, Kontakte und
 *    Nachrichten der Zusagen gelöscht, ebenso die Anfragen mit ihren
 *    Rückmeldungen. Die Mengen bleiben für die Planung im nächsten Jahr.
 */
class Housekeeping {
	use TTransactional;

	/** So lange vor dem Termin wird erinnert */
	public const REMIND_BEFORE = 2 * 86400;
	/** Wer erst kurz vorher zugesagt hat, hat gerade die Bestätigung bekommen */
	public const REMIND_MIN_AGE = 86400;
	/** So lange nach dem Ende bleiben Namen und Kontakte */
	public const KEEP_DAYS = 30;

	public function __construct(
		private IDBConnection $db,
		private EventMapper $events,
		private ItemMapper $items,
		private SignupMapper $signups,
		private AskMapper $asks,
		private Mails $mails,
		private ITimeFactory $time,
	) {
	}

	/**
	 * Ist für diese Zusage jetzt die Erinnerung fällig? Reine Funktion.
	 * Bei Posten mit Zeitfenster zählt dessen Beginn, sonst der der Veranstaltung.
	 */
	public static function reminderDue(Signup $signup, Item $item, Event $event, int $now): bool {
		$start = $item->getSlotStartsAt() ?? $event->getStartsAt();
		return $signup->getRemindedAt() === null
			&& $signup->email() !== null
			&& $item->getKind() !== 'team'
			&& $event->getExternalUrl() === null
			&& $start > $now
			&& $start - $now <= self::REMIND_BEFORE
			&& $now - $signup->getCreatedAt() >= self::REMIND_MIN_AGE;
	}

	/**
	 * Verschickt die fälligen Erinnerungen.
	 *
	 * @param bool $dry nur zählen, nichts verschicken
	 * @return array{0: int, 1: int} verschickt (oder fällig), gescheitert
	 */
	public function remind(?int $now = null, bool $dry = false): array {
		$now ??= $this->time->getTime();
		$sent = $failed = 0;
		$items = $events = [];
		foreach ($this->signups->findUnreminded($now, $now + self::REMIND_BEFORE) as $signup) {
			$item = $items[$signup->getItemId()] ??= $this->items->findById($signup->getItemId());
			$event = $item === null ? null : ($events[$item->getEventId()] ??= $this->events->findById($item->getEventId()));
			if ($item === null || $event === null || !self::reminderDue($signup, $item, $event, $now)) {
				continue;
			}
			if ($dry) {
				$sent++;
				continue;
			}
			if ($this->mails->reminder($signup->getId())) {
				$signup->setRemindedAt($now);
				$this->signups->update($signup);
				$sent++;
			} else {
				// Bleibt offen: Der nächste Lauf versucht es erneut.
				$failed++;
			}
		}
		return [$sent, $failed];
	}

	/**
	 * Löscht 30 Tage nach dem Ende einer Veranstaltung die Namen, Kontakte und
	 * Nachrichten ihrer Zusagen und die Anfragen an bestimmte Personen.
	 *
	 * @param bool $dry nur zählen, nichts löschen
	 * @return array{0: int, 1: int, 2: int} betroffene Veranstaltungen, Zusagen, Anfragen
	 */
	public function cleanup(?int $now = null, bool $dry = false): array {
		$now ??= $this->time->getTime();
		$old = $this->events->findEndedBefore($now - self::KEEP_DAYS * 86400);
		$eventIds = array_map(static fn (Event $e): int => $e->getId(), $old);
		$byEvent = $this->items->findByEvents($eventIds);

		return $this->atomic(function () use ($old, $byEvent, $now, $dry): array {
			$events = $signups = $asks = 0;
			foreach ($old as $event) {
				$itemIds = array_map(static fn (Item $i): int => $i->getId(), $byEvent[$event->getId()] ?? []);
				$s = $dry ? $this->signups->countNamed($itemIds) : $this->signups->anonymizeByItems($itemIds, $now);
				$a = $dry ? $this->asks->countByEvents([$event->getId()]) : $this->asks->deleteByEvents([$event->getId()]);
				if ($s + $a > 0) {
					$events++;
					$signups += $s;
					$asks += $a;
				}
			}
			return [$events, $signups, $asks];
		}, $this->db);
	}
}
