<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitStore\Controller;

use OCA\AustitStore\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new \OCP\AppFramework\Http\Exception\ForbiddenException();
		}

		// Skripte/Stile ueber Util einbinden: Nextcloud liefert sie mit
		// CSP-Nonce und Version-Anhang; eigene <script>-Tags werden von der
		// Content-Security-Policy blockiert.
		Util::addScript(Application::APP_ID, 'store');
		Util::addStyle(Application::APP_ID, 'store');

		$admin = $this->groupManager->isAdmin($user->getUID());
		return new TemplateResponse(Application::APP_ID, 'main', [
			'isAdmin' => $admin,
			'storeIcon' => $this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'),
		]);
	}
}
