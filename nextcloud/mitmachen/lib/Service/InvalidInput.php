<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/** Eingaben fehlen oder sind ungültig; $fields enthält die Fehlercodes je Feld. */
class InvalidInput extends \RuntimeException {
	/** @param array<string, list<string>> $fields */
	public function __construct(
		public readonly array $fields,
	) {
		parent::__construct('invalid: ' . implode(', ', array_map(
			static fn (string $field, array $codes): string => $field . '=' . implode('/', $codes),
			array_keys($fields),
			$fields,
		)));
	}
}
