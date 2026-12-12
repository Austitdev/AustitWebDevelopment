<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitUpdates\Service;

use OCP\Http\Client\IClientService;
use OCP\IConfig;

/**
 * Read-only access to the austit cloud repository on GitHub
 * (Austitdev/AustitWebDevelopment) - used for the self-update status.
 */
class AustitRepoClient {
	public const REPOSITORY = 'Austitdev/AustitWebDevelopment';
	private const API_URL = 'https://api.github.com/repos/' . self::REPOSITORY;

	public function __construct(
		private IClientService $clientService,
		private IConfig $config,
	) {
	}

	/**
	 * @param array<string, mixed> $query
	 * @return array<mixed>
	 * @throws UpstreamException
	 */
	public function getJson(string $path, array $query = []): array {
		$headers = [
			'Accept' => 'application/vnd.github+json',
			'User-Agent' => 'austit-cloud-updates',
		];
		$token = $this->config->getSystemValueString('austit_updates.github_token', '');
		if ($token !== '') {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$url = self::API_URL . $path;
		if ($query !== []) {
			$url .= '?' . http_build_query($query);
		}
		try {
			$response = $this->clientService->newClient()->get($url, [
				'headers' => $headers,
				'timeout' => 15,
			]);
		} catch (\Throwable $e) {
			throw new UpstreamException('GitHub nicht erreichbar: ' . $e->getMessage(), 0, $e);
		}
		$body = json_decode($response->getBody(), true);
		if (!is_array($body)) {
			throw new UpstreamException('Antwort von GitHub war kein JSON.');
		}
		return $body;
	}
}
