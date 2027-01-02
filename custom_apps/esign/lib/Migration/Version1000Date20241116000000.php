<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Migration;

use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IMigrationStep;

class Version1000Date20241116000000 implements IMigrationStep {
	public function name(): string {
		return 'Create esign_requests table';
	}

	public function version(): string {
		return '1000Date20241116000000';
	}

	/**
	 * @param IOutput $out
	 * @param Closure $schemaClosure
	 * @param array<string, mixed> $options
	 * @return ISchemaWrapper|null
	 */
	public function description(): string {
		return 'esign_requests-Tabelle anlegen';
	}

	public function preSchemaChange(IOutput $out, \Closure $schemaClosure, array $options): void {
	}

	public function postSchemaChange(IOutput $out, \Closure $schemaClosure, array $options): void {
	}

	public function changeSchema(IOutput $out, \Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('esign_requests')) {
			$table = $schema->createTable('esign_requests');

			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => true,
				'notnull' => true,
				'length' => 20,
			]);
			$table->addColumn('token_hash', Types::STRING, [
				'notnull' => true,
				'length' => 64,
			]);
			$table->addColumn('full_name', Types::STRING, [
				'notnull' => true,
				'length' => 255,
			]);
			$table->addColumn('email', Types::STRING, [
				'notnull' => true,
				'length' => 255,
			]);
			$table->addColumn('iban_enc', Types::TEXT, [
				'notnull' => false,
			]);
			$table->addColumn('purpose', Types::STRING, [
				'notnull' => true,
				'length' => 500,
			]);
			$table->addColumn('amount_cents', Types::INTEGER, [
				'notnull' => false,
			]);
			$table->addColumn('currency', Types::STRING, [
				'notnull' => true,
				'length' => 3,
				'default' => 'eur',
			]);
			$table->addColumn('status', Types::STRING, [
				'notnull' => true,
				'length' => 20,
				'default' => 'pending',
			]);
			$table->addColumn('stripe_customer_id', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
			$table->addColumn('stripe_payment_method_id', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
			$table->addColumn('stripe_mandate_id', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
			$table->addColumn('stripe_last_intent_id', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
			$table->addColumn('signature_enc', Types::TEXT, [
				'notnull' => false,
			]);
			$table->addColumn('signature_meta_enc', Types::TEXT, [
				'notnull' => false,
			]);
			$table->addColumn('ip_address', Types::STRING, [
				'notnull' => false,
				'length' => 45,
			]);
			$table->addColumn('user_agent', Types::STRING, [
				'notnull' => false,
				'length' => 255,
			]);
			$table->addColumn('created_at', Types::INTEGER, [
				'notnull' => true,
				'default' => 0,
			]);
			$table->addColumn('signed_at', Types::INTEGER, [
				'notnull' => false,
			]);

			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['token_hash'], 'idx_esign_token');
			$table->addIndex(['status'], 'idx_esign_status');

			return $schema;
		}

		return null;
	}
}
