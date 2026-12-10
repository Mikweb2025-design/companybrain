<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Migration;

use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/** Removing the app removes its tables (document text, terms, facts, visibility rows) and its settings: nothing stays behind in the database. */
class Uninstall implements IRepairStep {
	public function __construct(private IDBConnection $db, private IConfig $config) {
	}

	public function getName(): string {
		return 'Remove Company Brain index tables and settings';
	}

	public function run(IOutput $output): void {
		foreach (['cb_access', 'cb_terms', 'cb_text', 'cb_facts', 'cb_docs'] as $t) {
			if ($this->db->tableExists($t)) {
				$this->db->dropTable($t);
			}
		}
		// forget the executed migrations too, otherwise a later reinstall would find "version already applied" and not recreate the tables
		$qb = $this->db->getQueryBuilder();
		$qb->delete('migrations')->where($qb->expr()->eq('app', $qb->createNamedParameter('companybrain')))->executeStatement();
		$this->config->deleteAppValues('companybrain');
		$this->config->deleteAppFromAllUsers('companybrain');
		$output->info('Company Brain tables and settings removed');
	}
}
