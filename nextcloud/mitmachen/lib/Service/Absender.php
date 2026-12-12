<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Service;

/**
 * Wer unter den E-Mails steht: der Name der Organisation (Absender und Fußzeile)
 * und der Gruß unter „Herzliche Grüße“. Kommt aus {@see Organisation}.
 */
final class Absender {
	public function __construct(
		public readonly string $name,
		public readonly string $gruss,
	) {
	}
}
