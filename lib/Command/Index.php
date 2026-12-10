<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Command;

use OCA\CompanyBrain\Service\Indexer;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Index extends Command {
	public function __construct(private Indexer $indexer, private IUserManager $users) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('companybrain:index')->setDescription('Index the files of one user (and enable Company Brain for them) or of all active users')
			->addArgument('user', InputArgument::OPTIONAL, 'user id (default: every user who opened the app)');
	}

	protected function execute(InputInterface $in, OutputInterface $out): int {
		$u = $in->getArgument('user');
		$users = $u ? [(string)$u] : $this->indexer->activeUsers();
		foreach ($users as $uid) {
			if (!$this->users->userExists($uid)) {
				$out->writeln('<error>unknown user: ' . $uid . '</error>');
				continue;
			}
			$this->indexer->activate($uid);
			$r = $this->indexer->indexUser($uid, 1800.0);
			$out->writeln(sprintf('%s: %d files, %d indexed (%d new) in %ss%s', $uid, $r['files'], $r['indexed'], $r['new'], $r['seconds'], $r['truncated'] ? ' — time budget reached, run again' : ''));
		}
		return 0;
	}
}
