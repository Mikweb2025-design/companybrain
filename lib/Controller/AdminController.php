<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Controller;

use OCA\CompanyBrain\AppInfo\Application;
use OCA\CompanyBrain\Service\Db;
use OCA\CompanyBrain\Service\Indexer;
use OCA\CompanyBrain\Service\Settings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;

/** Admin only (no NoAdminRequired attribute): settings, index statistics, full re-read. */
class AdminController extends Controller {
	public function __construct(IRequest $request, private Settings $settings, private Indexer $indexer, private Db $db, private IConfig $config) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function get(): JSONResponse {
		$users = $this->indexer->activeUsers();
		$last = 0;
		foreach ($users as $u) {
			$last = max($last, (int)$this->config->getUserValue($u, Application::APP_ID, 'last_index', '0'));
		}
		$qb = $this->db->conn()->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))->from('cb_docs');
		$docs = (int)($qb->executeQuery()->fetchOne() ?: 0);
		return new JSONResponse(['settings' => $this->settings->all(), 'looks' => Settings::LOOKS, 'blackout' => $this->settings->blackoutEnabled(), 'stats' => ['users' => count($users), 'docs' => $docs, 'last' => $last]]);
	}

	public function save(): JSONResponse {
		$in = $this->request->getParams();
		unset($in['_route']);
		return new JSONResponse(['settings' => $this->settings->save($in)]);
	}

	public function reindex(): JSONResponse {
		$this->settings->bumpEpoch();
		return new JSONResponse(['ok' => true]);
	}

	/** PUT {enabled}: switch the Blackout (knowledge-loss simulator) on or off for everybody. */
	public function blackout(): JSONResponse {
		$on = $this->request->getParam('enabled');
		$this->settings->save(['blackout_enabled' => $on === true || $on === 1 || $on === '1' || $on === 'true' || $on === 'yes']);
		return new JSONResponse(['enabled' => $this->settings->blackoutEnabled()]);
	}

	/** Same as blackout(), under the shorter URL of the frontend contract. */
	public function blackoutAlias(): JSONResponse {
		return $this->blackout();
	}
}
