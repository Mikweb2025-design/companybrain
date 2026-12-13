<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Command;

use OCA\CompanyBrain\Service\Blackout as BlackoutService;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Prints the Blackout analysis exactly as the given user would see it (only files that user can open). Nothing is written anywhere. */
class Blackout extends Command {
	public function __construct(private BlackoutService $blackout, private IUserManager $users) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('companybrain:blackout')->setDescription('Knowledge-loss simulation ("what if this person leaves?") as a user would see it')
			->addArgument('user', InputArgument::REQUIRED, 'the user whose view is used (only files this user can open are analysed)')
			->addOption('person', null, InputOption::VALUE_REQUIRED, 'person id from the list; without it the list of people is printed')
			->addOption('json', null, InputOption::VALUE_NONE, 'JSON output');
	}

	protected function execute(InputInterface $in, OutputInterface $out): int {
		$uid = (string)$in->getArgument('user');
		if (!$this->users->userExists($uid)) {
			$out->writeln('<error>unknown user</error>');
			return 1;
		}
		if (!$this->blackout->enabled()) {
			$in->getOption('json') ? $out->writeln(json_encode(['enabled' => false])) : $out->writeln('Blackout is switched off by the administrator.');
			return 0;
		}
		$person = $in->getOption('person');
		$r = $person === null || $person === '' ? $this->blackout->people($uid) : $this->blackout->simulate($uid, (string)$person);
		if ($r === null) {
			$out->writeln('<error>not found</error>');
			return 1;
		}
		if ($in->getOption('json')) {
			$out->writeln((string)json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
			return 0;
		}
		if ($person === null || $person === '') {
			$out->writeln(sprintf('%d documents visible to %s%s', $r['totals']['docs'], $uid, $r['truncated'] ? ' (analysis truncated)' : ''));
			foreach ($r['people'] as $p) {
				$out->writeln(sprintf('  %-14s %-24s exposure %3d  docs %3d  topics %3d  exclusive %3d', $p['id'], $p['name'], $p['exposure'], $p['docs'], $p['topics'], $p['exclusive']));
			}
			return 0;
		}
		$s = $r['summary'];
		$out->writeln(sprintf('%s leaves: severity %s, %d documents, %d topics orphaned, %d thin, %d%% of the company knowledge (visible to %s)', $r['person']['name'], $s['severity'], $s['docsAffected'], $s['topicsOrphaned'], $s['topicsThin'], (int)round($s['shareOfCompany'] * 100), $uid));
		foreach ($r['orphaned'] as $t) {
			$out->writeln(sprintf('  ORPHANED %s: %d docs, last %s (%s)', $t['topic'], $t['docs'], $t['lastTouched'], implode(', ', array_column($t['files'], 'name'))));
		}
		foreach ($r['thin'] as $t) {
			$out->writeln(sprintf('  THIN %s: %d docs, only %s remains', $t['topic'], $t['docs'], implode(', ', array_column($t['others'], 'name'))));
		}
		foreach ($r['deadlines'] as $d) {
			$out->writeln(sprintf('  deadline %s: %s (%s)', $d['date'], $d['title'], $d['file']['name']));
		}
		foreach ($r['decisions'] as $d) {
			$out->writeln(sprintf('  decision %s: %s (%s)', $d['date'], mb_substr($d['text'], 0, 120), $d['file']['name']));
		}
		foreach ($r['successors'] as $x) {
			$out->writeln(sprintf('  successor %s: covers %d topics (%d%%)', $x['name'], $x['covers'], (int)round($x['share'] * 100)));
		}
		return 0;
	}
}
