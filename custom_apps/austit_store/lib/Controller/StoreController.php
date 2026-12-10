<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitStore\Controller;

use OC\App\AppStore\Fetcher\AppFetcher;
use OC\Installer;
use OCA\AustitStore\AppInfo\Application;
use OCA\AustitStore\Service\InstallerService;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Store ohne GitHub: Katalog sind die im Repo mitgelieferten Apps unter
 * custom_apps plus die Apps des Nextcloud App Store. Freigaben fuer Nutzer
 * und Gruppen werden strukturiert (nicht als JSON-Textfelder) gepflegt.
 */
class StoreController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private InstallerService $installer,
		private IConfig $config,
		private IAppManager $appManager,
		private AppFetcher $appFetcher,
		private Installer $ncInstaller,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	private function assertAdmin(): void {
		if (!$this->isAdminUser()) {
			throw new \OCP\AppFramework\Http\Exception\ForbiddenException('Admin-Rechte erforderlich.');
		}
	}

	private function isAdminUser(): bool {
		$user = $this->userSession->getUser();
		return $user !== null && $this->groupManager->isAdmin($user->getUID());
	}

	private function fail(\Throwable $e, int $code): DataResponse {
		return new DataResponse(['error' => $e->getMessage()], $code);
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

	private function runOcc(array $arguments): array {
		$php = PHP_BINARY ?: 'php';
		$command = implode(' ', array_map('escapeshellarg', $arguments));
		$cmd = sprintf('%s %s occ %s 2>&1', escapeshellarg($php), escapeshellarg(\OC::$SERVERROOT), $command);
		exec($cmd, $output, $exitCode);
		return ['ok' => $exitCode === 0, 'output' => trim(implode(PHP_EOL, $output))];
	}

	// ------------------------------------------------------------ Freigaben

	/**
	 * Fuer Nutzer freigegebene Apps: App-ID => Gruppen.
	 * [] = alle Nutzer, nicht vorhanden = nicht freigegeben.
	 * @return array<string, list<string>>
	 */
	private function userAppsMap(): array {
		$map = json_decode($this->config->getAppValue(Application::APP_ID, 'user_apps', '{}'), true);
		return is_array($map) ? $map : [];
	}

	/**
	 * Apps, die Nutzer im Store selbst installieren duerfen (Self-Service).
	 * Installation legt die App einmalig auf den Server, aktiviert sie aber
	 * nur fuer die Gruppen des Nutzers. @return list<string>
	 */
	private function userInstallable(): array {
		$apps = json_decode($this->config->getAppValue(Application::APP_ID, 'user_installable', '[]'), true);
		if (!is_array($apps)) {
			return [];
		}
		return array_values(array_filter($apps, static fn ($app): bool => is_string($app) && preg_match('/^[a-z0-9_]+$/', $app)));
	}

	/** @return list<string> */
	private function systemApps(): array {
		$apps = json_decode($this->config->getAppValue(Application::APP_ID, 'system_apps', '[]'), true);
		if (!is_array($apps)) {
			return [];
		}
		return array_values(array_filter($apps, static fn ($app): bool => is_string($app) && preg_match('/^[a-z0-9_]+$/', $app)));
	}

	/**
	 * Persoenlich deaktivierte Apps (Opt-out): Freigegebene Apps sind
	 * automatisch aktiv; hier steht nur, was der Nutzer selbst abgeschaltet
	 * hat. @return list<string>
	 */
	private function disabledApps(string $userId): array {
		$apps = json_decode($this->config->getUserValue($userId, Application::APP_ID, 'disabled_apps', '[]'), true);
		if (!is_array($apps)) {
			return [];
		}
		return array_values(array_filter($apps, static fn ($app): bool => is_string($app) && preg_match('/^[a-z0-9_]+$/', $app)));
	}

	/**
	 * Ist die App fuer den Nutzer automatisch aktiv (Freigabe oder
	 * Standard-App) und nicht persoenlich abgewaehlt?
	 */
	private function isAppActive(string $appId, ?array $freigabe, array $disabled): bool {
		if (in_array($appId, $disabled, true)) {
			return false;
		}
		if (in_array($appId, $this->systemApps(), true)) {
			return true;
		}
		return $this->maySelectApp($appId) && $freigabe !== null && in_array($appId, array_keys($this->userAppsMap()), true);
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

	/** @return list<array{id: string, name: string}> */
	private function allGroups(): array {
		$groups = [];
		foreach ($this->groupManager->search('') as $group) {
			if ($group instanceof IGroup) {
				$groups[] = ['id' => $group->getGID(), 'name' => $group->getDisplayName()];
			}
		}
		return $groups;
	}

	// -------------------------------------------------------------- Katalog

	/**
	 * Aktivierungsstatus einer App: 'yes' | 'no' | Gruppenliste.
	 * @return array{enabled: bool, groups: list<string>}
	 */
	private function enabledState(string $appId): array {
		$enabled = $this->config->getAppValue($appId, 'enabled', 'no');
		if ($enabled === 'yes') {
			return ['enabled' => true, 'groups' => []];
		}
		$groups = json_decode($enabled, true);
		if (is_array($groups) && $groups !== []) {
			return ['enabled' => true, 'groups' => array_values(array_filter($groups, 'is_string'))];
		}
		return ['enabled' => false, 'groups' => []];
	}

	/**
	 * Katalog der installierten Apps (custom_apps) mit Freigaben und Status.
	 * Admins sehen alles inklusive Gruppen fuer die Freigabe-Chips.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function apps(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'Anmeldung erforderlich.'], 403);
		}
		$admin = $this->isAdminUser();
		$systemApps = $this->systemApps();
		$userAppsMap = $this->userAppsMap();

		// Katalog: eigene Apps (custom_apps) + vorinstallierte Nextcloud-Apps (apps/)
		$apps = $this->installer->listAllApps();
		$installable = $this->userInstallable();
		if (!$admin) {
			// Nutzer sehen freigegebene Apps und solche, die sie selbst installieren duerfen
			$apps = array_values(array_filter(
				$apps,
				fn (array $app): bool => $this->maySelectApp($app['id']) || in_array($app['id'], $installable, true)
			));
		}
		$disabled = $this->disabledApps($user->getUID());
		$userGroupIds = [];
		if (!$admin) {
			foreach ($this->groupManager->getUserGroups($user) as $group) {
				$userGroupIds[] = $group->getGID();
			}
		}
		$result = [];
		foreach ($apps as $app) {
			$state = $this->enabledState($app['id']);
			$result[] = [
				'id' => $app['id'],
				'name' => $app['name'],
				'version' => $app['version'],
				'summary' => $app['summary'] ?? '',
				'categories' => $app['categories'] ?? [],
				'icon' => $this->appIcon($app['id']),
				'enabled' => $state['enabled'],
				'enabledGroups' => $state['groups'],
				'isSystem' => in_array($app['id'], $systemApps, true),
				'freigabe' => array_key_exists($app['id'], $userAppsMap) ? $userAppsMap[$app['id']] : null,
				'selected' => $this->isAppActive($app['id'], array_key_exists($app['id'], $userAppsMap) ? $userAppsMap[$app['id']] : null, $disabled),
				'installable' => in_array($app['id'], $installable, true),
				'activeForUser' => $state['enabled'] && ($state['groups'] === [] || array_intersect($state['groups'], $userGroupIds) !== []),
			];
		}
		$installableResult = [];
		if (!$admin) {
			// Selbst installierbare Apps, die fuer diesen Nutzer noch nicht aktiv sind
			$installableResult = array_values(array_filter(
				$result,
				fn (array $app): bool => $app['installable'] && !$app['activeForUser']
			));
			// Hauptliste: nur aktive Apps
			$result = array_values(array_filter(
				$result,
				fn (array $app): bool => $app['activeForUser']
			));
		}
		return new DataResponse([
			'apps' => $result,
			'isAdmin' => $admin,
			'groups' => $admin ? $this->allGroups() : [],
			'installable' => $installableResult,
			'userInstallable' => $installable,
		]);
	}

	private function appIcon(string $appId): string {
		$appPath = $this->appManager->getAppPath($appId);
		if ($appPath !== '' && is_file($appPath . '/img/app.svg')) {
			return $this->urlGenerator->linkTo($appId, 'img/app.svg');
		}
		return '';
	}

	/**
	 * Persoenliche Store-Auswahl eines Nutzers (aendert den App-Status nicht).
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
		$installed = array_column($this->installer->listAllApps(), 'id');
		if (!in_array($appId, $installed, true)) {
			return new DataResponse(['error' => 'Die App ist nicht installiert.'], 404);
		}

		$disabledApps = $this->disabledApps($user->getUID());
		$disabledApps = $selected
			? array_values(array_diff($disabledApps, [$appId]))
			: array_values(array_unique([...$disabledApps, $appId]));
		$this->config->setUserValue($user->getUID(), Application::APP_ID, 'disabled_apps', json_encode($disabledApps));
		return new DataResponse(['appId' => $appId, 'selected' => $selected || in_array($appId, $this->systemApps(), true)]);
	}

	// --------------------------------------------------- Aktivierung/Removal

	/**
	 * App aktivieren (optional nur fuer Gruppen).
	 * @param list<string> $groups
	 */
	public function enable(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		$appId = trim((string)$this->jsonParam('appId', ''));
		$groups = $this->jsonParam('groups', []);
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			return new DataResponse(['error' => 'Ungültige App-ID.'], 400);
		}
		if (!is_array($groups) || $groups === []) {
			$groups = [];
		}
		$groups = array_values(array_unique(array_filter($groups, 'is_string')));
		foreach ($groups as $groupId) {
			if ($this->groupManager->get($groupId) === null) {
				return new DataResponse(['error' => 'Unbekannte Gruppe: ' . $groupId], 400);
			}
		}
		$arguments = ['app:enable'];
		foreach ($groups as $groupId) {
			$arguments[] = '--groups=' . $groupId;
		}
		$arguments[] = $appId;
		$occ = $this->runOcc($arguments);
		return new DataResponse(['occ' => $occ, 'appId' => $appId, 'groups' => $groups]);
	}

	public function disable(): DataResponse {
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
			return new DataResponse(['error' => 'Eine Standard-App kann nicht deaktiviert werden.'], 403);
		}
		$occ = $this->runOcc(['app:disable', $appId]);
		return new DataResponse(['occ' => $occ, 'appId' => $appId]);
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
	 * Nutzer installiert eine App selbst (Self-Service): Die App wird bei
	 * Bedarf einmalig aus dem Nextcloud App Store geholt (falls noch nicht
	 * auf dem Server) und NUR fuer die Gruppen dieses Nutzers aktiviert.
	 * Andere Nutzer merken davon nichts.
	 */
	#[NoAdminRequired]
	public function selfInstall(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['error' => 'Anmeldung erforderlich.'], 403);
		}
		$appId = trim((string)$this->jsonParam('appId', ''));
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			return new DataResponse(['error' => 'Ungültige App-ID.'], 400);
		}
		if (!in_array($appId, $this->userInstallable(), true)) {
			return new DataResponse(['error' => 'Diese App kannst du nicht selbst installieren.'], 403);
		}
		$groupIds = [];
		foreach ($this->groupManager->getUserGroups($user) as $group) {
			$groupIds[] = $group->getGID();
		}
		if ($groupIds === []) {
			return new DataResponse(['error' => 'Du bist keiner Gruppe zugeordnet – wende dich an die Verwaltung.'], 400);
		}

		$state = $this->enabledState($appId);
		if ($state['enabled'] && $state['groups'] === []) {
			// Instanzweit aktiv - fuer diesen Nutzer laengst verfuegbar
			return new DataResponse(['installed' => $appId, 'groups' => $groupIds, 'alreadyActive' => true]);
		}
		if (!$state['enabled'] && $this->appManager->getAppPath($appId) === '') {
			// Einmalig auf den Server laden (NC App Store), ohne es fuer alle zu aktivieren
			if (!$this->config->getSystemValueBool('appstoreenabled', true)) {
				return new DataResponse(['error' => 'Der Nextcloud App Store ist in dieser Instanz deaktiviert.'], 400);
			}
			try {
				$this->ncInstaller->downloadApp($appId);
				$this->ncInstaller->installApp($appId, false);
			} catch (\Throwable $e) {
				return new DataResponse(['error' => 'Installation fehlgeschlagen: ' . $e->getMessage()], 502);
			}
		}

		// Aktivierung: bestehende Gruppen nicht entfernen, eigene hinzufuegen
		$targetGroups = array_values(array_unique([...$state['groups'], ...$groupIds]));
		$arguments = ['app:enable'];
		foreach ($targetGroups as $groupId) {
			$arguments[] = '--groups=' . $groupId;
		}
		$arguments[] = $appId;
		$occ = $this->runOcc($arguments);
		if (!$occ['ok']) {
			return new DataResponse(['error' => 'Aktivierung fehlgeschlagen: ' . $occ['output']], 500);
		}
		return new DataResponse(['installed' => $appId, 'groups' => $targetGroups]);
	}

	// ------------------------------------------------------------- Eigene Apps

	/**
	 * Laedt eine eigene App als ZIP hoch (Ordner mit appinfo/info.xml),
	 * installiert sie nach custom_apps und aktiviert sie.
	 */
	public function upload(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		$file = $this->request->getUploadedFile('appzip');
		if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
			return new DataResponse(['error' => 'Bitte eine ZIP-Datei der App auswählen.'], 400);
		}
		if (($file['size'] ?? 0) < 1 || !is_uploaded_file((string)$file['tmp_name'])) {
			return new DataResponse(['error' => 'Die hochgeladene Datei ist leer.'], 400);
		}
		if (($file['size'] ?? 0) > 400 * 1024 * 1024) {
			return new DataResponse(['error' => 'Die App ist größer als 400 MB.'], 400);
		}
		$handle = fopen((string)$file['tmp_name'], 'rb');
		if ($handle === false) {
			return new DataResponse(['error' => 'Datei konnte nicht gelesen werden.'], 500);
		}
		$zipBytes = (string)stream_get_contents($handle);
		fclose($handle);

		try {
			$result = $this->installer->installFromZip($zipBytes);
		} catch (\RuntimeException $e) {
			return new DataResponse(['error' => 'Installation fehlgeschlagen: ' . $e->getMessage()], 400);
		}

		$occ = $this->runOcc(['app:enable', $result['appId']]);
		return new DataResponse([
			'appId' => $result['appId'],
			'version' => $result['version'],
			'previousVersion' => $result['previousVersion'],
			'backedUp' => $result['backedUp'],
			'occ' => $occ,
		]);
	}

	// ----------------------------------------------------- Nextcloud App Store

	/**
	 * Durchsucht den Nextcloud App Store (nur Admin). Bereits installierte
	 * Apps werden gefiltert.
	 */
	public function appstoreSearch(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		$query = mb_strtolower(trim((string)($this->request->getParam('q') ?? $this->jsonParam('q', ''))));
		$installed = array_column($this->installer->listAllApps(), 'id');

		$apps = [];
		foreach ($this->appFetcher->get() as $app) {
			$appId = (string)($app['id'] ?? '');
			if ($appId === '' || in_array($appId, $installed, true) || $this->appManager->getAppPath($appId) !== '') {
				continue;
			}
			$name = (string)($app['name'] ?? $appId);
			if ($query !== '' && !str_contains(mb_strtolower($name), $query) && !str_contains($appId, $query)) {
				continue;
			}
			$releases = $app['releases'] ?? [];
			$version = '';
			if (is_array($releases) && isset($releases[0]['version'])) {
				$version = (string)$releases[0]['version'];
			}
			$apps[] = [
				'id' => $appId,
				'name' => $name,
				'summary' => (string)($app['summary'] ?? ''),
				'version' => $version,
				'level' => (int)($app['level'] ?? 0),
				'certified' => ((int)($app['level'] ?? 0)) >= 100,
			];
			if (count($apps) >= 60) {
				break;
			}
		}
		return new DataResponse(['apps' => $apps]);
	}

	/**
	 * Installiert eine App aus dem Nextcloud App Store und aktiviert sie.
	 */
	public function appstoreInstall(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		$appId = trim((string)$this->jsonParam('appId', ''));
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			return new DataResponse(['error' => 'Ungültige App-ID.'], 400);
		}
		if (!$this->config->getSystemValueBool('appstoreenabled', true)) {
			return new DataResponse(['error' => 'Der Nextcloud App Store ist in dieser Instanz deaktiviert.'], 400);
		}
		try {
			$this->ncInstaller->downloadApp($appId);
			$this->ncInstaller->installApp($appId, true);
		} catch (\Throwable $e) {
			return new DataResponse(['error' => 'Installation fehlgeschlagen: ' . $e->getMessage()], 502);
		}
		return new DataResponse(['installed' => $appId]);
	}

	// ------------------------------------------------------------ Konfiguration

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
		}
		return new DataResponse([
			'userApps' => $this->userAppsMap(),
			'userInstallable' => $this->userInstallable(),
			'systemApps' => $this->systemApps(),
			'groups' => $this->allGroups(),
		]);
	}

	/**
	 * Speichert die grafisch gepflegte Konfiguration.
	 * @param array<string, list<string>>|null $userApps
	 * @param list<string>|null $systemApps
	 */
	public function setConfig(): DataResponse {
		try {
			$this->assertAdmin();
		} catch (\OCP\AppFramework\Http\Exception\ForbiddenException $e) {
			return new DataResponse(['error' => $e->getMessage()], 403);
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

		$userInstallable = $this->jsonParam('userInstallable', null);
		if (is_array($userInstallable)) {
			$clean = array_values(array_unique(array_filter(
				$userInstallable,
				static fn ($appId): bool => is_string($appId) && preg_match('/^[a-z0-9_]+$/', $appId)
			)));
			$this->config->setAppValue(Application::APP_ID, 'user_installable', json_encode($clean));
		}

		$systemApps = $this->jsonParam('systemApps', null);
		if (is_array($systemApps)) {
			$clean = array_values(array_unique(array_filter(
				$systemApps,
				static fn ($appId): bool => is_string($appId) && preg_match('/^[a-z0-9_]+$/', $appId)
			)));
			$this->config->setAppValue(Application::APP_ID, 'system_apps', json_encode($clean));
		}

		return new DataResponse(['ok' => true]);
	}
}
