<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitUpdates\Job;

use OCA\AustitUpdates\Service\SelfUpdateService;
use OCP\BackgroundJob\QueuedJob;
use OCP\Server;

/**
 * Führt das austit-Updater-Skript im Hintergrund aus (git pull + occ
 * upgrade + App-Updates). Das Ergebnis landet in der App-Konfiguration,
 * die Admin-Seite zeigt es an.
 */
class UpdateJob extends QueuedJob {
	// Versuchspfade für das Updater-Skript, erst systemweit, dann im Repo
	private const SKRIPTE = [
		'/usr/local/bin/austit-updater',
		'/var/www/html/austit-dev/austit-updater.sh',
	];

	public function run(array $argument): void {
		$server = \OC::$SERVERROOT;
		$skript = '';
		foreach (self::SKRIPTE as $pfad) {
			if (is_file($pfad) && is_executable($pfad)) {
				$skript = $pfad;
				break;
			}
		}
		$service = Server::get(SelfUpdateService::class);

		if ($skript === '') {
			$service->finish('Fehler: Kein ausfuehrbares Updater-Skript gefunden (' . implode(' oder ', self::SKRIPTE) . '). Installation: siehe austit-dev/austit-updater.sh Kopf.');
			return;
		}

		$log = '/tmp/austit-selfupdate-' . time() . '.log';
		$prozess = proc_open(
			['bash', $skript, '--path', $server, '--quiet'],
			[1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
			$pipes
		);
		if (!is_resource($prozess)) {
			$service->finish('Fehler: Updater konnte nicht gestartet werden.');
			return;
		}
		proc_close($prozess);

		$ergebnis = (string)@file_get_contents($log);
		@unlink($log);
		$letzteZeile = '';
		foreach (array_reverse(explode("\n", trim($ergebnis))) as $zeile) {
			if (str_contains($zeile, 'Update abgeschlossen') || str_contains($zeile, 'UEBERSPRUNGEN') || str_contains($zeile, 'Aktuell')) {
				$letzteZeile = $zeile;
				break;
			}
		}
		$service->finish($letzteZeile !== '' ? $letzteZeile : 'Update-Lauf beendet. Details im Server-Log.');
	}
}
