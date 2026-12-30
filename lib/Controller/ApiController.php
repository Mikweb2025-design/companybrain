<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Controller;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Ai;
use OCA\CompanyBrain\Service\Blackout;
use OCA\CompanyBrain\Service\Briefing;
use OCA\CompanyBrain\Service\Checks;
use OCA\CompanyBrain\Service\CrashCourse;
use OCA\CompanyBrain\Service\Db;
use OCA\CompanyBrain\Service\Galaxy;
use OCA\CompanyBrain\Service\Handover;
use OCA\CompanyBrain\Service\Indexer;
use OCA\CompanyBrain\Service\Memory;
use OCA\CompanyBrain\Service\Ripple;
use OCA\CompanyBrain\Service\Search;
use OCA\CompanyBrain\Service\Settings;
use OCA\CompanyBrain\Service\Storyline;
use OCA\CompanyBrain\Service\LastExit;
use OCA\CompanyBrain\Service\XRay;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class ApiController extends Controller {
	public function __construct(IRequest $request, private IUserSession $session, private Indexer $indexer, private Search $search, private Galaxy $galaxy, private Memory $memory,
		private Checks $checks, private Handover $handover, private Ai $ai, private Db $db, private IConfig $config, private Settings $settings, private LoggerInterface $logger, private Blackout $blackout, private Briefing $briefing, private Storyline $storyline, private Ripple $ripple, private XRay $xray, private CrashCourse $crash, private LastExit $lastExit) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}

	private function err(string $m, int $code = Http::STATUS_BAD_REQUEST): JSONResponse {
		return new JSONResponse(['error' => $m], $code);
	}

	#[NoAdminRequired]
	public function status(): JSONResponse {
		$uid = $this->uid();
		$this->indexer->activate($uid);
		[$n] = $this->search->corpus($uid);
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('cb_access')->where($qb->expr()->eq('uid', $qb->createNamedParameter($uid)));
		$files = (int)($this->db->select($qb)[0]['n'] ?? 0);
		return new JSONResponse(['indexed' => $n, 'known' => $files, 'last' => (int)$this->config->getUserValue($uid, Application::APP_ID, 'last_index', '0'), 'ai' => $this->ai->available()]);
	}

	/** Runs a slice of the indexing (the client repeats the call while "truncated" is true). */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 40, period: 300)]
	public function index(): JSONResponse {
		$uid = $this->uid();
		$this->indexer->activate($uid);
		@set_time_limit(120);
		return new JSONResponse($this->indexer->indexUser($uid, 25.0));
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function ask(string $q = ''): JSONResponse {
		$q = trim(mb_substr($q, 0, 400));
		if ($q === '') {
			return $this->err('empty');
		}
		$r = $this->search->ask($this->uid(), $q);
		$r['ai'] = $this->settings->aiEnabled() && $this->ai->available();
		return new JSONResponse($r);
	}

	/** Phrases an answer with the Nextcloud AI provider from the sources found for $q. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	public function ai(string $q = ''): JSONResponse {
		$uid = $this->uid();
		if (!$this->settings->aiEnabled() || !$this->ai->available()) {
			return $this->err('no AI provider');
		}
		$r = $this->search->ask($uid, trim(mb_substr($q, 0, 400)), 4);
		if ($r['sources'] === []) {
			return $this->err('no sources');
		}
		$src = [];
		foreach ($r['sources'] as $s) {
			$src[] = ['n' => $s['n'], 'name' => $s['name'], 'text' => mb_substr($this->search->body($s['id']), 0, 20000)];
		}
		// use only the best passages of each source, not the whole file
		foreach ($src as $i => $s) {
			$best = \OCA\CompanyBrain\Domain\Snippet::best($s['text'], $r['terms'], 3, 500);
			$src[$i]['text'] = implode("\n…\n", array_map(static fn ($p) => $p['text'], $best));
		}
		try {
			$id = $this->ai->schedule($uid, $this->ai->prompt($q, $src));
		} catch (\Throwable $e) {
			$this->logger->warning('companybrain: AI task could not be scheduled: ' . get_class($e), ['app' => Application::APP_ID]);
			return $this->err('AI task failed', Http::STATUS_INTERNAL_SERVER_ERROR);
		}
		return new JSONResponse(['id' => $id]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function aiResult(int $id): JSONResponse {
		return new JSONResponse($this->ai->result($this->uid(), $id));
	}

	#[NoAdminRequired]
	public function galaxy(): JSONResponse {
		return new JSONResponse($this->galaxy->build($this->uid()));
	}

	#[NoAdminRequired]
	public function decisions(string $q = ''): JSONResponse {
		$uid = $this->uid();
		return new JSONResponse(['decisions' => $this->memory->decisions($uid, trim($q)), 'deadlines' => $this->memory->deadlines($uid, (int)$this->settings->all()['horizon_days'])]);
	}

	/** Meeting briefing for a topic or person: decisions, deadlines, contradictions, who knows and sources, for files the user can open now. */
	#[NoAdminRequired]
	public function briefing(string $q = ''): JSONResponse {
		return new JSONResponse($this->briefing->build($this->uid(), $q));
	}

	/** Topics with enough history for a storyline, from files the user can open now. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function storylineTopics(): JSONResponse {
		return new JSONResponse(['topics' => $this->storyline->topics($this->uid())]);
	}

	/** How the knowledge about a topic evolved. POST keeps the topic out of access logs; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function storyline(string $q = ''): JSONResponse {
		return new JSONResponse($this->storyline->build($this->uid(), $q));
	}

	/** Writes the story (optionally the state as of a day) as Markdown into the user's own Files. It is computed again here, the client sends no text. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function storylineSave(string $q = '', string $lang = 'en', string $day = ''): JSONResponse {
		$r = $this->storyline->save($this->uid(), $q, $lang, $day);
		return $r === null ? $this->err('nothing to save') : new JSONResponse($r);
	}

	/** Change one value of a topic and see which documents have to follow. POST keeps topic and value out of access logs; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 40, period: 60)]
	public function ripple(string $q = '', string $pick = '', string $to = '', string $lang = 'en'): JSONResponse {
		return new JSONResponse($this->ripple->wave($this->uid(), $q, $pick, $to, $lang));
	}

	/** Writes the checklist into the user's own Files; it is computed again here, the client only sends the ids it ticked. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function rippleSave(string $q = '', string $pick = '', string $to = '', string $lang = 'en', array $done = []): JSONResponse {
		$r = $this->ripple->checklist($this->uid(), $q, $pick, $to, $lang, array_filter($done, 'is_int'));
		return $r === null ? $this->err('nothing to save') : new JSONResponse($r);
	}

	/** Crash Course: the shortest reading path into a topic. POST keeps the topic out of access logs; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function crashCourse(string $q = '', string $lang = 'en'): JSONResponse {
		return new JSONResponse($this->crash->build($this->uid(), $q, $lang));
	}

	/** Writes the reading plan into the user's own Files; it is computed again here, the client only sends the ids it ticked. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function crashCourseSave(string $q = '', string $lang = 'en', int $minutes = 0, array $done = []): JSONResponse {
		$r = $this->crash->save($this->uid(), $q, $lang, $minutes, array_filter($done, 'is_int'));
		return $r === null ? $this->err('nothing to save') : new JSONResponse($r);
	}

	/** Last Exit: the contracts among the user's files and the last day to cancel each. Read only; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function lastExit(): JSONResponse {
		return new JSONResponse($this->lastExit->build($this->uid()));
	}

	/** Writes a cancellation draft into the user's own Files; computed again here, the client only names the file. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function lastExitLetter(int $file = 0, string $lang = 'en'): JSONResponse {
		$r = $this->lastExit->letter($this->uid(), $file, $lang);
		return $r === null ? $this->err('not found', Http::STATUS_NOT_FOUND) : new JSONResponse($r);
	}

	/** X-Ray: a draft (pasted text or one of the user's files) against the documents. POST keeps it out of access logs; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function xray(string $text = '', int $file = 0, string $topic = '', string $lang = 'en'): JSONResponse {
		if (strlen($text) > 200000) {
			return $this->err('too long', Http::STATUS_REQUEST_ENTITY_TOO_LARGE);
		}
		$r = $this->xray->scan($this->uid(), $text, $file, $topic, $lang);
		return $r === null ? $this->err('not found', Http::STATUS_NOT_FOUND) : new JSONResponse($r);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 60, period: 60)]
	public function xrayFiles(string $q = ''): JSONResponse {
		return new JSONResponse(['files' => $this->xray->files($this->uid(), $q)]);
	}

	#[NoAdminRequired]
	public function checks(): JSONResponse {
		return new JSONResponse($this->checks->run($this->uid()));
	}

	#[NoAdminRequired]
	public function dismiss(string $id = ''): JSONResponse {
		if (preg_match('/^[0-9a-f]{32}$/', $id) !== 1) {
			return $this->err('bad id');
		}
		$this->checks->dismiss($this->uid(), $id);
		return new JSONResponse(['ok' => true]);
	}

	#[NoAdminRequired]
	public function handover(string $lang = 'en', string $to = '', string $note = ''): JSONResponse {
		$h = $this->handover->build($this->uid(), $lang, mb_substr($to, 0, 120), mb_substr($note, 0, 500));
		return new JSONResponse($h);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 300)]
	public function handoverSave(string $lang = 'en', string $to = '', string $note = ''): JSONResponse {
		$uid = $this->uid();
		$h = $this->handover->build($uid, $lang, mb_substr($to, 0, 120), mb_substr($note, 0, 500));
		return new JSONResponse($this->handover->save($uid, $h));
	}

	/** Blackout: who is the knowledge concentrated in? Recomputed per call for the files the session user may open now; nothing is stored. */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function blackoutPeople(): JSONResponse {
		if (!$this->blackout->enabled()) {
			return new JSONResponse(['enabled' => false]);
		}
		return new JSONResponse($this->blackout->people($this->uid()));
	}

	/** Same 404 for a person who does not exist and for one this user may not see (no account enumeration). */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function blackoutSimulate(string $person = ''): JSONResponse {
		if (!$this->blackout->enabled()) {
			return new JSONResponse(['enabled' => false]);
		}
		$r = $this->blackout->simulate($this->uid(), trim($person));
		return $r === null ? $this->err('not found', Http::STATUS_NOT_FOUND) : new JSONResponse($r);
	}

	#[NoAdminRequired]
	public function blackoutSettings(): JSONResponse {
		return new JSONResponse(['enabled' => $this->blackout->enabled()]);
	}
}
