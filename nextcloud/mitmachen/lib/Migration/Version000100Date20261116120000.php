<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Früher: Zwischenspeicher für den Abgleich mit der Mitmach-App auf einem
 * eigenen Server. Seit Version 0.3 lebt die Mitmach-App in der Nextcloud,
 * der Abgleich entfällt. Neue Installationen legen hier nichts mehr an;
 * vorhandene Zwischenspeicher entfernt Version000300.
 */
class Version000100Date20261116120000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}
}
