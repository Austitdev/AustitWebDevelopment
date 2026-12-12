<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitUpdates\Service;

use OCA\AustitUpdates\AppInfo\Application;
use OCP\BackgroundJob\IJobList;
use OCP\IConfig;

/**
 * Self-update status of the austit cloud: compares the local repository
 * state with origin/main, classifies pending commits (upstream, app code,
 * dependency/security updates from Dependabot) and triggers the update job.
 */
class SelfUpdateService {
	public const STATE_IDLE = 'idle';
	public const STATE_RUNNING = 'running';

	public function __construct(
		private AustitRepoClient $repo,
		private IConfig $config,
		private IJobList $jobList,
	) {
	}

	/**
	 * Classify a commit by message and author - NC-free, unit-tested.
	 * @return string 'sicherheit' | 'upstream' | 'app' | 'kern' | 'unbekannt'
	 */
	public static function classifyCommit(string $message, string $author): string {
		$message = strtolower($message);
		$author = strtolower($author);
		if (str_contains($author, 'dependabot') || str_contains($message, 'bump ')) {
			return 'sicherheit';
		}
		if (str_contains($author, 'austit-updater') || str_starts_with($message, 'chore(upstream)')) {
			return 'upstream';
		}
		if (preg_match('/^(feat|fix|refactor|chore|docs|test|ci)\(austit[_-]/', $message)) {
			return 'app';
		}
		if (str_contains($message, 'kern') || str_starts_with($message, 'feat(upstream)')) {
			return 'kern';
		}
		return 'unbekannt';
	}

	/**
	 * Everything pending: commits, CI status, security flag, running state.
	 * @return array{installedCommit: string, upToDate: bool, ci: string, security: bool, running: bool, commits: list<array{sha: string, message: string, author: string, typ: string, date: string}>, error?: string}
	 */
	public function status(): array {
		$running = $this->config->getAppValue(Application::APP_ID, 'selfupdate_state', self::STATE_IDLE) === self::STATE_RUNNING;
		$installedCommit = $this->localHead();
		if ($installedCommit === '') {
			return [
				'installedCommit' => '',
				'upToDate' => true,
				'ci' => 'unbekannt',
				'security' => false,
				'running' => $running,
				'commits' => [],
				'error' => 'Kein git-Repository im Cloud-Verzeichnis gefunden - Selbst-Update nur bei Installation aus dem Repository moeglich.',
			];
		}

		try {
			$commits = [];
			$security = false;
			$seiten = $this->repo->getJson('/commits', ['sha' => 'main', 'per_page' => 30]);
			foreach ($seiten as $eintrag) {
				$sha = (string)($eintrag['sha'] ?? '');
				$message = trim((string)($eintrag['commit']['message'] ?? ''));
				$ersteZeile = strtok($message, "\n") ?: '';
				$autor = (string)($eintrag['commit']['author']['name'] ?? '');
				$datum = (string)($eintrag['commit']['author']['date'] ?? '');
				if ($sha === $installedCommit) {
					break;
				}
				$typ = self::classifyCommit($ersteZeile, $autor);
				if ($typ === 'sicherheit') {
					$security = true;
				}
				$commits[] = [
					'sha' => substr($sha, 0, 7),
					'message' => $ersteZeile,
					'author' => $autor,
					'typ' => $typ,
					'date' => substr($datum, 0, 10),
				];
			}

			$ci = 'unbekannt';
			try {
				$runs = $this->repo->getJson('/actions/runs', ['branch' => 'main', 'per_page' => 1]);
				$run = $runs['workflow_runs'][0] ?? [];
				$ci = (string)($run['conclusion'] ?? 'unbekannt');
			} catch (UpstreamException) {
			}

			return [
				'installedCommit' => substr($installedCommit, 0, 7),
				'installedBuild' => $this->localBuild(),
				'upToDate' => $commits === [],
				'ci' => $ci,
				'security' => $security,
				'running' => $running,
				'commits' => array_values($commits),
			];
		} catch (UpstreamException $e) {
			return [
				'installedCommit' => substr($installedCommit, 0, 7),
				'upToDate' => true,
				'ci' => 'unbekannt',
				'security' => false,
				'running' => $running,
				'commits' => [],
				'error' => $e->getMessage(),
			];
		}
	}

	/**
	 * Only roll out green: CI must be successful and something must be pending.
	 */
	public function start(): bool {
		$status = $this->status();
		if ($status['running']) {
			return false;
		}
		if ($status['upToDate']) {
			return false;
		}
		if (($status['ci'] ?? '') !== 'success' && ($status['ci'] ?? '') !== 'unbekannt') {
			return false;
		}
		$this->config->setAppValue(Application::APP_ID, 'selfupdate_state', self::STATE_RUNNING);
		$this->jobList->add(\OCA\AustitUpdates\Job\UpdateJob::class, []);
		return true;
	}

	public function finish(string $result): void {
		$this->config->setAppValue(Application::APP_ID, 'selfupdate_state', self::STATE_IDLE);
		$this->config->setAppValue(Application::APP_ID, 'selfupdate_last_result', $result);
		$this->config->setAppValue(Application::APP_ID, 'selfupdate_last_run', (string)time());
	}

	public function lastResult(): array {
		return [
			'result' => $this->config->getAppValue(Application::APP_ID, 'selfupdate_last_result', ''),
			'at' => $this->config->getAppValue(Application::APP_ID, 'selfupdate_last_run', '0'),
		];
	}

	/**
	 * Fortlaufende Build-Nummer der Installation (Anzahl der Commits
	 * auf main, passend zu den build-v<N>-Tags des Repos).
	 */
	public function localBuild(): string {
		$head = $this->localHead();
		if ($head === '') {
			return '0';
		}
		$anzahl = @shell_exec('git -C ' . escapeshellarg(\OC::$SERVERROOT) . ' rev-list --count HEAD 2>/dev/null');
		return $anzahl === null ? '0' : trim($anzahl);
	}

	/**
	 * Local commit of the installation (empty string = no repository).
	 */
	private function localHead(): string {
		$gitDir = \OC::$SERVERROOT . '/.git';
		if (!is_dir($gitDir)) {
			return '';
		}
		$head = @file_get_contents($gitDir . '/HEAD');
		if ($head === false || !preg_match('#ref: refs/heads/(.+)#', $head, $m)) {
			return '';
		}
		$sha = @file_get_contents($gitDir . '/refs/heads/' . trim($m[1]));
		return $sha === false ? '' : trim($sha);
	}
}
