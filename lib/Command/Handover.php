<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Command;

use OCA\CompanyBrain\Service\Handover as HandoverService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Handover extends Command {
	public function __construct(private HandoverService $handover, private IUserManager $users) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('companybrain:handover')->setDescription('Write the handover book of a user (e.g. someone who is leaving) into their Files')
			->addArgument('user', InputArgument::REQUIRED)->addOption('lang', null, InputOption::VALUE_REQUIRED, 'it, de or en', 'en')->addOption('to', null, InputOption::VALUE_REQUIRED, 'recipient', '')
			->addOption('print', null, InputOption::VALUE_NONE, 'print instead of saving');
	}

	protected function execute(InputInterface $in, OutputInterface $out): int {
		if (!$this->users->userExists((string)$in->getArgument('user'))) {
			$out->writeln('<error>unknown user</error>');
			return 1;
		}
		$h = $this->handover->build((string)$in->getArgument('user'), (string)$in->getOption('lang'), (string)$in->getOption('to'));
		if ($in->getOption('print')) {
			$out->writeln($h['markdown']);
			return 0;
		}
		$r = $this->handover->save((string)$in->getArgument('user'), $h);
		$out->writeln('written: ' . $r['path']);
		return 0;
	}
}
