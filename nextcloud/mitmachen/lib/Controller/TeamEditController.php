<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Controller;

use OCA\Mitmachen\Db\Event;
use OCA\Mitmachen\Db\Item;
use OCA\Mitmachen\Service\EventRules;
use OCA\Mitmachen\Service\EventService;
use OCA\Mitmachen\Service\InvalidInput;
use OCA\Mitmachen\Service\Zeit;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UseSession;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;

/**
 * Team-Bereich: Veranstaltungen und ihre Posten anlegen, ändern, kopieren und
 * löschen. Formulare ohne JavaScript; bei Fehlern kommt das Formular mit den
 * Eingaben und den Hinweisen zurück.
 */
class TeamEditController extends TeamBase {
	private const EVENT_FIELDS = ['title', 'slug', 'starts_at', 'ends_at', 'location', 'description', 'contact_uid', 'deputy_uid', 'phone', 'external_url'];
	private const ITEM_FIELDS = ['kind', 'title', 'hint', 'target', 'unit', 'slot_starts_at', 'slot_ends_at', 'deadline', 'internal'];

	// ------------------------------------------------------- Veranstaltung

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function newEvent(): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		return $this->eventForm(null, ['contact_uid' => $this->uid()], []);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function createEvent(): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		[$raw, $in, $errors] = $this->eventInput(null);
		if ($errors === []) {
			try {
				$event = $this->events->create($in, []);
				$this->flash->ok($this->l->t('Created: %s. Now add what is needed: who comes, who brings something, who helps.', [$event->getTitle()]));
				return $this->toEvent($event->getId());
			} catch (InvalidInput $e) {
				$errors = $e->fields;
			}
		}
		return $this->eventForm(null, $raw, $errors);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function editEvent(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		return $this->eventForm($event, [
			'title' => $event->getTitle(),
			'slug' => $event->getSlug(),
			'starts_at' => Zeit::localInput($event->getStartsAt()),
			'ends_at' => Zeit::localInput($event->getEndsAt()),
			'location' => (string)$event->getLocation(),
			'description' => (string)$event->getDescription(),
			'contact_uid' => (string)$event->getContactUid(),
			'deputy_uid' => (string)$event->getDeputyUid(),
			'phone' => (string)$event->getPhone(),
			'external_url' => (string)$event->getExternalUrl(),
		], []);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function updateEvent(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		[$raw, $in, $errors] = $this->eventInput($event);
		if ($errors === []) {
			try {
				$this->events->update($event, $in);
				$this->flash->ok($this->l->t('Saved.'));
				return $this->toEvent($id);
			} catch (InvalidInput $e) {
				$errors = $e->fields;
			}
		}
		return $this->eventForm($event, $raw, $errors);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function deleteEvent(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$signups = $this->events->delete($event);
		$this->flash->ok($this->l->t('Deleted: %s.', [$event->getTitle()])
			. ($signups > 0 ? ' ' . $this->l->n('%n sign-up was deleted with it.', '%n sign-ups were deleted with it.', $signups) : ''));
		return $this->toIndex();
	}

	// ------------------------------------------------------------ Kopieren

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function copyForm(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		$day = EventService::nextYear($event);
		return $this->copyPage($event, ['start_date' => $day, 'slug' => EventService::slugWithYear($event->getSlug(), $day)], []);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function copy(int $id, string $start_date = '', string $slug = ''): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		try {
			$copy = $this->events->copy($event, $start_date, $slug);
			$this->flash->ok($this->l->t('Copied. This is the new event; it has no sign-ups yet.'));
			return $this->toEvent($copy->getId());
		} catch (InvalidInput $e) {
			return $this->copyPage($event, ['start_date' => $start_date, 'slug' => $slug], $e->fields);
		}
	}

	// -------------------------------------------------------------- Posten

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function newItem(int $id, string $art = ''): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		return $this->itemForm($event, null, ['kind' => in_array($art, Item::KINDS, true) ? $art : 'help'], []);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function createItem(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$event = $this->events->byId($id);
		if ($event === null) {
			return $this->notFound();
		}
		[$raw, $in, $errors] = $this->itemInput();
		if ($errors === []) {
			try {
				$item = $this->events->addItem($event, $in);
				$this->flash->ok($this->l->t('Added: %s.', [$item->getTitle()]));
				return $this->toEvent($id, 'posten-' . $item->getId());
			} catch (InvalidInput $e) {
				$errors = $e->fields;
			}
		}
		return $this->itemForm($event, null, $raw, $errors);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UseSession]
	public function editItem(int $id): TemplateResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$item = $this->events->item($id);
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($item === null || $event === null) {
			return $this->notFound();
		}
		return $this->itemForm($event, $item, [
			'kind' => $item->getKind(),
			'title' => $item->getTitle(),
			'hint' => (string)$item->getHint(),
			'target' => (string)$item->getTarget(),
			'unit' => $item->getKind() === 'bring' ? (string)$item->getUnit() : '',
			'slot_starts_at' => Zeit::localInput($item->getSlotStartsAt()),
			'slot_ends_at' => Zeit::localInput($item->getSlotEndsAt()),
			'deadline' => Zeit::localInput($item->getDeadline()),
			'internal' => $item->isInternal() ? '1' : '',
		], []);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function updateItem(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$item = $this->events->item($id);
		$event = $item === null ? null : $this->events->byId($item->getEventId());
		if ($item === null || $event === null) {
			return $this->notFound();
		}
		[$raw, $in, $errors] = $this->itemInput();
		if ($errors === []) {
			try {
				$this->events->updateItem($item, $in);
				$this->flash->ok($this->l->t('Saved.'));
				return $this->toEvent($event->getId(), 'posten-' . $item->getId());
			} catch (InvalidInput $e) {
				$errors = $e->fields;
			}
		}
		return $this->itemForm($event, $item, $raw, $errors);
	}

	#[NoAdminRequired]
	#[UseSession]
	public function deleteItem(int $id): TemplateResponse|RedirectResponse {
		if (!$this->allowed()) {
			return $this->forbidden();
		}
		$item = $this->events->item($id);
		if ($item === null) {
			return $this->notFound();
		}
		$signups = $this->events->deleteItem($item);
		$this->flash->ok($this->l->t('Deleted: %s.', [$item->getTitle()])
			. ($signups > 0 ? ' ' . $this->l->n('%n sign-up was deleted with it.', '%n sign-ups were deleted with it.', $signups) : ''));
		return $this->toEvent($item->getEventId());
	}

	// ------------------------------------------------------------ Eingaben

	/**
	 * Liest das Formular der Veranstaltung.
	 *
	 * @return array{0: array<string, string>, 1: array<string, mixed>, 2: array<string, list<string>>} Eingaben wie getippt, Werte für die Prüfung, Fehler
	 */
	private function eventInput(?Event $event): array {
		$raw = $this->raw(self::EVENT_FIELDS);
		[$in, $timeErrors] = $this->withTimes($raw, ['starts_at', 'ends_at']);
		// Als Ansprechperson und Vertretung nur Konten annehmen, die zur Auswahl stehen
		$allowed = $this->contacts($event);
		foreach (['contact_uid', 'deputy_uid'] as $field) {
			if ($raw[$field] !== '' && !isset($allowed[$raw[$field]])) {
				$in[$field] = null;
			}
		}
		[, $errors] = EventRules::event($in, fn (string $slug): bool => $this->events->slugTaken($slug, $event?->getId()));
		return [$raw, $in, $timeErrors + $errors];
	}

	/** @return array{0: array<string, string>, 1: array<string, mixed>, 2: array<string, list<string>>} */
	private function itemInput(): array {
		$raw = $this->raw(self::ITEM_FIELDS);
		[$in, $timeErrors] = $this->withTimes($raw, ['slot_starts_at', 'slot_ends_at', 'deadline']);
		[, $errors] = EventRules::item($in);
		return [$raw, $in, $timeErrors + $errors];
	}

	/**
	 * @param list<string> $fields
	 * @return array<string, string>
	 */
	private function raw(array $fields): array {
		$raw = [];
		foreach ($fields as $field) {
			$value = $this->request->getParam($field, '');
			$raw[$field] = is_scalar($value) ? trim((string)$value) : '';
		}
		return $raw;
	}

	/**
	 * Rechnet die Zeitfelder („2027-06-04T14:00“, Ortszeit) um.
	 *
	 * @param array<string, string> $raw
	 * @param list<string> $timeFields
	 * @return array{0: array<string, mixed>, 1: array<string, list<string>>}
	 */
	private function withTimes(array $raw, array $timeFields): array {
		$in = $raw;
		$errors = [];
		foreach ($timeFields as $field) {
			$in[$field] = Zeit::parseLocal($raw[$field]);
			if ($raw[$field] !== '' && $in[$field] === null) {
				$errors[$field] = ['date'];
			}
		}
		return [$in, $errors];
	}

	// -------------------------------------------------------------- Seiten

	/**
	 * Wer Ansprechperson oder Vertretung sein kann: das Team, dazu wer es
	 * bei dieser Veranstaltung schon ist.
	 *
	 * @return array<string, string> Konto → Name
	 */
	private function contacts(?Event $event): array {
		$contacts = $this->team->members();
		foreach ([$this->uid(), $event?->getContactUid(), $event?->getDeputyUid()] as $uid) {
			if ($uid !== null && $uid !== '' && !isset($contacts[$uid]) && $this->users->userExists($uid)) {
				$contacts[$uid] = (string)$this->displayName($uid);
			}
		}
		asort($contacts, SORT_NATURAL | SORT_FLAG_CASE);
		return $contacts;
	}

	/**
	 * @param array<string, string> $values
	 * @param array<string, list<string>> $errors
	 */
	private function eventForm(?Event $event, array $values, array $errors): TemplateResponse {
		return $this->page('team-formular', $event === null ? $this->l->t('New event') : $this->l->t('Edit event'), [
			'event' => $event,
			'values' => $values + array_fill_keys(self::EVENT_FIELDS, ''),
			'errors' => $this->errorTexts($errors),
			'contacts' => $this->contacts($event),
			'publicBase' => $this->urls->getAbsoluteURL($this->urls->linkToRoute('mitmachen.oeffentlich.start')) . 'v/',
			'signups' => $event === null ? 0 : $this->signupCount($event),
		], $errors === [] ? Http::STATUS_OK : Http::STATUS_UNPROCESSABLE_ENTITY);
	}

	/**
	 * @param array<string, string> $values
	 * @param array<string, list<string>> $errors
	 */
	private function itemForm(Event $event, ?Item $item, array $values, array $errors): TemplateResponse {
		$signups = $item === null ? 0 : count($this->events->signupsByItem([$item->getId()])[$item->getId()]);
		return $this->page('team-posten', $item === null ? $this->l->t('Add item') : $this->l->t('Edit item'), [
			'event' => $event,
			'item' => $item,
			'values' => $values + array_fill_keys(self::ITEM_FIELDS, ''),
			'errors' => $this->errorTexts($errors),
			'signups' => $signups,
		], $errors === [] ? Http::STATUS_OK : Http::STATUS_UNPROCESSABLE_ENTITY);
	}

	/**
	 * @param array<string, string> $values
	 * @param array<string, list<string>> $errors
	 */
	private function copyPage(Event $event, array $values, array $errors): TemplateResponse {
		return $this->page('team-kopieren', $this->l->t('Copy for next year'), [
			'event' => $event,
			'values' => $values,
			'errors' => $this->errorTexts($errors),
		], $errors === [] ? Http::STATUS_OK : Http::STATUS_UNPROCESSABLE_ENTITY);
	}

	private function signupCount(Event $event): int {
		return array_sum(array_map(static fn (array $pair): int => $pair[1]['signups'], $this->events->withStatus($event)));
	}
}
