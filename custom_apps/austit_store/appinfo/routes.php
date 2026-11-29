<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
		['name' => 'store#repos', 'url' => '/api/repos', 'verb' => 'GET'],
		['name' => 'store#installed', 'url' => '/api/installed', 'verb' => 'GET'],
		['name' => 'store#available', 'url' => '/api/available', 'verb' => 'GET'],
		['name' => 'store#setSelection', 'url' => '/api/selection', 'verb' => 'PUT'],
		['name' => 'store#version', 'url' => '/api/version', 'verb' => 'GET'],
		['name' => 'store#install', 'url' => '/api/install', 'verb' => 'POST'],
		['name' => 'store#script', 'url' => '/api/script', 'verb' => 'POST'],
		['name' => 'store#enable', 'url' => '/api/enable', 'verb' => 'POST'],
		['name' => 'store#remove', 'url' => '/api/remove', 'verb' => 'POST'],
		['name' => 'store#getConfig', 'url' => '/api/config', 'verb' => 'GET'],
		['name' => 'store#setConfig', 'url' => '/api/config', 'verb' => 'PUT'],
		['name' => 'store#removeToken', 'url' => '/api/token', 'verb' => 'DELETE'],
	],
];
