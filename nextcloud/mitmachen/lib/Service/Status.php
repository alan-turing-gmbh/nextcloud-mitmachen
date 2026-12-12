<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;

/**
 * Stand eines Postens: wie viel zugesagt ist, ob er noch offen ist und was
 * fehlt. Reine Funktionen, damit Webseite, Widgets, Aushang und E-Mails dasselbe sagen.
 *
 * @psalm-type ItemStatus = array{taken: int, signups: int, remaining: ?int, open: bool, closed_reason: ?string}
 */
final class Status {
	/**
	 * $taken ist die Summe der zugesagten Anzahlen, $signups die Zahl der Zusagen.
	 * closed_reason ist „full“, „deadline“, „past“ oder null.
	 *
	 * @return ItemStatus
	 */
	public static function of(Item $item, Event $event, int $taken, int $signups, int $now): array {
		$remaining = $item->getTarget() !== null ? max($item->getTarget() - $taken, 0) : null;

		$reason = null;
		if ($now > $event->getEndsAt()) {
			$reason = 'past';
		} elseif ($item->getDeadline() !== null && $now > $item->getDeadline()) {
			$reason = 'deadline';
		} elseif ($remaining === 0) {
			$reason = 'full';
		}

		return [
			'taken' => $taken,
			'signups' => $signups,
			'remaining' => $remaining,
			'open' => $reason === null,
			'closed_reason' => $reason,
		];
	}

	/**
	 * Was noch fehlt, als Liste von [Posten, Text]. Teilnehmen zählt nicht als
	 * „fehlt“; Mitbringen ohne Zielmenge und Team-Posten erscheinen, solange sie offen sind.
	 *
	 * @param list<array{0: Item, 1: ItemStatus}> $withStatus
	 * @return list<array{0: Item, 1: string}>
	 */
	public static function missing(array $withStatus): array {
		$missing = [];
		foreach ($withStatus as [$item, $status]) {
			if ($status['open'] && $item->getKind() !== 'attend') {
				$missing[] = [$item, self::missingText($item, $status)];
			}
		}
		return $missing;
	}

	/** @param ItemStatus $status */
	private static function missingText(Item $item, array $status): string {
		if ($item->getKind() === 'help') {
			$slot = Zeit::slot($item->getSlotStartsAt(), $item->getSlotEndsAt());
			$label = $slot === null ? $item->getTitle() : $item->getTitle() . ', ' . $slot;
			return match ($status['remaining']) {
				null => $label,
				1 => $label . ': 1 Person',
				default => $label . ': ' . $status['remaining'] . ' Personen',
			};
		}
		if ($item->getTarget() === null) {
			return $item->getTitle();
		}
		$unit = $item->getUnit();
		$amount = trim($status['remaining'] . ' ' . ($unit ?? ''));
		if ($unit !== null && mb_strtolower($unit) === mb_strtolower($item->getTitle())) {
			return $amount;
		}
		return $item->getTitle() . ': ' . $amount;
	}
}
