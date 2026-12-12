<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

use OCP\ISession;

/**
 * Eine Meldung für die nächste Seite, zum Beispiel „Eingetragen: Technik“.
 * Die Seiten kommen ohne JavaScript aus: Nach dem Absenden eines Formulars
 * leitet die App weiter und zeigt die Meldung dort einmal an.
 */
class Flash {
	private const KEY = 'mitmachen.meldung';

	public function __construct(
		private ISession $session,
	) {
	}

	/** @param array<string, int|string> $undo Felder für den Knopf „Rückgängig“ */
	public function ok(string $text, array $undo = []): void {
		$this->session->set(self::KEY, json_encode(['type' => 'ok', 'text' => $text, 'undo' => $undo]));
	}

	public function error(string $text): void {
		$this->session->set(self::KEY, json_encode(['type' => 'error', 'text' => $text, 'undo' => []]));
	}

	/** @return array{type: string, text: string, undo: array<string, int|string>}|null */
	public function take(): ?array {
		$raw = $this->session->get(self::KEY);
		if (!is_string($raw)) {
			return null;
		}
		$this->session->remove(self::KEY);
		$data = json_decode($raw, true);
		return is_array($data) && isset($data['type'], $data['text']) ? $data + ['undo' => []] : null;
	}
}
