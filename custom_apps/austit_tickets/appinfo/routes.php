<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'path' => '/', 'verb' => 'GET'],
		['name' => 'ticket#list', 'path' => '/api/tickets', 'verb' => 'GET'],
		['name' => 'ticket#create', 'path' => '/api/tickets', 'verb' => 'POST'],
		['name' => 'ticket#update', 'path' => '/api/tickets/{id}', 'verb' => 'PUT'],
		['name' => 'ticket#comments', 'path' => '/api/tickets/{id}/comments', 'verb' => 'GET'],
		['name' => 'ticket#comment', 'path' => '/api/tickets/{id}/comments', 'verb' => 'POST'],
	],
];
