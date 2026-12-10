<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitStore\Tests\Controller;

use OC\App\AppStore\Fetcher\AppFetcher;
use OC\Installer;
use OCA\AustitStore\Controller\StoreController;
use OCA\AustitStore\Service\InstallerService;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

final class StoreControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private InstallerService&MockObject $installer;
	private IConfig&MockObject $config;
	private IAppManager&MockObject $appManager;
	private AppFetcher&MockObject $appFetcher;
	private Installer&MockObject $ncInstaller;
	private IURLGenerator&MockObject $urlGenerator;
	private array $appConfigValues;
	private array $userValues = [];

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->installer = $this->createMock(InstallerService::class);
		$this->config = $this->createMock(IConfig::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appFetcher = $this->createMock(AppFetcher::class);
		$this->ncInstaller = $this->createMock(Installer::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);

		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->method('getUserGroups')->willReturn([]);
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->appConfigValues = [
			'austit_store:user_apps' => '{"esign":[]}',
			'austit_store:system_apps' => '[]',
			'esign:enabled' => 'yes',
			'austit_tickets:enabled' => 'no',
		];
		$this->config->method('getAppValue')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->appConfigValues[$app . ':' . $key] ?? $default
		);
		$this->config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $app, string $key, string $default = ''): string => $this->userValues[$app . ':' . $key] ?? $default
		);
	}

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	private function controller(): StoreController {
		return new StoreController(
			$this->request,
			$this->userSession,
			$this->groupManager,
			$this->installer,
			$this->config,
			$this->appManager,
			$this->appFetcher,
			$this->ncInstaller,
			$this->urlGenerator,
		);
	}

	public function testAppsOnlyShowsReleasedAppsToUser(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->installer->method('listAllApps')->willReturn([
			['id' => 'esign', 'name' => 'eSign', 'version' => '1.0', 'summary' => '', 'categories' => [], 'enabled' => true, 'core' => false],
			['id' => 'austit_tickets', 'name' => 'Tickets', 'version' => '1.0', 'enabled' => true],
		]);
		$this->appManager->method('getAppPath')->willReturn('');

		$response = $this->controller()->apps();

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertFalse($data['isAdmin']);
		$this->assertSame(['esign'], array_column($data['apps'], 'id'));
	}

	public function testAppsIncludesFreigabeAndEnabledStateForAdmin(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->request->method('getParam')->willReturn(null);
		$this->installer->method('listAllApps')->willReturn([
			['id' => 'esign', 'name' => 'eSign', 'version' => '1.0', 'summary' => '', 'categories' => [], 'enabled' => true, 'core' => false],
			['id' => 'austit_tickets', 'name' => 'Tickets', 'version' => '1.0', 'enabled' => true],
		]);
		$this->appManager->method('getAppPath')->willReturn('');
		$group = $this->createMock(IGroup::class);
		$group->method('getGID')->willReturn('unternehmen');
		$group->method('getDisplayName')->willReturn('unternehmen');
		$this->groupManager->method('search')->willReturn([$group]);

		$response = $this->controller()->apps();

		$data = $response->getData();
		$this->assertTrue($data['isAdmin']);
		$this->assertSame([['id' => 'unternehmen', 'name' => 'unternehmen']], $data['groups']);
		$appsById = [];
		foreach ($data['apps'] as $app) {
			$appsById[$app['id']] = $app;
		}
		$this->assertSame([], $appsById['esign']['freigabe']);
		$this->assertNull($appsById['austit_tickets']['freigabe']);
		$this->assertTrue($appsById['esign']['enabled']);
		$this->assertFalse($appsById['austit_tickets']['enabled']);
	}

	public function testSetSelectionStoresPersonalChoiceOnly(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'esign',
			'selected' => true,
			default => null,
		});
		$this->installer->method('listAllApps')->willReturn([['id' => 'esign', 'name' => 'eSign', 'version' => '1.0', 'summary' => '', 'categories' => [], 'enabled' => true, 'core' => false]]);
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('alice', 'austit_store', 'disabled_apps', '[]');

		$response = $this->controller()->setSelection();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['appId' => 'esign', 'selected' => true], $response->getData());
	}

	public function testUserCannotSelectUnreleasedApp(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'austit_tickets',
			'selected' => true,
			default => null,
		});
		$this->installer->method('listAllApps')->willReturn([['id' => 'austit_tickets', 'name' => 'Tickets', 'version' => '1.0', 'enabled' => true]]);

		$response = $this->controller()->setSelection();

		$this->assertSame(403, $response->getStatus());
	}

	public function testSetConfigWithoutParametersChangesNothing(): void {
		$this->groupManager->method('isAdmin')->willReturn(true);
		$this->request->method('getParam')->willReturn(null);

		$this->config->expects($this->never())->method('setAppValue');

		$response = $this->controller()->setConfig();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['ok' => true], $response->getData());
	}

	public function testSelfInstallRejectedWithoutPermission(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'calendar',
			default => null,
		});

		$response = $this->controller()->selfInstall();

		$this->assertSame(403, $response->getStatus());
	}

	public function testNonAdminCannotEnableApps(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'esign',
			default => null,
		});

		$response = $this->controller()->enable();

		$this->assertSame(403, $response->getStatus());
	}
}
