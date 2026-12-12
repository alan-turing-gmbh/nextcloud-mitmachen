<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Eine Zusage ist nicht möglich:
 *  - not_found: den Posten gibt es nicht
 *  - closed:    voll (full), Frist abgelaufen (deadline), vorbei (past) oder externe Anmeldung (external)
 *  - too_many:  nur noch $remaining frei
 *  - duplicate: das Konto hat diesen Posten schon übernommen
 */
class SignupException extends \RuntimeException {
	public function __construct(
		public readonly string $error,
		public readonly ?string $reason = null,
		public readonly ?int $remaining = null,
	) {
		parent::__construct($error . ($reason !== null ? ': ' . $reason : ''));
	}
}
