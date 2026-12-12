<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Command;

use OCA\Mitmachen\Service\Einlesen;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** occ mitmachen:termine:einlesen – Termine mit ihren Posten aus einer JSON-Datei */
class ImportEvents extends Command {
	use BerichtAusgabe;

	public function __construct(
		private Einlesen $einlesen,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mitmachen:termine:einlesen')
			->setDescription('Liest Termine und ihre Posten aus einer JSON-Datei ein (nur neue Kurznamen)')
			->addArgument('datei', InputArgument::REQUIRED, 'Pfad der Datei, oder „-“ für die Standardeingabe')
			->addOption('probe', null, InputOption::VALUE_NONE, 'nur lesen und berichten, nichts speichern');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$text = $this->lesen((string)$input->getArgument('datei'), $output);
		if ($text === null) {
			return 1;
		}
		return $this->ausgeben($this->einlesen->termine($text, (bool)$input->getOption('probe')), $output);
	}
}
