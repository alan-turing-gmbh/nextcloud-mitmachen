<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Command;

use OCA\Mitmachen\Service\Housekeeping;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ mitmachen:lauf erinnern|aufraeumen – die beiden Hintergrundläufe von
 * Hand starten. Sonst laufen sie von selbst über den Cron der Nextcloud.
 */
class Housekeep extends Command {
	public function __construct(
		private Housekeeping $housekeeping,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mitmachen:lauf')
			->setDescription('Startet einen Hintergrundlauf von Hand: „erinnern“ (E-Mails zwei Tage vorher) oder „aufraeumen“ (Namen 30 Tage danach löschen)')
			->addArgument('lauf', InputArgument::REQUIRED, 'erinnern oder aufraeumen')
			->addOption('probe', null, InputOption::VALUE_NONE, 'nur zählen, nichts verschicken und nichts löschen');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$probe = (bool)$input->getOption('probe');
		switch ((string)$input->getArgument('lauf')) {
			case 'erinnern':
				[$sent, $failed] = $this->housekeeping->remind(null, $probe);
				$output->writeln($probe
					? 'Probe, nichts verschickt. Fällig wären: ' . $sent
					: 'Erinnerungen verschickt: ' . $sent . ($failed > 0 ? ', gescheitert: ' . $failed : ''));
				return $failed > 0 ? 1 : 0;
			case 'aufraeumen':
				[$events, $signups, $asks] = $this->housekeeping->cleanup(null, $probe);
				$output->writeln(($probe ? 'Probe, nichts gelöscht. Betroffen wären: ' : 'Gelöscht: ')
					. $events . ' Veranstaltungen, Namen und Kontakte von ' . $signups . ' Zusagen, ' . $asks . ' Anfragen');
				return 0;
			default:
				$output->writeln('<error>Bitte „erinnern“ oder „aufraeumen“ angeben.</error>');
				return 1;
		}
	}
}
