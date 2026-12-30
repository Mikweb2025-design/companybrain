<?php

declare(strict_types=1);
/**
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'api#status', 'url' => '/api/status', 'verb' => 'GET'],
		['name' => 'api#index', 'url' => '/api/index', 'verb' => 'POST'],
		['name' => 'api#ask', 'url' => '/api/ask', 'verb' => 'POST'],
		['name' => 'api#ai', 'url' => '/api/ai', 'verb' => 'POST'],
		['name' => 'api#aiResult', 'url' => '/api/ai/{id}', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
		['name' => 'api#galaxy', 'url' => '/api/galaxy', 'verb' => 'GET'],
		['name' => 'api#decisions', 'url' => '/api/decisions', 'verb' => 'GET'],
		['name' => 'api#briefing', 'url' => '/api/briefing', 'verb' => 'GET'],
		['name' => 'api#storylineTopics', 'url' => '/api/storyline/topics', 'verb' => 'GET'],
		['name' => 'api#storyline', 'url' => '/api/storyline', 'verb' => 'POST'],
		['name' => 'api#storylineSave', 'url' => '/api/storyline/save', 'verb' => 'POST'],
		['name' => 'api#ripple', 'url' => '/api/ripple', 'verb' => 'POST'],
		['name' => 'api#rippleSave', 'url' => '/api/ripple/save', 'verb' => 'POST'],
		['name' => 'api#crashCourse', 'url' => '/api/crashcourse', 'verb' => 'POST'],
		['name' => 'api#crashCourseSave', 'url' => '/api/crashcourse/save', 'verb' => 'POST'],
		['name' => 'api#lastExit', 'url' => '/api/lastexit', 'verb' => 'GET'],
		['name' => 'api#lastExitLetter', 'url' => '/api/lastexit/letter', 'verb' => 'POST'],
		['name' => 'api#xray', 'url' => '/api/xray', 'verb' => 'POST'],
		['name' => 'api#xrayFiles', 'url' => '/api/xray/files', 'verb' => 'POST'],
		['name' => 'api#checks', 'url' => '/api/checks', 'verb' => 'GET'],
		['name' => 'api#dismiss', 'url' => '/api/checks/dismiss', 'verb' => 'POST'],
		['name' => 'api#handover', 'url' => '/api/handover', 'verb' => 'GET'],
		['name' => 'api#handoverSave', 'url' => '/api/handover', 'verb' => 'POST'],
		['name' => 'api#blackoutPeople', 'url' => '/api/blackout/people', 'verb' => 'GET'],
		['name' => 'api#blackoutSimulate', 'url' => '/api/blackout/simulate', 'verb' => 'GET'],
		['name' => 'api#blackoutSettings', 'url' => '/api/blackout/settings', 'verb' => 'GET'],
		['name' => 'admin#blackout', 'url' => '/api/admin/blackout', 'verb' => 'PUT'],
		['name' => 'admin#blackoutAlias', 'url' => '/admin/blackout', 'verb' => 'PUT'],
		['name' => 'admin#get', 'url' => '/api/admin/settings', 'verb' => 'GET'],
		['name' => 'admin#save', 'url' => '/api/admin/settings', 'verb' => 'POST'],
		['name' => 'admin#reindex', 'url' => '/api/admin/reindex', 'verb' => 'POST'],
	],
];
