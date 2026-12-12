<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Migration;

use Closure;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Die Mitmach-App zieht in die Nextcloud. Der Abgleich mit dem eigenen Server
 * entfällt: Zwischenspeicher, Hintergrundaufgabe und Zugangsdaten werden entfernt.
 * Die neuen Tabellen legt Version000301 an (dieselbe Tabelle „mitmachen_events“
 * mit anderem Aufbau, deshalb in zwei Schritten).
 */
class Version000300Date20261117090000 extends SimpleMigrationStep {
	public function __construct(
		private IJobList $jobs,
		private IAppConfig $config,
	) {
	}

	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		// Nur der alte Zwischenspeicher hat die Spalte „missing_count“.
		if (!$schema->hasTable('mitmachen_events') || !$schema->getTable('mitmachen_events')->hasColumn('missing_count')) {
			return null;
		}
		$schema->dropTable('mitmachen_events');
		return $schema;
	}

	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->jobs->remove('OCA\Mitmachen\BackgroundJob\SyncJob');
		foreach (['url', 'auth_user', 'auth_password', 'last_sync', 'last_error', 'last_error_at'] as $key) {
			$this->config->deleteKey('mitmachen', $key);
		}
	}
}
