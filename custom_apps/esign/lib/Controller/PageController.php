<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\Esign\Controller;

use OCA\Esign\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Exception\ForbiddenException;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IURLGenerator $urlGenerator,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->groupManager->isAdmin($user->getUID())) {
			throw new ForbiddenException();
		}

		return new TemplateResponse(Application::APP_ID, 'main', [
			'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/style.css'),
			'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/admin.js'),
		]);
	}
}
