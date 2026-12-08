<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CompanyBrain\Controller;

use OCA\CompanyBrain\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCA\CompanyBrain\Service\Settings;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {
	public function __construct(IRequest $request, private IInitialState $state, private Settings $settings) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		foreach (['cb-i18n', 'cb-galaxy', 'cb-avatar', 'cb-chat', 'cb-app'] as $s) {
			Util::addScript(Application::APP_ID, $s);
		}
		$c = $this->settings->all();
		$this->state->provideInitialState('config', ['assistant_name' => $c['assistant_name'], 'assistant_look' => $c['assistant_look'], 'chat' => $c['chat'], 'ai' => $c['ai']]);
		Util::addStyle(Application::APP_ID, 'companybrain');
		return new TemplateResponse(Application::APP_ID, 'main');
	}
}
