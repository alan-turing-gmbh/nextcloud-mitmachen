<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Db\ItemMapper;
use OCA\Mitmachen\Db\Signup;
use OCA\Mitmachen\Db\SignupMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\IDBConnection;
use OCP\IUserManager;

/**
 * Übernimmt den Export der bisherigen Mitmach-App (Elixir, Gemeinde.Export):
 * Veranstaltungen, Posten und Zusagen samt der Schlüssel für „Meine Zusage“,
 * damit die Links aus alten E-Mails unter der neuen Adresse weiter gelten.
 *
 * Ein zweiter Lauf legt nichts doppelt an: Veranstaltungen erkennt er am
 * Kurznamen, Zusagen am Schlüssel. E-Mails werden dabei nicht verschickt.
 */
class LegacyImport {
	use TTransactional;

	public const FORMAT = 'mitmachen-export-1';

	public function __construct(
		private IDBConnection $db,
		private EventService $events,
		private ItemMapper $items,
		private SignupMapper $signups,
		private IUserManager $users,
	) {
	}

	/**
	 * @return list<array<string, mixed>> die Veranstaltungen des Exports
	 * @throws \InvalidArgumentException
	 */
	public static function parse(string $json): array {
		$data = json_decode($json, true);
		if (!is_array($data) || ($data['format'] ?? null) !== self::FORMAT || !is_array($data['events'] ?? null)) {
			throw new \InvalidArgumentException('Das ist kein Export der bisherigen Mitmach-App (erwartet: Format „' . self::FORMAT . '“).');
		}
		return array_values(array_filter($data['events'], 'is_array'));
	}

	/** „2027-06-04T12:00:00Z“ als Unix-Zeit, null bei leer oder unverständlich */
	public static function time(mixed $iso): ?int {
		if (!is_string($iso) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $iso)) {
			return null;
		}
		try {
			return (new \DateTimeImmutable($iso))->getTimestamp();
		} catch (\Exception) {
			return null;
		}
	}

	/**
	 * @param list<array<string, mixed>> $events aus parse()
	 * @param bool $dry nur zählen, nichts speichern
	 * @return array{events_new: int, events_known: int, signups_new: int, signups_known: int, problems: list<string>}
	 */
	public function run(array $events, bool $dry): array {
		$report = ['events_new' => 0, 'events_known' => 0, 'signups_new' => 0, 'signups_known' => 0, 'problems' => []];
		foreach ($events as $in) {
			$slug = strtolower(trim((string)($in['slug'] ?? '')));
			$itemsIn = array_values(array_filter((array)($in['items'] ?? []), 'is_array'));
			try {
				$this->atomic(function () use ($in, $slug, $itemsIn, $dry, &$report): void {
					$event = $slug === '' ? null : $this->events->bySlug($slug);
					if ($event === null) {
						$event = $this->createEvent($in, $itemsIn, $dry, $report);
						$report['events_new']++;
					} else {
						$report['events_known']++;
					}
					// Zusagen den Posten zuordnen: gleiche Reihenfolge, gleiche Art, gleicher Titel
					$items = $event === null ? [] : $this->events->items($event);
					foreach ($itemsIn as $position => $itemIn) {
						$item = $items[$position] ?? null;
						if ($event !== null && ($item === null || $item->getKind() !== ($itemIn['kind'] ?? null) || $item->getTitle() !== trim((string)($itemIn['title'] ?? '')))) {
							$item = $this->sameItem($items, $itemIn);
						}
						$signupsIn = array_values(array_filter((array)($itemIn['signups'] ?? []), 'is_array'));
						if ($event !== null && $item === null) {
							if ($signupsIn !== []) {
								$report['problems'][] = $slug . ': Der Posten „' . ($itemIn['title'] ?? '?') . '“ fehlt in der Nextcloud, ' . count($signupsIn) . ' Zusagen übersprungen.';
							}
							continue;
						}
						foreach ($signupsIn as $signupIn) {
							$this->importSignup($item, $signupIn, $dry, $report);
						}
					}
				}, $this->db);
			} catch (InvalidInput $e) {
				$report['problems'][] = ($slug === '' ? '(ohne Kurzname)' : $slug) . ': ' . $e->getMessage();
			}
		}
		return $report;
	}

	/**
	 * @param array<string, mixed> $in
	 * @param list<array<string, mixed>> $itemsIn
	 * @param array{problems: list<string>} $report
	 * @throws InvalidInput
	 */
	private function createEvent(array $in, array $itemsIn, bool $dry, array &$report): ?Event {
		$eventIn = [
			'title' => $in['title'] ?? null,
			'slug' => $in['slug'] ?? null,
			'starts_at' => self::time($in['starts_at'] ?? null),
			'ends_at' => self::time($in['ends_at'] ?? null),
			'location' => $in['location'] ?? null,
			'description' => $in['description'] ?? null,
			'phone' => $in['phone'] ?? null,
			'external_url' => $in['external_url'] ?? null,
			'contact_uid' => $this->account($in['contact_email'] ?? null, 'Ansprechperson', (string)($in['slug'] ?? ''), $report),
			'deputy_uid' => $this->account($in['deputy_email'] ?? null, 'Vertretung', (string)($in['slug'] ?? ''), $report),
		];
		$items = array_map(static fn (array $item): array => [
			'kind' => $item['kind'] ?? null,
			'title' => $item['title'] ?? null,
			'hint' => $item['hint'] ?? null,
			'target' => $item['target'] ?? null,
			'unit' => $item['unit'] ?? null,
			'slot_starts_at' => self::time($item['slot_starts_at'] ?? null),
			'slot_ends_at' => self::time($item['slot_ends_at'] ?? null),
			'deadline' => self::time($item['deadline'] ?? null),
		], $itemsIn);

		if (!$dry) {
			return $this->events->create($eventIn, $items);
		}
		// Probe: dieselbe Prüfung wie beim Anlegen
		[, $errors] = EventRules::event($eventIn, static fn (string $slug): bool => false);
		foreach ($items as $i => $item) {
			foreach (EventRules::item($item)[1] as $field => $codes) {
				$errors['items.' . $i . '.' . $field] = $codes;
			}
		}
		if ($errors !== []) {
			throw new InvalidInput($errors);
		}
		return null;
	}

	/**
	 * Das Nextcloud-Konto zur E-Mail-Adresse des bisherigen Teammitglieds.
	 *
	 * @param array{problems: list<string>} $report
	 */
	private function account(mixed $email, string $role, string $slug, array &$report): ?string {
		if (!is_string($email) || trim($email) === '') {
			return null;
		}
		$found = $this->users->getByEmail(trim($email));
		if (count($found) === 1) {
			return $found[0]->getUID();
		}
		// Ohne die Adresse zu nennen: Sie gehört nicht in die Ausgabe.
		$report['problems'][] = $slug . ': Für die ' . $role . ' gibt es ' . ($found === [] ? 'kein' : 'mehr als ein') . ' Nextcloud-Konto mit ihrer E-Mail-Adresse, bleibt leer.';
		return null;
	}

	/**
	 * @param list<Item> $items
	 * @param array<string, mixed> $itemIn
	 */
	private function sameItem(array $items, array $itemIn): ?Item {
		foreach ($items as $item) {
			if ($item->getKind() === ($itemIn['kind'] ?? null)
				&& $item->getTitle() === trim((string)($itemIn['title'] ?? ''))
				&& $item->getSlotStartsAt() === self::time($itemIn['slot_starts_at'] ?? null)) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * @param ?Item $item null in der Probe bei einer neuen Veranstaltung
	 * @param array<string, mixed> $in
	 * @param array{signups_new: int, signups_known: int} $report
	 */
	private function importSignup(?Item $item, array $in, bool $dry, array &$report): void {
		$token = is_string($in['cancel_token'] ?? null) && $in['cancel_token'] !== '' ? $in['cancel_token'] : null;
		// Vor dem ersten Schreiben festhalten, ob der Posten schon Zusagen ohne Schlüssel hatte
		$hadAnonymized = $item !== null && $this->hadAnonymized($item);
		if ($token !== null && $this->signups->findByToken($token) !== null) {
			$report['signups_known']++;
			return;
		}
		// Ohne Schlüssel (Name schon gelöscht) lässt sich eine Zusage nicht wiedererkennen:
		// Sie kommt nur mit, wenn der Posten vor diesem Lauf keine solchen Zusagen hatte.
		if ($token === null && $hadAnonymized) {
			$report['signups_known']++;
			return;
		}
		$report['signups_new']++;
		if ($dry || $item === null) {
			return;
		}
		$text = static fn (mixed $v, int $max): ?string => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;
		$signup = new Signup();
		$signup->setItemId($item->getId());
		$signup->setName($text($in['name'] ?? null, 80));
		$signup->setCount(max(1, (int)($in['count'] ?? 1)));
		$signup->setWhat($text($in['what'] ?? null, 80));
		$signup->setMessage($text($in['message'] ?? null, 1000));
		$contact = $text($in['contact'] ?? null, 120);
		$consent = self::time($in['consent_at'] ?? null);
		// Kontakt nur mit Einwilligung übernehmen
		$signup->setContact($consent === null ? null : $contact);
		$signup->setConsentAt($contact === null ? null : $consent);
		$signup->setCancelToken($token);
		$signup->setByTeam(($in['by_team'] ?? false) === true);
		$signup->setRemindedAt(self::time($in['reminded_at'] ?? null));
		$signup->setAnonymizedAt(self::time($in['anonymized_at'] ?? null));
		$signup->setCreatedAt(self::time($in['created_at'] ?? null) ?? $this->events->now());
		$this->signups->insert($signup);
	}

	/** @var array<int, bool> Posten → hatte vor diesem Lauf Zusagen ohne Schlüssel */
	private array $anonymized = [];

	private function hadAnonymized(Item $item): bool {
		return $this->anonymized[$item->getId()] ??= count(array_filter(
			$this->signups->findByItems([$item->getId()])[$item->getId()],
			static fn (Signup $s): bool => $s->getCancelToken() === null,
		)) > 0;
	}
}
