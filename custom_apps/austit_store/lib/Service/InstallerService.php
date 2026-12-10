<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitStore\Service;

use OCP\Files\AppData\AppDataNotFoundException;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

/**
 * Installiert Nextcloud-Apps aus einem GitHub-Zipball nach custom_apps:
 * Zip entpacken, Ordner mit appinfo/info.xml finden, App-ID validieren,
 * bestehende Version sichern, neue Version kopieren.
 */
class InstallerService {
	public function __construct(private IAppData $appData) {
	}

	/**
	 * Liest App-ID und Version aus einem Zipball, ohne etwas zu installieren.
	 * Nuetzlich fuer den Versionsabgleich vor einer Aktualisierung.
	 *
	 * @return array{appId: string, version: string}
	 */
	public function inspectZip(string $zipBytes): array {
		if (!class_exists(\ZipArchive::class)) {
			throw new \RuntimeException('PHP-Erweiterung „zip“ fehlt auf dem Server.');
		}

		$tmpZip = tempnam(sys_get_temp_dir(), 'austitstore_') . '.zip';
		$tmpDir = tempnam(sys_get_temp_dir(), 'austitstore_');
		if (file_exists($tmpDir)) {
			unlink($tmpDir);
		}
		file_put_contents($tmpZip, $zipBytes);

		try {
			$zip = new \ZipArchive();
			if ($zip->open($tmpZip) !== true) {
				throw new \RuntimeException('Zip-Archiv konnte nicht geöffnet werden.');
			}
			if (!$zip->extractTo($tmpDir)) {
				$zip->close();
				throw new \RuntimeException('Zip-Archiv konnte nicht entpackt werden.');
			}
			$zip->close();

			$appDir = $this->findAppDir($tmpDir);
			if ($appDir === null) {
				throw new \RuntimeException('Im Zip wurde keine Nextcloud-App gefunden (appinfo/info.xml fehlt).');
			}
			return $this->readAppInfo($appDir);
		} finally {
			@unlink($tmpZip);
			if (isset($tmpDir) && is_dir($tmpDir)) {
				$this->rrmdir($tmpDir);
			}
		}
	}

	/**
	 * @return array{appId: string, version: string, previousVersion: string, backedUp: bool}
	 */
	public function installFromZip(string $zipBytes): array {
		if (!class_exists(\ZipArchive::class)) {
			throw new \RuntimeException('PHP-Erweiterung „zip“ fehlt auf dem Server.');
		}

		$tmpZip = tempnam(sys_get_temp_dir(), 'austitstore_') . '.zip';
		$tmpDir = tempnam(sys_get_temp_dir(), 'austitstore_');
		if (file_exists($tmpDir)) {
			unlink($tmpDir);
		}
		file_put_contents($tmpZip, $zipBytes);

		try {
			$zip = new \ZipArchive();
			if ($zip->open($tmpZip) !== true) {
				throw new \RuntimeException('Zip-Archiv konnte nicht geöffnet werden.');
			}
			if (!$zip->extractTo($tmpDir)) {
				$zip->close();
				throw new \RuntimeException('Zip-Archiv konnte nicht entpackt werden.');
			}
			$zip->close();

			// App-Ordner suchen: enthaelt appinfo/info.xml (auch in Unterverzeichnissen, Tiefe 3)
			$appDir = $this->findAppDir($tmpDir);
			if ($appDir === null) {
				throw new \RuntimeException('Im Zip wurde keine Nextcloud-App gefunden (appinfo/info.xml fehlt).');
			}

			$info = $this->readAppInfo($appDir);
			$appId = $info['appId'];
			$version = $info['version'];

			$customAppsDir = \OC::$SERVERROOT . '/custom_apps';
			if (!is_dir($customAppsDir)) {
				throw new \RuntimeException('custom_apps-Verzeichnis nicht gefunden: ' . $customAppsDir);
			}
			if (!is_writable($customAppsDir)) {
				throw new \RuntimeException('custom_apps ist nicht beschreibbar (Webserver-Benutzer prüfen).');
			}

			$target = $customAppsDir . '/' . $appId;
			$backedUp = false;
			$previousVersion = '';
			if (is_dir($target)) {
				foreach ($this->listCustomApps() as $installed) {
					if ($installed['id'] === $appId) {
						$previousVersion = $installed['version'];
						break;
					}
				}
				$this->backupApp($appId);
				$this->rrmdir($target);
				$backedUp = true;
			}

			if (!@rename($appDir, $target)) {
				// Fallback fuer cross-device rename
				$this->rcopy($appDir, $target);
			}

			@chmod($target, 0750);
			return [
				'appId' => $appId,
				'version' => $version,
				'previousVersion' => $previousVersion,
				'backedUp' => $backedUp,
			];
		} finally {
			@unlink($tmpZip);
			if (isset($tmpDir) && is_dir($tmpDir)) {
				$this->rrmdir($tmpDir);
			}
		}
	}

	/**
	 * @return array<int, array{id: string, name: string, version: string, enabled: bool}>
	 */
	public function listCustomApps(): array {
		return $this->listAppsInDir(\OC::$SERVERROOT . '/custom_apps', false);
	}

	/**
	 * Alle installierten Apps: eigene (custom_apps) und die vorinstallierten
	 * Nextcloud-Apps (apps/). Letztere tragen core=true und koennen im Store
	 * nicht entfernt werden - nur aktivieren/deaktivieren und freigeben.
	 */
	public function listAllApps(): array {
		return [
			...$this->listAppsInDir(\OC::$SERVERROOT . '/apps', true),
			...$this->listCustomApps(),
		];
	}

	/**
	 * @return list<array{id: string, name: string, version: string, summary: string, categories: list<string>, enabled: bool, core: bool}>
	 */
	private function listAppsInDir(string $dir, bool $core): array {
		$result = [];
		if (!is_dir($dir)) {
			return $result;
		}
		foreach (glob($dir . '/*/appinfo/info.xml') ?: [] as $infoPath) {
			$info = @simplexml_load_file($infoPath);
			if ($info === null || !isset($info->id)) {
				continue;
			}
			$summary = trim((string)($info->summary ?? ''));
			if ($summary === '') {
				// Fallback: Anfang der Beschreibung
				$desc = trim((string)($info->description ?? ''));
				$summary = mb_substr($desc, 0, 160);
			}
			$categories = [];
			foreach (($info->category ?? []) as $category) {
				$categories[] = trim((string)$category);
			}
			$result[] = [
					'id' => trim((string)$info->id),
					'name' => trim((string)($info->name ?? $info->id)),
					'version' => trim((string)($info->version ?? '')),
					'summary' => $summary,
					'categories' => array_values(array_unique(array_filter($categories))),
					'enabled' => true,
					'core' => $core,
					];
		}
		return $result;
	}

	public function getInstalledVersion(string $appId): string {
		foreach ($this->listCustomApps() as $app) {
			if ($app['id'] === $appId) {
				return $app['version'];
			}
		}
		return '';
	}

	public function removeApp(string $appId): void {
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			throw new \RuntimeException('Ungültige App-ID.');
		}
		$target = \OC::$SERVERROOT . '/custom_apps/' . $appId;
		if (!is_dir($target)) {
			throw new \RuntimeException('App ist nicht installiert.');
		}
		$this->backupApp($appId);
		$this->rrmdir($target);
	}

	private function findAppDir(string $dir): ?string {
		$appDir = null;
		$check = static function (string $dir, int $depth) use (&$check, &$appDir): void {
			if ($appDir !== null || $depth > 3) {
				return;
			}
			if (is_file($dir . '/appinfo/info.xml')) {
				$appDir = $dir;
				return;
			}
			foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
					$check($sub, $depth + 1);
			}
		};
		$check($dir, 0);
		return $appDir;
	}

	/**
	 * @return array{appId: string, version: string}
	 */
	private function readAppInfo(string $appDir): array {
		$info = simplexml_load_file($appDir . '/appinfo/info.xml');
		if ($info === null || !isset($info->id)) {
			throw new \RuntimeException('appinfo/info.xml ist ungültig.');
		}
		$appId = trim((string)$info->id);
		$version = trim((string)($info->version ?? ''));
		if (!preg_match('/^[a-z0-9_]+$/', $appId)) {
			throw new \RuntimeException('Ungültige App-ID: ' . $appId);
		}
		return ['appId' => $appId, 'version' => $version];
	}

	private function backupApp(string $appId): void {
		try {
			$folder = $this->appData->getFolder('backups');
		} catch (AppDataNotFoundException $e) {
			try {
				$folder = $this->appData->newFolder('backups');
			} catch (NotPermittedException $e) {
				return;
			}
		}
		$target = \OC::$SERVERROOT . '/custom_apps/' . $appId;
		if (!is_dir($target)) {
			return;
		}
		$zip = new \ZipArchive();
		$tmpZip = tempnam(sys_get_temp_dir(), 'austitstore_bak_') . '.zip';
		if ($zip->open($tmpZip, \ZipArchive::CREATE) !== true) {
			@unlink($tmpZip);
			return;
		}
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($target, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ($files as $file) {
			/** @var \SplFileInfo $file */
			$zip->addFile($file->getPathname(), $appId . '/' . substr($file->getPathname(), strlen($target) + 1));
		}
		$zip->close();
		try {
			$folder->newFile($appId . '-' . date('Ymd-His') . '.zip', (string)file_get_contents($tmpZip));
		} catch (NotFoundException | NotPermittedException $e) {
			// Backup optional
		}
		@unlink($tmpZip);
	}

	private function rrmdir(string $dir): void {
		if (!is_dir($dir)) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($items as $item) {
			/** @var \SplFileInfo $item */
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}
		@rmdir($dir);
	}

	private function rcopy(string $src, string $dst): void {
		@mkdir($dst, 0750, true);
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ($items as $item) {
			/** @var \SplFileInfo $item */
			$from = $item->getPathname();
			$to = $dst . substr($from, strlen($src));
			if ($item->isDir()) {
				@mkdir($to, 0750, true);
			} else {
				@copy($from, $to);
			}
		}
	}
}
