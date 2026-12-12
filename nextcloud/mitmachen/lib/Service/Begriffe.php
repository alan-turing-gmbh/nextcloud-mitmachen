<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCP\IL10N;

/**
 * Die Wörter des Dienstplans. Jede Organisation stellt unter Verwaltung → Mitmachen
 * ein, wie ihre Termine heißen, in Einzahl und Mehrzahl: etwa „Gottesdienst“ und
 * „Gottesdienste“, „Probe“ und „Proben“ oder „Schicht“ und „Schichten“. Ohne
 * Einstellung heißen sie „Termin“ und „Termine“.
 *
 * Die Sätze sind so gebaut, dass jedes Wort grammatisch passt: Die Einzahl steht
 * nie hinter einem Artikel oder Adjektiv, die Mehrzahl nur in ihrer Grundform.
 */
class Begriffe {
	/** Schlüssel → Satz; %1$s ist die Einzahl, %2$s die Mehrzahl */
	private const TEXTE = [
		'new' => 'Add %1$s',
		'edit' => 'Edit %1$s',
		'delete' => 'Delete %1$s',
		'added' => '%1$s added.',
		'deleted' => '%1$s deleted.',
		'gone' => '%1$s not found. It may have been deleted.',
		'none' => 'No %2$s have been entered yet.',
		'adminHint' => 'Everyone with an account can see the duty roster and take open duties. Managing it means: adding %2$s, entering other people, and keeping the list of people without an account.',
	];

	public function __construct(
		private IL10N $l,
		private Organisation $organisation,
	) {
	}

	/** Die Einzahl, wie eingestellt; sonst „Termin“ */
	public function one(): string {
		$one = $this->organisation->storedTermOne();
		return $one !== '' ? $one : $this->l->t('Appointment');
	}

	/** Die Mehrzahl, wie eingestellt; sonst „Termine“ */
	public function many(): string {
		$many = $this->organisation->storedTermMany();
		return $many !== '' ? $many : $this->l->t('Appointments');
	}

	/** Ein Satz mit den Wörtern der Organisation */
	public function t(string $key): string {
		return $this->l->t(self::TEXTE[$key], [$this->one(), $this->many()]);
	}

	/** Zeigt der Dienstplan eine Farbmarkierung je Termin? */
	public function colours(): bool {
		return $this->organisation->colours();
	}

	/** @return list<string> alle Schlüssel, für die Tests */
	public static function keys(): array {
		return array_keys(self::TEXTE);
	}

	/** Der englische Satz zu einem Schlüssel, für die Tests */
	public static function source(string $key): string {
		return self::TEXTE[$key];
	}
}
