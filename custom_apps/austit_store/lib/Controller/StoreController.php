<?php

declare(strict_types=1);

namespace OCA\AustitStore\Controller;

use OCA\AustitStore\AppInfo\Application;
use OCA\AustitStore\Service\GitHubService;
use OCA\AustitStore\Service\InstallerService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

class StoreController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private GitHubService $github,
		private InstallerService $installer,
		private IConfig $config,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function assertAdmin(): void {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->groupManager->isAdmin($user->getUID())) {
			throw new \OCP\AppFramework\Http\Exception\ForbiddenException('Admin-Rechte erforderlich.');
		}
	}

	private function fail(\Throwable $e, int $code): DataResponse {
		return new DataResponse(['error' => $e->getMessage()], $code);
	}

	private function isAdminUser(): bool {
		$user = $this->userSession->getUser();
		return $user !== null && $this->groupManager->isAdmin($user->getUID());
	}

	/** @return list<string> */
	private function approvedRepos(): array {
		$repos = json_decode($this->config->getAppValue(Application::APP_ID, 'approved_repos', '[]'), true);
		if (!is_array($repos)) {
			return [];
		}
		return array_values(array_filter($repos, fn ($repo): bool => is_string($repo) && $this->splitRepoName($repo) !== null));
	}

	/** @return array<string, list<string>> */
	private function groupManagers(): array {
		$map = json_decode($this->config->getAppValue(Application::APP_ID, 'group_managers', '{}'), true);
		if (!is_array($map)) {
			return [];
		}
		$result = [];
		foreach ($map as $userId => $groups) {
			if (is_string($userId) && $userId !== '' && is_array($groups)) {
				$result[$userId] = array_values(array_unique(array_filter($groups, 'is_string')));
			}
		}
		return $result;
	}

	/** @return list<string> */
	private function managedGroupIds(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}
		$groupIds = $this->groupManagers()[$user->getUID()] ?? [];
		return array_values(array_filter($groupIds, fn (string $groupId): bool => $this->groupManager->get($groupId) !== null));
	}

	/** @return list<array{id: string, name: string}> */
	private function managedGroups(): array {
		$groups = [];
		foreach ($this->managedGroupIds() as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group !== null) {
				$groups[] = ['id' => $groupId, 'name' => $group->getDisplayName()];
			}
		}
		return $groups;
	}

	private function isGroupManager(): bool {
		return $this->managedGroupIds() !== [];
	}

	private function canUseCatalog(): bool {
		return $this->isAdminUser() || $this->isGroupManager();
	}

	private function isDefaultBranch(GitHubService $github, string $fullName, string $branch): bool {
		$owner = trim((string)$this->config->getAppValue(Application::APP_ID, 'github_owner', 'Austitdev'));
		foreach ($github->listRepos($owner) as $repo) {
			if ($repo['full_name'] === $fullName) {
				return $repo['default_branch'] === $branch;
			}
		}
		return false;
	}

	private function appAllowedForGroups(string $appId, array $groupIds): bool {
		if (in_array($appId, $this->systemApps(), true)) {
			return false;
		}
		$allowedGroups = $this->userAppsMap()[$appId] ?? null;
		if (!is_array($allowedGroups)) {
			return false;
		}
		return $allowedGroups !== [] && array_diff($groupIds, $allowedGroups) === [];
	}

	/** @return array{allowed: bool, groups: list<string>} */
	private function mergeManagedAppGroups(string $appId, array $requestedGroups): array {
		$enabled = $this->config->getAppValue($appId, 'enabled', 'no');
		if ($enabled === 'yes') {
			return ['allowed' => false, 'groups' => []];
		}
		if ($enabled === 'no' || $enabled === '') {
			return ['allowed' => true, 'groups' => array_values(array_unique($requestedGroups))];
		}
		$enabledGroups = json_decode($enabled, true);
		$managedGroups = $this->managedGroupIds();
		if (!is_array($enabledGroups) || array_diff($enabledGroups, $managedGroups) !== []) {
			return ['allowed' => false, 'groups' => []];
		}
		return ['allowed' => true, 'groups' => array_values(array_unique([...$enabledGroups, ...$requestedGroups]))];
	}

	private function runOcc(array $arguments): array {
		$php = PHP_BINARY ?: 'php';
		$command = implode(' ', array_map('escapeshellarg', $arguments));
		$cmd = sprintf('%s %s occ %s 2>&1', escapeshellarg($php), escapeshellarg(\OC::$SERVERROOT), $command);
		exec($cmd, $output, $exitCode);
		return ['ok' => $exitCode === 0, 'output' => trim(implode(PHP_EOL, $output))];
	}

	/**
	 * Fuer Nutzer freigegebene Apps: Map App-ID => Gruppen.
	 * Leere Gruppen-Liste = alle Nutzer duerfen die App auswaehlen.
	 * @return array<string, list<string>>
	 */
	private function userAppsMap(): array {
		$raw = $this->config->getAppValue(Application::APP_ID, 'user_apps', '{}');
		$map = json_decode($raw, true);
		return is_array($map) ? $map : [];
	}

	/**
	 * @return list<string>
	 */
	private function systemApps(): array {
		$apps = json_decode($this->config->getAppValue(Application::APP_ID, 'system_apps', '[]'), true);
		if (!is_array($apps)) {
			return [];
		}
		return array_values(array_filter($apps, static fn ($app): bool => is_string($app) && preg_match('/^[a-z0-9_]+$/', $app)));
	}

	/**
	 * @return list<string>
	 */
	private function selectedApps(string $userId): array {
		$apps = json_decode($this->config->getUserValue($userId, Application::APP_ID, 'selected_apps', '[]'), true);
		if (!is_array($apps)) {
			return [];
		}
		return array_values(array_filter($apps, static fn ($app): bool => is_string($app) && preg_match('/^[a-z0-9_]+$/', $app)));
	}

	private function maySelectApp(string $appId): bool {
		if (in_array($appId, $this->systemApps(), true)) {
			return true;
		}
		$groups = $this->userAppsMap()[$appId] ?? null;
		if (!is_array($groups)) {
			return false;
		}
		if ($groups === []) {
			return true;
		}
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}
		foreach ($this->groupManager->getUserGroups($user) as $group) {
			if (in_array($group->getGID(), $groups, true)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lists installed apps the current user is permitted to select in the Store.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function available(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'Anmeldung erforderlich.'], 403);
		}
		$selected = $this->selectedApps($user->getUID());
		$systemApps = $this->systemApps();
		$apps = array_values(array_filter(
			$this->installer->listCustomApps(),
			fn (array $app): bool => $this->maySelectApp($app['id'])
		));
		foreach ($apps as &$app) {
			$app['required'] = in_array($app['id'], $systemApps, true);
			$app['selected'] = $app['required'] || in_array($app['id'], $selected, true);
		}
		unset($app);
		return new DataResponse(['apps' => $apps]);
	}

	/**
	 * Saves a user's personal Store selection; this does not change Nextcloud's
	 * instance-wide app activation state.
	 */
	#[NoAdminRequired]
	public function setSelection(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'Anmeldung erforderlich.'], 403);
		}
		$appId = trim((string)$this->jsonParam('appId', ''));
		$selected = $this->jsonParam('selected', null);
		if (!preg_match('/^[a-z0-9_]+$/', $appId) || !is_bool($selected)) {
			return new DataResponse(['error' => 'Ungültige App-Auswahl.'], 400);
		}
		if (!$this->maySelectApp($appId)) {
			return new DataResponse(['error' => 'Diese App ist für dich nicht freigegeben.'], 403);
		}
		if (in_array($appId, $this->systemApps(), true) && !$selected) {
			return new DataResponse(['error' => 'Diese Standard-App kann nicht abgewählt werden.'], 403);
		}
		$installed = array_column($this->installer->listCustomApps(), 'id');
		if (!in_array($appId, $installed, true)) {
			return new DataResponse(['error' => 'Die App ist nicht installiert.'], 404);
		}

		$selectedApps = $this->selectedApps($user->getUID());
		$selectedApps = $selected
			? array_values(array_unique([...$selectedApps, $appId]))
			: array_values(array_diff($selectedApps, [$appId]));
		$this->config->setUserValue($user->getUID(), Application::APP_ID, 'selected_apps', json_encode($selectedApps));
		return new DataResponse(['appId' => $appId, 'selected' => $selected || in_array($appId, $this->systemApps(), true)]);
	}

	private function jsonParam(string $key, mixed $default = null): mixed {
		$v = $this->request->getParam($key);
		if ($v !== null) {
			return $v;
		}
		$body = json_decode((string)file_get_contents('php://input'), true);
		if (is_array($body) && array_key_exists($key, $body)) {
			return $body[$key];
		}
		return $default;
	}

	private function githubWithToken(): GitHubService {
		$encToken = $this->config->getAppValue(Application::APP_ID, 'github_token_enc', '');
		if ($encToken !== '') {
			$crypto = \OCP\Server::get(\OCA\AustitStore\Service\CryptoService::class);
			try {
				$this->github->setToken($crypto->decrypt($encToken));
			} catch (\RuntimeException $e) {
				// Token unlesbar – ohne Token weitermachen (nur öffentliche Repos).
			}
		}
		return $this->github;
	}

	/**
	 * Tag-Map (Repository-Name => Tags) aus der Konfiguration.
	 * @return array<string, array<int, string>>
	 */
	private function tagsMap(): array {
		$raw = $this->config->getAppValue(Application::APP_ID, 'tags_map', '{}');
		$map = json_decode($raw, true);
		return is_array($map) ? $map : [];
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function repos(): DataResponse {
		if (!$this->canUseCatalog()) {
			return new DataResponse(['error' => 'Keine Berechtigung für den App-Katalog.'], 403);
		}

		$owner = trim((string)$this->config->getAppValue(Application::APP_ID, 'github_owner', 'Austitdev'));
		if ($owner === '') {
			return new DataResponse(['error' => 'Kein GitHub-Konto konfiguriert.'], 400);
		}

		$github = $this->githubWithToken();
		try {
			$repos = $github->listRepos($owner);
		} catch (\RuntimeException $e) {
			return $this->fail($e, 502);
		}
		$isAdmin = $this->isAdminUser();
		if (!$isAdmin) {
			$approvedRepos = $this->approvedRepos();
			$repos = array_values(array_filter(
				$repos,
				static fn (array $repo): bool => in_array($repo['full_name'], $approvedRepos, true)
			));
		}

		$map = $this->tagsMap();
		foreach ($repos as &$repo) {
			$topics = [];
			try {
				$topics = $github->getTopics($repo['full_name']);
			} catch (\Throwable $e) {
				// Topics optional
			}
			$custom = $map[$repo['name']] ?? [];
			$repo['tags'] = array_values(array_unique(array_merge($topics, is_array($custom) ? $custom : [])));
		}
		unset($repo);

		$allTags = [];
		foreach ($repos as $repo) {
			foreach ($repo['tags'] as $t) {
				$allTags[(string)$t] = true;
			}
		}

		return new DataResponse([
			'owner' => $owner,
			'repos' => $repos,
			'tags' => array_keys($allTags),
			'isAdmin' => $isAdmin,
			'canInstall' => true,
			'managedGroups' => $isAdmin ? [] : $this->managedGroups(),
		]);
	}

	#[NoCSRFRequired]
	public function installed(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		if ($this->userSession->getUser() === null) {
			return new DataResponse(['error' => 'Anmeldung erforderlich.'], 403);
		}
		return new DataResponse(['apps' => $this->installer->listCustomApps()]);
	}

	/**
	 * Liest die App-Version aus dem Repo-Zipball und gleicht sie mit der
	 * installierten Version ab (Update-Pruefung ohne Installation).
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function version(): DataResponse {
		if (!$this->canUseCatalog()) {
			return new DataResponse(['error' => 'Keine Berechtigung für den App-Katalog.'], 403);
		}
		$repo = trim((string)($this->request->getParam('repo') ?? $this->jsonParam('repo', '')));
		$branch = trim((string)($this->request->getParam('branch') ?? $this->jsonParam('branch', 'main'))) ?: 'main';
		if (!$this->isAdminUser() && !in_array($repo, $this->approvedRepos(), true)) {
			return new DataResponse(['error' => 'Dieses Repository ist nicht freigegeben.'], 403);
		}
		$parts = $this->splitRepoName($repo);
		if ($parts === null) {
			return new DataResponse(['error' => 'Ungültiger Repository-Name.'], 400);
		}

		try {
			$zipBytes = $this->githubWithToken()->downloadZipball($parts[0], $parts[1], $branch);
			$info = $this->installer->inspectZip($zipBytes);
		} catch (\RuntimeException $e) {
			return $this->fail($e, 502);
		}

		$installedVersion = $this->installer->getInstalledVersion($info['appId']);
		return new DataResponse([
			'appId' => $info['appId'],
			'remoteVersion' => $info['version'],
			'installedVersion' => $installedVersion,
			'installed' => $installedVersion !== '',
			'upToDate' => $installedVersion !== '' && version_compare($installedVersion, $info['version']) >= 0,
		]);
	}

	#[NoAdminRequired]
	public function install(): DataResponse {
		$isAdmin = $this->isAdminUser();
		if (!$isAdmin && !$this->isGroupManager()) {
			return new DataResponse(['error' => 'Keine Berechtigung Apps zu installieren.'], 403);
		}
		$repo = trim((string)$this->jsonParam('repo', ''));
		$branch = trim((string)$this->jsonParam('branch', 'main')) ?: 'main';
		$groups = $this->jsonParam('groups', []);
		if (!is_array($groups) || array_filter($groups, static fn ($group): bool => !is_string($group)) !== []) {
			return new DataResponse(['error' => 'Ungültige Gruppen-Auswahl.'], 400);
		}
		$groups = array_values(array_unique($groups));
		if (!$isAdmin) {
			if (!in_array($repo, $this->approvedRepos(), true)) {
				return new DataResponse(['error' => 'Dieses Repository ist nicht für Gruppeninstallationen freigegeben.'], 403);
			}
			$managedGroups = $this->managedGroupIds();
			if ($groups === [] || array_diff($groups, $managedGroups) !== []) {
				return new DataResponse(['error' => 'Du darfst nur Apps für deine verwalteten Gruppen installieren.'], 403);
			}
		}
		$parts = $this->splitRepoName($repo);
		if ($parts === null) {
			return new DataResponse(['error' => 'Ungültiger Repository-Name.'], 400);
		}

		try {
			$github = $this->githubWithToken();
			if (!$isAdmin && !$this->isDefaultBranch($github, $repo, $branch)) {
				return new DataResponse(['error' => 'Gruppeninstallationen sind nur vom freigegebenen Standard-Branch erlaubt.'], 403);
			}
			$zipBytes = $github->downloadZipball($parts[0], $parts[1], $branch);
			$info = $this->installer->inspectZip($zipBytes);
			if ($isAdmin) {
				$groups = in_array($info['appId'], $this->systemApps(), true)
					? []
					: ($this->userAppsMap()[$info['appId']] ?? []);
				if (!is_array($groups)) {
					return new DataResponse(['error' => 'Ungültige Gruppenfreigabe für diese App.'], 400);
				}
				foreach ($groups as $groupId) {
					if (!is_string($groupId) || $this->groupManager->get($groupId) === null) {
						return new DataResponse(['error' => 'Die Gruppenfreigabe enthält eine unbekannte Gruppe.'], 400);
					}
				}
			} else {
				if (!$this->appAllowedForGroups($info['appId'], $groups)) {
					return new DataResponse(['error' => 'Diese App ist für die ausgewählten Gruppen nicht freigegeben.'], 403);
				}
				$mergedGroups = $this->mergeManagedAppGroups($info['appId'], $groups);
				if (!$mergedGroups['allowed']) {
					return new DataResponse(['error' => 'Die App wird bereits außerhalb deiner verwalteten Gruppen verwendet.'], 403);
				}
				$groups = $mergedGroups['groups'];
			}
			$result = $this->installer->installFromZip($zipBytes);
		} catch (\RuntimeException $e) {
			return $this->fail($e, 502);
		}

		$occOutput = null;
		if (!$isAdmin || $this->jsonParam('enable', false) === true) {
			$arguments = ['app:enable'];
			if ($groups !== []) {
				foreach ($groups as $groupId) {
					$arguments[] = '--groups=' . $groupId;
				}
			}
			$arguments[] = $result['appId'];
			$occOutput = $this->runOcc($arguments);
			if (!$occOutput['ok']) {
				return new DataResponse(['error' => 'App installiert, aber Aktivierung fehlgeschlagen: ' . $occOutput['output']], 500);
			}
		}

		return new DataResponse([
			'appId' => $result['appId'],
			'version' => $result['version'],
			'previousVersion' => $result['previousVersion'],
			'backedUp' => $result['backedUp'],
			'occ' => $occOutput,
			'groups' => $groups,
		]);
	}

	public function enable(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$appId = trim((string)$this->jsonParam('appId', ''));
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			return new DataResponse(['error' => 'Ungültige App-ID.'], 400);
		}
		return new DataResponse(['occ' => $this->runOcc(['app:enable', $appId])]);
	}

	public function remove(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$appId = trim((string)$this->jsonParam('appId', ''));
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			return new DataResponse(['error' => 'Ungültige App-ID.'], 400);
		}
		if (in_array($appId, $this->systemApps(), true)) {
			return new DataResponse(['error' => 'Eine systemweite Standard-App kann nicht entfernt werden.'], 403);
		}
		try {
			$disabled = $this->runOcc(['app:disable', $appId]);
			if (!$disabled['ok']) {
				return new DataResponse(['error' => 'App konnte nicht deaktiviert werden: ' . $disabled['output']], 500);
			}
			$this->installer->removeApp($appId);
		} catch (\RuntimeException $e) {
			return $this->fail($e, 500);
		}
		return new DataResponse(['removed' => $appId]);
	}

	/**
	 * Entfernt den gespeicherten GitHub-Token (falls er z. B. abgelaufen
	 * ist oder nicht mehr gebraucht wird).
	 */
	public function removeToken(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		$this->config->deleteAppValue(Application::APP_ID, 'github_token_enc');
		return new DataResponse(['removed' => true]);
	}

	#[NoCSRFRequired]
	public function getConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		return new DataResponse([
			'owner' => $this->config->getAppValue(Application::APP_ID, 'github_owner', 'Austitdev'),
			'tokenSet' => $this->config->getAppValue(Application::APP_ID, 'github_token_enc', '') !== '',
			'tagsMap' => $this->tagsMap(),
			'userApps' => $this->userAppsMap(),
			'systemApps' => $this->systemApps(),
			'approvedRepos' => $this->approvedRepos(),
			'groupManagers' => $this->groupManagers(),
		]);
	}

	public function setConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$owner = trim((string)$this->jsonParam('owner', ''));
		if ($owner !== '' && preg_match('/^[\w.-]+$/', $owner)) {
			$this->config->setAppValue(Application::APP_ID, 'github_owner', $owner);
		}

		$token = trim((string)$this->jsonParam('token', ''));
		if ($token !== '') {
			$crypto = \OCP\Server::get(\OCA\AustitStore\Service\CryptoService::class);
			$this->config->setAppValue(Application::APP_ID, 'github_token_enc', $crypto->encrypt($token));
		}

		$tagsMap = $this->jsonParam('tagsMap', null);
		if (is_array($tagsMap)) {
			$clean = [];
			foreach ($tagsMap as $repoName => $tags) {
				if (is_string($repoName) && preg_match('/^[\w.-]+$/', $repoName) && is_array($tags)) {
					$clean[$repoName] = array_values(array_unique(array_map('strval', $tags)));
				}
			}
			$this->config->setAppValue(Application::APP_ID, 'tags_map', json_encode($clean));
		}

		$userApps = $this->jsonParam('userApps', null);
		if (is_array($userApps)) {
			$clean = [];
			foreach ($userApps as $appId => $groups) {
				if (is_string($appId) && preg_match('/^[a-z0-9_]+$/', $appId) && is_array($groups)) {
					$clean[$appId] = array_values(array_unique(array_filter($groups, 'is_string')));
				}
			}
			$this->config->setAppValue(Application::APP_ID, 'user_apps', json_encode($clean));
		}

		$systemApps = $this->jsonParam('systemApps', null);
		if (is_array($systemApps)) {
			$clean = array_values(array_unique(array_filter(
				$systemApps,
				static fn ($appId): bool => is_string($appId) && preg_match('/^[a-z0-9_]+$/', $appId)
			)));
			$this->config->setAppValue(Application::APP_ID, 'system_apps', json_encode($clean));
		}

		$approvedRepos = $this->jsonParam('approvedRepos', null);
		if (is_array($approvedRepos)) {
			$clean = array_values(array_unique(array_filter(
				$approvedRepos,
				fn ($repo): bool => is_string($repo) && $this->splitRepoName($repo) !== null
			)));
			$this->config->setAppValue(Application::APP_ID, 'approved_repos', json_encode($clean));
		}

		$groupManagers = $this->jsonParam('groupManagers', null);
		if (is_array($groupManagers)) {
			$clean = [];
			foreach ($groupManagers as $userId => $groups) {
				if (is_string($userId) && $userId !== '' && is_array($groups)) {
					$clean[$userId] = array_values(array_unique(array_filter($groups, 'is_string')));
				}
			}
			$this->config->setAppValue(Application::APP_ID, 'group_managers', json_encode($clean));
		}

		return new DataResponse(['ok' => true]);
	}

	/**
	 * Erzeugt ein Bash-Installationsskript fuer die ausgewaehlten Repos.
	 * $repos: Liste von {full_name, branch}.
	 */
	public function script(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}

		$repos = $this->jsonParam('repos', []);
		if (!is_array($repos) || $repos === []) {
			return new DataResponse(['error' => 'Keine Repositories ausgewählt.'], 400);
		}

		$entries = [];
		foreach ($repos as $repo) {
			if (!is_array($repo)) {
				continue;
			}
			$fullName = trim((string)($repo['full_name'] ?? ''));
			$branch = trim((string)($repo['branch'] ?? 'main')) ?: 'main';
			if ($this->splitRepoName($fullName) !== null) {
				$entries[] = ['full_name' => $fullName, 'branch' => $branch];
			}
		}
		if ($entries === []) {
			return new DataResponse(['error' => 'Keine gültigen Repositories ausgewählt.'], 400);
		}

		return new DataResponse(['script' => $this->buildInstallScript($entries)]);
	}

	/**
	 * @return array{0: string, 1: string}|null
	 */
	private function splitRepoName(string $repo): ?array {
		if (!preg_match('/^([\w.-]+)\/([\w.-]+)$/', trim($repo), $m)) {
			return null;
		}
		return [$m[1], $m[2]];
	}

	/**
	 * @param array<int, array{full_name: string, branch: string}> $entries
	 */
	private function buildInstallScript(array $entries): string {
		$appList = '';
		foreach ($entries as $e) {
			$appList .= "    '" . $e['full_name'] . '|' . $e['branch'] . "'\n";
		}

		$template = <<<'BASH'
#!/usr/bin/env bash
# Austit-Apps-Installation – automatisch erzeugt am __DATE__
# Verwendung:  bash austit-install.sh [/pfad/zur/nextcloud]
set -euo pipefail

NEXTCLOUD_DIR="${1:-/var/www/cloud}"
WWW_USER="www-data"
APPS_DIR="$NEXTCLOUD_DIR/custom_apps"

command -v php >/dev/null || { echo "PHP nicht gefunden." >&2; exit 1; }
command -v curl >/dev/null || { echo "curl nicht gefunden." >&2; exit 1; }
command -v unzip >/dev/null || { echo "unzip nicht gefunden." >&2; exit 1; }

[ -d "$APPS_DIR" ] || { echo "custom_apps nicht gefunden: $APPS_DIR" >&2; exit 1; }

# Repo-Liste: 'owner/repo|branch'
APPS=(
__APP_LIST__)

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "$TMP_DIR"' EXIT

INSTALLED=""

for entry in "${APPS[@]}"; do
    full="${entry%%|*}"
    branch="${entry##*|}"
    echo ">> Lade ${full#*/} (Branch $branch) …"

    zip="$TMP_DIR/${full#*/}.zip"
    curl -fsSL "https://github.com/$full/archive/refs/heads/$branch.zip" -o "$zip"
    mkdir -p "$TMP_DIR/${full#*/}"
    unzip -q "$zip" -d "$TMP_DIR/${full#*/}"

    info_path="$(find "$TMP_DIR/${full#*/}" -name info.xml -path '*/appinfo/*' -print -quit 2>/dev/null || true)"
    if [ -z "$info_path" ]; then
        echo "   !! Keine Nextcloud-App in ${full#*/} gefunden, übersprungen." >&2
        continue
    fi
    app_dir="$(dirname "$(dirname "$info_path")")"
    app_id="$(basename "$app_dir")"

    echo "   App: $app_id -> $APPS_DIR/$app_id"
    rm -rf "$APPS_DIR/$app_id"
    cp -r "$app_dir" "$APPS_DIR/$app_id"
    chown -R "$WWW_USER:" "$APPS_DIR/$app_id"

    echo "   Aktiviere $app_id …"
    sudo -u "$WWW_USER" php "$NEXTCLOUD_DIR/occ" app:enable "$app_id"
    INSTALLED="$INSTALLED $app_id"
done

echo ""
echo "Fertig. Installierte Apps:"
for id in $INSTALLED; do
    echo "  - $id"
done
BASH;

		return str_replace(
			['__DATE__', '__APP_LIST__'],
			[date('d.m.Y H:i'), $appList],
			$template
		);
	}

	/**
	 * Fuehrt einen occ-Befehl aus. Funktioniert, weil der Webserver-Prozess
	 * (www-data) derselbe Benutzer ist, dem auch custom_apps gehoert.
	 * @return array{ok: bool, output: string}
	 */
}
