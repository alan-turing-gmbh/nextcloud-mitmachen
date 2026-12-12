<?php

declare(strict_types=1);

namespace OCA\Mitmachen\BackgroundJob;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\Housekeeping;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Täglich: 30 Tage nach einer Veranstaltung Namen, Kontakte und Nachrichten
 * löschen. Ins Protokoll kommen nur Zahlen.
 */
class CleanupJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Housekeeping $housekeeping,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		[$events, $signups, $asks] = $this->housekeeping->cleanup();
		if ($events > 0) {
			$this->logger->info('Mitmachen: Löschlauf: ' . $events . ' Veranstaltungen, ' . $signups . ' Zusagen ohne Namen, ' . $asks . ' Anfragen gelöscht', ['app' => Application::APP_ID]);
		}
	}
}
