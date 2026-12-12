<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Command;

use OCA\Mitmachen\Service\Einlesen;
use OCA\Mitmachen\Service\RosterImport;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** occ mitmachen:dienstplan:einlesen – einen Dienstplan aus einer Tabelle übernehmen */
class ImportRoster extends Command {
	use BerichtAusgabe;

	public function __construct(
		private Einlesen $einlesen,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('mitmachen:dienstplan:einlesen')
			->setDescription('Liest einen Dienstplan aus einer Markdown-Tabelle ein')
			->addArgument('datei', InputArgument::REQUIRED, 'Pfad der Datei, oder „-“ für die Standardeingabe')
			->addOption('jahr', null, InputOption::VALUE_REQUIRED, 'Jahr der Termine (sonst aus der Überschrift der Datei)')
			->addOption('ersetzen', null, InputOption::VALUE_NONE, 'vorher alle Termine dieses Jahres löschen')
			->addOption('leer', null, InputOption::VALUE_REQUIRED, 'leere Felder sind „offen“ oder „nicht-noetig“', RosterImport::EMPTY_OPEN)
			->addOption('gruppe', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Dienst=Gruppe: Diesen Dienst dürfen nur Mitglieder der Nextcloud-Gruppe übernehmen')
			->addOption('probe', null, InputOption::VALUE_NONE, 'nur lesen und berichten, nichts speichern');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$text = $this->lesen((string)$input->getArgument('datei'), $output);
		if ($text === null) {
			return 1;
		}
		$year = $input->getOption('jahr');
		return $this->ausgeben($this->einlesen->dienstplan(
			$text,
			$year === null ? null : (int)$year,
			(bool)$input->getOption('ersetzen'),
			(string)$input->getOption('leer'),
			array_map('strval', $input->getOption('gruppe')),
			(bool)$input->getOption('probe'),
		), $output);
	}
}
