<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Command;

use OCA\Mitmachen\Service\Einlesen;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** occ mitmachen:alt:einlesen – Export der bisherigen Mitmach-App übernehmen */
class ImportLegacy extends Command {
	use BerichtAusgabe;

	public function __construct(
		private Einlesen $einlesen,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mitmachen:alt:einlesen')
			->setDescription('Übernimmt den Export der bisherigen Mitmach-App: Veranstaltungen, Posten und Zusagen')
			->addArgument('datei', InputArgument::REQUIRED, 'Pfad der Exportdatei, oder „-“ für die Standardeingabe')
			->addOption('probe', null, InputOption::VALUE_NONE, 'nur lesen und berichten, nichts speichern');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$text = $this->lesen((string)$input->getArgument('datei'), $output);
		if ($text === null) {
			return 1;
		}
		return $this->ausgeben($this->einlesen->alt($text, (bool)$input->getOption('probe')), $output);
	}
}
