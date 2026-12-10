<?php

// SPDX-FileCopyrightText: 2026 austit.de
// SPDX-License-Identifier: AGPL-3.0-or-later
// 
declare(strict_types=1);

namespace OCA\AustitTickets\Controller;

use OCA\AustitTickets\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IURLGenerator $urlGenerator,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	public function index(): TemplateResponse {
		return new TemplateResponse(Application::APP_ID, 'main', [
			'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/tickets.css'),
			'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/tickets.js'),
		]);
	}
}
