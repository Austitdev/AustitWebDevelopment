<?php

declare(strict_types=1);

namespace OCA\AustitStore\Service;

/**
 * Zugriff auf die GitHub-REST-API (Repo-Liste, Zipball-Download).
 * Optionaler PAT für private Repos; ohne Token nur öffentliche.
 */
class GitHubService {
	private const API_BASE = 'https://api.github.com';

	private ?string $token = null;

	public function setToken(?string $token): void {
		$this->token = $token;
	}

	/**
	 * @return array<int, array{name: string, full_name: string, description: string, updated_at: string, private: bool, default_branch: string}>
	 */
	public function listRepos(string $owner): array {
		$urls = [
			self::API_BASE . '/users/' . rawurlencode($owner) . '/repos?per_page=100&sort=updated',
			self::API_BASE . '/orgs/' . rawurlencode($owner) . '/repos?per_page=100&sort=updated',
		];

		foreach ($urls as $url) {
			$res = $this->request($url);
			if ($res === null) {
				continue;
			}
			if (is_array($res)) {
				return array_map(static function (array $r): array {
					return [
						'name' => (string)$r['name'],
						'full_name' => (string)$r['full_name'],
						'description' => (string)($r['description'] ?? ''),
						'updated_at' => (string)($r['updated_at'] ?? ''),
						'private' => (bool)($r['private'] ?? false),
						'default_branch' => (string)($r['default_branch'] ?? 'main'),
					];
				}, $res);
			}
		}
		throw new \RuntimeException('Repos für „' . $owner . '“ konnten nicht geladen werden (Konto nicht gefunden oder kein Zugriff).');
	}

	/**
	 * @return array<int, string> Topics (Tags) eines Repos
	 */
	public function getTopics(string $fullName): array {
		$res = $this->request(self::API_BASE . '/repos/' . rawurlencode($fullName) . '/topics');
		if (is_array($res) && isset($res['names']) && is_array($res['names'])) {
			return array_values(array_map('strval', $res['names']));
		}
		return [];
	}

	/**
	 * Lädt den Zipball eines Branches und gibt die Zip-Bytes zurück.
	 */
	public function downloadZipball(string $owner, string $repo, string $branch): string {
		$url = self::API_BASE . '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/zipball/' . rawurlencode($branch);
		$ch = curl_init();
		curl_setopt_array($ch, [
			CURLOPT_URL => $url,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 5,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 120,
			CURLOPT_HTTPHEADER => $this->headers(['Accept: application/vnd.github+json']),
		]);
		$data = curl_exec($ch);
		$httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$err = curl_error($ch);
		curl_close($ch);

		if ($data === false || $httpCode !== 200) {
			throw new \RuntimeException('Download fehlgeschlagen (HTTP ' . $httpCode . ($err !== '' ? ': ' . $err : '') . ').');
		}
		return (string)$data;
	}

	/**
	 * @return array{code: int, body: array}
	 */
	public function apiRequest(string $method, string $path, array $params = []): array {
		$url = self::API_BASE . $path;
		if (strtoupper($method) === 'GET' && $params !== []) {
			$url .= '?' . http_build_query($params);
		}
		$res = $this->request($url, strtoupper($method) === 'POST' ? $params : null);
		if (!is_array($res)) {
			throw new \RuntimeException('Ungültige GitHub-Antwort.');
		}
		return $res;
	}

	/**
	 * @param array<string>|null $postBody
	 * @return mixed JSON-dekodierte Antwort oder null bei Fehler
	 */
	private function request(string $url, ?array $postBody = null): mixed {
		$ch = curl_init();
		curl_setopt_array($ch, [
			CURLOPT_URL => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_USERAGENT => 'austit-store-nextcloud',
			CURLOPT_HTTPHEADER => $this->headers(['Accept: application/vnd.github+json']),
		]);
		if ($postBody !== null) {
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postBody));
		}
		$response = curl_exec($ch);
		$httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($response === false || $httpCode >= 400) {
			return null;
		}
		return json_decode((string)$response, true);
	}

	/**
	 * @param array<int, string> $extra
	 * @return array<int, string>
	 */
	private function headers(array $extra): array {
		$headers = $extra;
		$headers[] = 'X-GitHub-Api-Version: 2022-11-28';
		if ($this->token !== null && $this->token !== '') {
			$headers[] = 'Authorization: Bearer ' . $this->token;
		}
		return $headers;
	}
}
