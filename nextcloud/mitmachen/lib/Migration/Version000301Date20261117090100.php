<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tabellen der Mitmach-App: Veranstaltungen, ihre Posten (Teilnehmen,
 * Mitbringen, Helfen, Im Team mitmachen) und die Zusagen dazu.
 * Zeiten als Unix-Zeit in Sekunden.
 */
class Version000301Date20261117090100 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('mitmachen_events')) {
			$table = $schema->createTable('mitmachen_events');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			// Kurzname für die Adresse: …/v/ortsfest-2027
			$table->addColumn('slug', Types::STRING, ['notnull' => true, 'length' => 60]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('starts_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('ends_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('location', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('phone', Types::STRING, ['notnull' => false, 'length' => 50]);
			// Nur für Anmeldungen mit Adresse, Geburtsdatum oder Bezahlung: dann zeigt die Seite nur diesen Link.
			$table->addColumn('external_url', Types::STRING, ['notnull' => false, 'length' => 500]);
			// Ansprechperson und Vertretung: Nextcloud-Konten, bekommen eine E-Mail bei jeder Zusage und Absage
			$table->addColumn('contact_uid', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('deputy_uid', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['slug'], 'mitmachen_va_slug');
			$table->addIndex(['ends_at'], 'mitmachen_va_ende');
			$table->addIndex(['starts_at'], 'mitmachen_va_beginn');
			$changed = true;
		}

		if (!$schema->hasTable('mitmachen_items')) {
			$table = $schema->createTable('mitmachen_items');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('event_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			// attend | bring | help | team
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('hint', Types::TEXT, ['notnull' => false]);
			// Zielmenge; leer heißt „so viele wie möglich“
			$table->addColumn('target', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('unit', Types::STRING, ['notnull' => false, 'length' => 50]);
			$table->addColumn('slot_starts_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('slot_ends_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('deadline', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('position', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['event_id'], 'mitmachen_po_va');
			$changed = true;
		}

		if (!$schema->hasTable('mitmachen_signups')) {
			$table = $schema->createTable('mitmachen_signups');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('item_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			// Name, Kontakt und Nachricht werden 30 Tage nach der Veranstaltung gelöscht.
			$table->addColumn('name', Types::STRING, ['notnull' => false, 'length' => 80]);
			$table->addColumn('count', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$table->addColumn('what', Types::STRING, ['notnull' => false, 'length' => 80]);
			$table->addColumn('message', Types::TEXT, ['notnull' => false]);
			$table->addColumn('contact', Types::STRING, ['notnull' => false, 'length' => 120]);
			// Zeitpunkt der Einwilligung, den Kontakt zu speichern
			$table->addColumn('consent_at', Types::BIGINT, ['notnull' => false]);
			// Schlüssel im Link „Meine Zusage“ (ansehen, zurücknehmen, Kontakt löschen)
			$table->addColumn('cancel_token', Types::STRING, ['notnull' => false, 'length' => 32]);
			// Vom Team eingetragen (nach Anruf, Zettel, Gespräch)
			$table->addColumn('by_team', Types::BOOLEAN, ['notnull' => false, 'default' => false]);
			$table->addColumn('reminded_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('anonymized_at', Types::BIGINT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['item_id'], 'mitmachen_zu_posten');
			$table->addUniqueIndex(['cancel_token'], 'mitmachen_zu_schluessel');
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
