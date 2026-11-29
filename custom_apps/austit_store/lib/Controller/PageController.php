<?php

declare(strict_types=1);

namespace OCA\AustitStore\Controller;

use OCA\AustitStore\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\App\IAppManager;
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
		private IAppManager $appManager,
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

		$admin = $this->groupManager->isAdmin($user->getUID());
		// Versions-Anhang verhindert, dass Browser nach Updates altes JS/CSS
		// aus dem Cache nutzen (sonst bleibt der Store beim Laden stehen).
		$version = rawurlencode($this->appManager->getAppVersion(Application::APP_ID));
		return new TemplateResponse(Application::APP_ID, 'main', [
			'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/store.css') . '?v=' . $version,
			'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/store.js') . '?v=' . $version,
			'isAdmin' => $admin,
			'storeIcon' => $this->urlGenerator->imagePath(Application::APP_ID, 'app.svg'),
		]);
	}
}
