<?php

declare(strict_types=1);

namespace OCA\Mitmachen\Migration;

use Closure;
use OCA\Mitmachen\Db\AssignmentMapper;
use OCA\Mitmachen\Db\DutyMapper;
use OCA\Mitmachen\Db\PersonMapper;
use OCA\Mitmachen\Db\AppointmentMapper;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tabellen für den Dienstplan der Termine:
 * Termine, Dienste (Technik, Kasse …), Personen ohne Nextcloud-Konto
 * und die Einträge, wer welchen Dienst übernimmt.
 */
class Version000200Date20261116190000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable(AppointmentMapper::TABLE)) {
			$table = $schema->createTable(AppointmentMapper::TABLE);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			// Tag und Uhrzeit in Ortszeit: „2027-01-10“ und „10:00“
			$table->addColumn('date_key', Types::STRING, ['notnull' => true, 'length' => 10]);
			$table->addColumn('time_key', Types::STRING, ['notnull' => false, 'length' => 5]);
			// Titel, Besonderheiten, Farbmarkierung
			$table->addColumn('title', Types::STRING, ['notnull' => false, 'length' => 300]);
			$table->addColumn('notes', Types::STRING, ['notnull' => false, 'length' => 500]);
			$table->addColumn('color', Types::STRING, ['notnull' => false, 'length' => 20]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['date_key', 'time_key'], 'mitmachen_tm_tag');
		}

		if (!$schema->hasTable(DutyMapper::TABLE)) {
			$table = $schema->createTable(DutyMapper::TABLE);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 100]);
			$table->addColumn('sort_order', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			// Nextcloud-Gruppe, deren Mitglieder den Dienst übernehmen dürfen. Leer: alle.
			$table->addColumn('group_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->setPrimaryKey(['id']);
		}

		if (!$schema->hasTable(PersonMapper::TABLE)) {
			$table = $schema->createTable(PersonMapper::TABLE);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 200]);
			// Geheimer Teil des persönlichen Links
			$table->addColumn('token', Types::STRING, ['notnull' => true, 'length' => 64]);
			// Dienste mit Einschränkung, die diese Person übernehmen darf (JSON-Liste von Nummern)
			$table->addColumn('allowed', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['token'], 'mitmachen_ps_token');
		}

		if (!$schema->hasTable(AssignmentMapper::TABLE)) {
			$table = $schema->createTable(AssignmentMapper::TABLE);
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('appointment_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('duty_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			// Platz 0 ist der erste Eintrag. Weil (Termin, Dienst, Platz) eindeutig ist,
			// können zwei Leute denselben offenen Dienst nicht gleichzeitig übernehmen.
			$table->addColumn('seat', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			// „user“ (Nextcloud-Konto), „person“ (ohne Konto) oder „none“ (Dienst wird nicht gebraucht)
			$table->addColumn('kind', Types::STRING, ['notnull' => true, 'length' => 8]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('person_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('note', Types::STRING, ['notnull' => false, 'length' => 200]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['appointment_id', 'duty_id', 'seat'], 'mitmachen_as_platz');
			$table->addIndex(['user_id'], 'mitmachen_as_user');
			$table->addIndex(['person_id'], 'mitmachen_as_person');
		}

		return $schema;
	}
}
