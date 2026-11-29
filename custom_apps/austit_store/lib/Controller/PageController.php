<?php

declare(strict_types=1);

namespace OCA\AustitStore\Controller;

use OCA\AustitStore\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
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
		private IConfig $config,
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
		$groupManagers = json_decode($this->config->getAppValue(Application::APP_ID, 'group_managers', '{}'), true);
		$isGroupManager = is_array($groupManagers)
			&& isset($groupManagers[$user->getUID()])
			&& is_array($groupManagers[$user->getUID()])
			&& $groupManagers[$user->getUID()] !== [];
		$managedGroups = [];
		if ($isGroupManager) {
			foreach ($groupManagers[$user->getUID()] as $groupId) {
				$group = is_string($groupId) ? $this->groupManager->get($groupId) : null;
				if ($group !== null) {
					$managedGroups[] = ['id' => $groupId, 'name' => $group->getDisplayName()];
				}
			}
			$isGroupManager = $managedGroups !== [];
		}
		return new TemplateResponse(Application::APP_ID, 'main', [
			'cssUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'css/store.css'),
			'jsUrl' => $this->urlGenerator->linkTo(Application::APP_ID, 'js/store.js'),
			'isAdmin' => $admin,
			'isGroupManager' => $isGroupManager,
			'managedGroups' => $managedGroups,
		]);
	}
}
