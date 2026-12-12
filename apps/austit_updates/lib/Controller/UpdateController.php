<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitUpdates\Controller;

use OCA\AustitUpdates\AppInfo\Application;
use OCA\AustitUpdates\Service\ReleaseService;
use OCA\AustitUpdates\Service\SelfUpdateService;
use OCA\AustitUpdates\Service\UpdateAnalyzer;
use OCA\AustitUpdates\Service\UpstreamException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\ServerVersion;
use Psr\Log\LoggerInterface;

/**
 * Admin-only endpoints of the manual update check. Nothing is installed here.
 */
#[OpenAPI(scope: OpenAPI::SCOPE_ADMINISTRATION)]
class UpdateController extends Controller {
	public function __construct(
		IRequest $request,
		private ReleaseService $releaseService,
		private SelfUpdateService $selfUpdate,
		private UpdateAnalyzer $analyzer,
		private ServerVersion $serverVersion,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Self-update status: pending commits (upstream, app, security fixes
	 * from Dependabot), CI state and whether an update is running.
	 *
	 * @return JSONResponse<Http::STATUS_OK, array<string, mixed>, array{}>
	 *
	 * 200: Status of the self-update
	 */
	public function selfStatus(): JSONResponse {
		$status = $this->selfUpdate->status();
		$status['last'] = $this->selfUpdate->lastResult();
		return new JSONResponse($status);
	}

	/**
	 * Triggers the self-update in the background (only if commits are
	 * pending and the CI run on main was successful).
	 *
	 * @return JSONResponse<Http::STATUS_OK, array{started: bool}, array{}>|JSONResponse<Http::STATUS_CONFLICT, array{message: string}, array{}>
	 *
	 * 200: Update started (or nothing to do)
	 * 409: Update not possible
	 */
	public function selfRun(): JSONResponse {
		if ($this->selfUpdate->start()) {
			return new JSONResponse(['started' => true]);
		}
		$status = $this->selfUpdate->status();
		$message = 'Kein Update verfuegbar.';
		if ($status['running']) {
			$message = 'Ein Update laeuft bereits.';
		} elseif (($status['ci'] ?? '') === 'failure') {
			$message = 'Der letzte CI-Lauf auf main ist rot - Update wird nicht ausgerollt.';
		}
		return new JSONResponse(['message' => $message], Http::STATUS_CONFLICT);
	}

	/**
	 * Lists the available releases that are newer than the installed version
	 *
	 * @param bool $includePrereleases include prereleases in the list
	 * @return JSONResponse<Http::STATUS_OK, array{installedVersion: string, releases: list<mixed>}, array{}>|JSONResponse<Http::STATUS_BAD_GATEWAY, array{message: string}, array{}>
	 *
	 * 200: The releases that are newer than the installed version
	 */
	public function releases(bool $includePrereleases = false): JSONResponse {
		$installed = $this->serverVersion->getVersionString();
		try {
			return new JSONResponse([
				'installedVersion' => $installed,
				'releases' => $this->releaseService->getNewerReleases($installed, $includePrereleases),
			]);
		} catch (UpstreamException $e) {
			$this->logger->warning('Update check failed', ['exception' => $e]);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
		}
	}

	/**
	 * Compares a release version with the installed version
	 *
	 * @param string $version version of the release to analyze
	 * @return JSONResponse<Http::STATUS_OK, array<string, mixed>, array{}>|JSONResponse<Http::STATUS_BAD_REQUEST, array{message: string}, array{}>|JSONResponse<Http::STATUS_INTERNAL_SERVER_ERROR, array{message: string}, array{}>
	 *
	 * 200: The comparison of the release with the installed version
	 *
	 * 400: The version is invalid
	 */
	public function analyze(string $version): JSONResponse {
		try {
			return new JSONResponse($this->analyzer->analyze($this->serverVersion->getVersionString(), $version));
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (\RuntimeException $e) {
			$this->logger->error('Update analysis failed', ['exception' => $e]);
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
