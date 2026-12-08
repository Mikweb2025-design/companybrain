<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version0001Date20261208100000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		// one row per indexed file (content is shared between users; who may see it is decided by cb_access)
		if (!$schema->hasTable('cb_docs')) {
			$t = $schema->createTable('cb_docs');
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => true, 'default' => '']);
			$t->addColumn('mime', Types::STRING, ['length' => 120, 'notnull' => true, 'default' => '']);
			$t->addColumn('size', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('mtime', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('etag', Types::STRING, ['length' => 64, 'notnull' => true, 'default' => '']);
			$t->addColumn('owner', Types::STRING, ['length' => 64, 'notnull' => true, 'default' => '']);
			$t->addColumn('hash', Types::STRING, ['length' => 40, 'notnull' => true, 'default' => '']);
			$t->addColumn('len', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('top', Types::STRING, ['length' => 400, 'notnull' => true, 'default' => '']);
			$t->addColumn('indexed_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->setPrimaryKey(['file_id']);
			$t->addIndex(['hash'], 'cb_docs_hash');
		}
		if (!$schema->hasTable('cb_access')) {
			$t = $schema->createTable('cb_access');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('uid', Types::STRING, ['length' => 64, 'notnull' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('folder', Types::STRING, ['length' => 190, 'notnull' => true, 'default' => '']);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['uid', 'file_id'], 'cb_access_uid_file');
			$t->addIndex(['file_id'], 'cb_access_file');
		}
		if (!$schema->hasTable('cb_terms')) {
			$t = $schema->createTable('cb_terms');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('term', Types::STRING, ['length' => 40, 'notnull' => true]);
			$t->addColumn('tf', Types::INTEGER, ['notnull' => true, 'default' => 1]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['term', 'file_id'], 'cb_terms_term');
			$t->addIndex(['file_id'], 'cb_terms_file');
		}
		if (!$schema->hasTable('cb_text')) {
			$t = $schema->createTable('cb_text');
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('body', Types::TEXT, ['notnull' => false, 'length' => 16777215]);
			$t->setPrimaryKey(['file_id']);
		}
		if (!$schema->hasTable('cb_facts')) {
			$t = $schema->createTable('cb_facts');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
			$t->addColumn('file_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('kind', Types::STRING, ['length' => 10, 'notnull' => true]);
			$t->addColumn('label', Types::STRING, ['length' => 100, 'notnull' => true, 'default' => '']);
			$t->addColumn('unit', Types::STRING, ['length' => 8, 'notnull' => true, 'default' => '']);
			$t->addColumn('value', Types::FLOAT, ['notnull' => false]);
			$t->addColumn('fdate', Types::STRING, ['length' => 10, 'notnull' => false]);
			$t->addColumn('body', Types::STRING, ['length' => 640, 'notnull' => true, 'default' => '']);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['file_id'], 'cb_facts_file');
			$t->addIndex(['kind', 'fdate'], 'cb_facts_kind');
		}
		return $schema;
	}
}
