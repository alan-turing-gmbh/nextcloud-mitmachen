<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCA\Mitmachen\AppInfo\Application;
use OCP\Defaults;
use OCP\IAppConfig;

/**
 * Wer die App betreibt: Name der Organisation, Gruß unter E-Mails und wie die
 * Termine im Dienstplan heißen. Eingestellt unter Verwaltung → Mitmachen. Ohne
 * Einstellung gilt der Name aus Verwaltung → Design.
 */
class Organisation {
	public const KEY_NAME = 'org_name';
	public const KEY_SIGNATURE = 'mail_signature';
	/** Wie ein Termin im Dienstplan heißt, zum Beispiel „Gottesdienst“ oder „Probe“ */
	public const KEY_TERM_ONE = 'roster_term_one';
	/** Die Mehrzahl dazu, zum Beispiel „Gottesdienste“ oder „Proben“ */
	public const KEY_TERM_MANY = 'roster_term_many';
	/** Farbmarkierung je Termin zeigen, etwa für liturgische Farben */
	public const KEY_COLOURS = 'roster_colours';
	public const MAX_LENGTH = 120;
	public const MAX_TERM = 40;
	/** Violett, wenn die Farbe aus Verwaltung → Design zu hell für weiße Schrift ist */
	public const DEFAULT_COLOUR = '#3b2364';

	public function __construct(
		private IAppConfig $config,
		private Defaults $defaults,
	) {
	}

	/** Der Name, wie er überall erscheint */
	public function name(): string {
		$name = $this->storedName();
		return $name !== '' ? $name : $this->defaults->getName();
	}

	/** Der eingestellte Name; leer, wenn nichts eingestellt ist */
	public function storedName(): string {
		return trim($this->config->getValueString(Application::APP_ID, self::KEY_NAME, ''));
	}

	/** Steht unter „Herzliche Grüße“; ohne Einstellung der Name */
	public function signature(): string {
		$signature = $this->storedSignature();
		return $signature !== '' ? $signature : $this->name();
	}

	public function storedSignature(): string {
		return trim($this->config->getValueString(Application::APP_ID, self::KEY_SIGNATURE, ''));
	}

	public function absender(): Absender {
		return new Absender($this->name(), $this->signature());
	}

	/** Wie ein Termin im Dienstplan heißt; leer, wenn nichts eingestellt ist */
	public function storedTermOne(): string {
		return trim($this->config->getValueString(Application::APP_ID, self::KEY_TERM_ONE, ''));
	}

	/** Die Mehrzahl dazu; leer, wenn nichts eingestellt ist */
	public function storedTermMany(): string {
		return trim($this->config->getValueString(Application::APP_ID, self::KEY_TERM_MANY, ''));
	}

	/** Zeigt der Dienstplan eine Farbmarkierung je Termin? */
	public function colours(): bool {
		return $this->config->getValueBool(Application::APP_ID, self::KEY_COLOURS, false);
	}

	/**
	 * Hauptfarbe der öffentlichen Seiten und Kalenderblätter: die Farbe aus
	 * Verwaltung → Design, wenn weiße Schrift darauf gut lesbar ist (Kontrast
	 * mindestens 4,5 : 1), sonst Violett
	 */
	public function colour(): string {
		$colour = strtolower(trim($this->defaults->getColorPrimary()));
		return preg_match('/^#[0-9a-f]{6}$/', $colour) === 1 && self::contrastToWhite($colour) >= 4.5 ? $colour : self::DEFAULT_COLOUR;
	}

	/** Kontrast einer Farbe „#rrggbb“ zu Weiß, nach WCAG */
	public static function contrastToWhite(string $hex): float {
		$light = 0.0;
		foreach ([[1, 0.2126], [3, 0.7152], [5, 0.0722]] as [$at, $weight]) {
			$c = hexdec(substr($hex, $at, 2)) / 255;
			$light += $weight * ($c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
		}
		return 1.05 / ($light + 0.05);
	}

	/** Dieselbe Farbe dunkler, für den Zustand unter dem Mauszeiger */
	public static function darker(string $hex, float $factor = 0.7): string {
		$out = '#';
		foreach ([1, 3, 5] as $at) {
			$out .= sprintf('%02x', (int)round(hexdec(substr($hex, $at, 2)) * $factor));
		}
		return $out;
	}

	public function save(string $name, string $signature): void {
		$this->saveText(self::KEY_NAME, $name, self::MAX_LENGTH);
		$this->saveText(self::KEY_SIGNATURE, $signature, self::MAX_LENGTH);
	}

	/** Wörter und Farbmarkierung des Dienstplans; leere Wörter heißen: Voreinstellung */
	public function saveRoster(string $one, string $many, bool $colours): void {
		$this->saveText(self::KEY_TERM_ONE, $one, self::MAX_TERM);
		$this->saveText(self::KEY_TERM_MANY, $many, self::MAX_TERM);
		if ($colours) {
			$this->config->setValueBool(Application::APP_ID, self::KEY_COLOURS, true);
		} else {
			$this->config->deleteKey(Application::APP_ID, self::KEY_COLOURS);
		}
	}

	private function saveText(string $key, string $value, int $max): void {
		$value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
		if ($value === '') {
			$this->config->deleteKey(Application::APP_ID, $key);
			return;
		}
		$this->config->setValueString(Application::APP_ID, $key, mb_substr($value, 0, $max));
	}
}
