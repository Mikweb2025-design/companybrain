<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Command;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Db;
use OCA\CompanyBrain\Service\Indexer;
use OCP\IConfig;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Removes the index of one user (right to erasure / opt-out) or of everybody. The user is no longer indexed until he opens the app again. */
class Purge extends Command {
	public function __construct(private Db $db, private Indexer $indexer, private IConfig $config) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('companybrain:purge')->setDescription('Delete everything Company Brain stored for one user (or for all users with --all) and stop indexing them')
			->addArgument('user', InputArgument::OPTIONAL, 'user id')->addOption('all', null, InputOption::VALUE_NONE, 'every user');
	}

	protected function execute(InputInterface $in, OutputInterface $out): int {
		if ($in->getOption('all')) {
			foreach (['cb_access', 'cb_terms', 'cb_text', 'cb_facts', 'cb_docs'] as $t) {
				$qb = $this->db->conn()->getQueryBuilder();
				$qb->delete($t)->executeStatement();
			}
			$this->config->setAppValue(Application::APP_ID, 'users', '[]');
			$out->writeln('index of all users deleted');
			return 0;
		}
		$uid = (string)$in->getArgument('user');
		if ($uid === '') {
			$out->writeln('<error>give a user id or --all</error>');
			return 1;
		}
		$this->db->forgetUser($uid);
		$this->config->setAppValue(Application::APP_ID, 'users', json_encode(array_values(array_diff($this->indexer->activeUsers(), [$uid]))));
		$this->config->deleteUserValue($uid, Application::APP_ID, 'last_index');
		$this->config->deleteUserValue($uid, Application::APP_ID, 'dismissed');
		$out->writeln('index of ' . $uid . ' deleted');
		return 0;
	}
}
