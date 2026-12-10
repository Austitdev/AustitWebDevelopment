<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'store#apps', 'url' => '/api/apps', 'verb' => 'GET'],
		['name' => 'store#setSelection', 'url' => '/api/selection', 'verb' => 'PUT'],
		['name' => 'store#selfInstall', 'url' => '/api/selfinstall', 'verb' => 'POST'],
		['name' => 'store#enable', 'url' => '/api/enable', 'verb' => 'POST'],
		['name' => 'store#disable', 'url' => '/api/disable', 'verb' => 'POST'],
		['name' => 'store#remove', 'url' => '/api/remove', 'verb' => 'POST'],
		['name' => 'store#upload', 'url' => '/api/upload', 'verb' => 'POST'],
		['name' => 'store#appstoreSearch', 'url' => '/api/appstore', 'verb' => 'GET'],
		['name' => 'store#appstoreInstall', 'url' => '/api/appstore', 'verb' => 'POST'],
		['name' => 'store#getConfig', 'url' => '/api/config', 'verb' => 'GET'],
		['name' => 'store#setConfig', 'url' => '/api/config', 'verb' => 'PUT'],
	],
];
