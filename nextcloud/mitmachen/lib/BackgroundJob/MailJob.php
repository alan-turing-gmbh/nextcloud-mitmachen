<?php

declare(strict_types=1);

namespace OCA\Mitmachen\BackgroundJob;

use OCA\Mitmachen\Service\Mails;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/** Erneuter Versuch für eine E-Mail, deren Versand gescheitert ist */
class MailJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private Mails $mails,
	) {
		parent::__construct($time);
	}

	protected function run($argument): void {
		if (is_array($argument)) {
			$this->mails->retry($argument);
		}
	}
}
