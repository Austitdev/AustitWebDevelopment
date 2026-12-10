<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'path' => '/', 'verb' => 'GET'],
		['name' => 'api#listRequests', 'path' => '/api/requests', 'verb' => 'GET'],
		['name' => 'api#createRequest', 'path' => '/api/requests', 'verb' => 'POST'],
		['name' => 'api#charge', 'path' => '/api/requests/{id}/charge', 'verb' => 'POST'],
		['name' => 'api#revoke', 'path' => '/api/requests/{id}/revoke', 'verb' => 'POST'],
		['name' => 'api#getConfig', 'path' => '/api/config', 'verb' => 'GET'],
		['name' => 'api#setConfig', 'path' => '/api/config', 'verb' => 'PUT'],
		['name' => 'sign#form', 'path' => '/s/{token}', 'verb' => 'GET'],
		['name' => 'sign#submit', 'path' => '/s/{token}/submit', 'verb' => 'POST'],
		['name' => 'sign#webhook', 'path' => '/webhook', 'verb' => 'POST'],
	],
];
