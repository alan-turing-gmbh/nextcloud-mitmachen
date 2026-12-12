<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Was beim Einlesen geschah, Zeile für Zeile: für die Kommandozeile und für die
 * Seite Verwaltung → Mitmachen. Enthält keine Namen oder Kontakte, nur Kurznamen,
 * Titel und Zahlen.
 */
final class Bericht {
	public const INFO = 'info';
	public const HINWEIS = 'hinweis';
	public const FEHLER = 'fehler';

	/** @var list<array{0: string, 1: string}> */
	private array $zeilen = [];
	private bool $gescheitert = false;

	public function info(string $text): void {
		$this->zeilen[] = [self::INFO, $text];
	}

	/** Etwas, das übersprungen oder angepasst wurde; der Rest läuft weiter */
	public function hinweis(string $text): void {
		$this->zeilen[] = [self::HINWEIS, $text];
	}

	/** Etwas ging schief; der Lauf gilt als gescheitert */
	public function fehler(string $text): void {
		$this->zeilen[] = [self::FEHLER, $text];
		$this->gescheitert = true;
	}

	public function ok(): bool {
		return !$this->gescheitert;
	}

	/** @return list<array{0: string, 1: string}> [Art, Text] */
	public function zeilen(): array {
		return $this->zeilen;
	}
}
