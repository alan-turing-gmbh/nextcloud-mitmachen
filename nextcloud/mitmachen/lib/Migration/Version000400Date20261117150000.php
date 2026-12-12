<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Anfragen an bestimmte Personen: Das Team fragt Nextcloud-Konten für eine
 * Veranstaltung an, jede Person meldet zurück, was sie übernimmt.
 * Zusagen merken sich außerdem das Konto, wenn eine angefragte Person einen
 * Posten übernimmt. Posten können „nur für Angefragte“ sein: Sie erscheinen
 * dann nicht auf den öffentlichen Seiten.
 */
class Version000400Date20261117150000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('mitmachen_asks')) {
			$table = $schema->createTable('mitmachen_asks');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('event_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			// Nextcloud-Konto der angefragten Person
			$table->addColumn('uid', Types::STRING, ['notnull' => true, 'length' => 64]);
			// Vorschlag des Teams, zum Beispiel „Kuchen backen?“
			$table->addColumn('hint', Types::STRING, ['notnull' => false, 'length' => 200]);
			// open | yes | no
			$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 8, 'default' => 'open']);
			// Was die Person übernimmt, in ihren Worten
			$table->addColumn('answer', Types::STRING, ['notnull' => false, 'length' => 200]);
			$table->addColumn('answered_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('asked_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['event_id', 'uid'], 'mitmachen_an_wer');
			$table->addIndex(['uid'], 'mitmachen_an_konto');
			$changed = true;
		}

		$signups = $schema->getTable('mitmachen_signups');
		if (!$signups->hasColumn('uid')) {
			// Nur gesetzt, wenn eine angefragte Person mit ihrem Konto zusagt
			$signups->addColumn('uid', Types::STRING, ['notnull' => false, 'length' => 64]);
			$signups->addIndex(['uid'], 'mitmachen_zu_konto');
			$changed = true;
		}

		$items = $schema->getTable('mitmachen_items');
		if (!$items->hasColumn('internal')) {
			// Nur für Angefragte: nicht auf den öffentlichen Seiten, keine Zusage ohne Konto
			$items->addColumn('internal', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
