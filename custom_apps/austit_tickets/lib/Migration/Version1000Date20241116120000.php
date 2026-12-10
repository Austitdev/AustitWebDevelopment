<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitTickets\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\ISimpleMigration;

class Version1000Date20241116120000 implements ISimpleMigration {
	public function name(): string {
		return 'Create austit_tickets tables';
	}

	public function version(): string {
		return '1000Date20241116120000';
	}

	/** @param IOutput $out */
	public function run(IOutput $out, \Closure $schemaClosure, array $options) {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		$changed = false;

		if (!$schema->hasTable('austit_tickets')) {
			$table = $schema->createTable('austit_tickets');

			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'new']);
			$table->addColumn('priority', Types::STRING, ['notnull' => true, 'length' => 10, 'default' => 'normal']);
			$table->addColumn('customer_name', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('customer_email', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('assigned_to', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('created_by', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('created_at', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$table->addColumn('updated_at', Types::INTEGER, ['notnull' => true, 'default' => 0]);

			$table->setPrimaryKey(['id']);
			$table->addIndex('idx_tickets_status', ['status']);
			$table->addIndex('idx_tickets_assigned', ['assigned_to']);
			$changed = true;
		}

		if (!$schema->hasTable('austit_ticket_comments')) {
			$table = $schema->createTable('austit_ticket_comments');

			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 20]);
			$table->addColumn('ticket_id', Types::BIGINT, ['notnull' => true, 'length' => 20]);
			$table->addColumn('author', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('message', Types::TEXT, ['notnull' => true]);
			$table->addColumn('created_at', Types::INTEGER, ['notnull' => true, 'default' => 0]);

			$table->setPrimaryKey(['id']);
			$table->addIndex('idx_comments_ticket', ['ticket_id']);
			$changed = true;
		}

		return $changed ? $schema : null;
	}
}
