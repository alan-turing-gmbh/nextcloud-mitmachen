<?php

declare(strict_types=1);

namespace OCA\Mitmachen\BackgroundJob;

use OCA\Mitmachen\AppInfo\Application;
use OCA\Mitmachen\Service\Housekeeping;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Stündlich: Erinnerungen zwei Tage vor dem Termin verschicken */
class ReminderJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private Housekeeping $housekeeping,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(3600);
	}

	protected function run($argument): void {
		[$sent, $failed] = $this->housekeeping->remind();
		if ($sent + $failed > 0) {
			$this->logger->info('Mitmachen: Erinnerungen verschickt: ' . $sent . ', gescheitert: ' . $failed, ['app' => Application::APP_ID]);
		}
	}
}
