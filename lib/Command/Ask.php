<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Command;

use OCA\CompanyBrain\Service\Search;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Ask extends Command {
	public function __construct(private Search $search, private IUserManager $users) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('companybrain:ask')->setDescription('Ask Company Brain a question as a user (shows what that user would see)')
			->addArgument('user', InputArgument::REQUIRED)->addArgument('question', InputArgument::REQUIRED);
	}

	protected function execute(InputInterface $in, OutputInterface $out): int {
		if (!$this->users->userExists((string)$in->getArgument('user'))) {
			$out->writeln('<error>unknown user</error>');
			return 1;
		}
		$r = $this->search->ask((string)$in->getArgument('user'), (string)$in->getArgument('question'));
		$out->writeln('terms: ' . implode(', ', $r['terms']));
		foreach ($r['answer'] as $a) {
			$out->writeln('[' . $a['n'] . '] ' . html_entity_decode(strip_tags($a['html'])));
		}
		foreach ($r['sources'] as $s) {
			$out->writeln(sprintf('  #%d %s  (%s, %s)  score %s', $s['n'], $s['name'], $s['path'] ?: '/', $s['ownerName'], $s['score']));
		}
		foreach ($r['experts'] as $e) {
			$out->writeln(sprintf('  expert: %s %d%% (%d docs)', $e['name'], $e['share'] * 100, $e['docs']));
		}
		foreach ($r['people'] as $p) {
			$out->writeln(sprintf('  person: %s%s%s', $p['name'], $p['role'] !== '' ? ' (' . $p['role'] . ')' : '', $p['uid'] ? ' [user ' . $p['uid'] . ']' : ''));
		}
		foreach ($r['decisions'] as $d) {
			$out->writeln('  decision ' . $d['date'] . ': ' . html_entity_decode(strip_tags($d['html'])));
		}
		return 0;
	}
}
