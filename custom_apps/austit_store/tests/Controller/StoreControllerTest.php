<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 austit.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AustitStore\Tests\Controller;

use OCA\AustitStore\Controller\StoreController;
use OCA\AustitStore\Service\GitHubService;
use OCA\AustitStore\Service\InstallerService;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

final class StoreControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;
	private GitHubService&MockObject $github;
	private InstallerService&MockObject $installer;
	private IConfig&MockObject $config;
	private array $appConfigValues;

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->github = $this->createMock(GitHubService::class);
		$this->installer = $this->createMock(InstallerService::class);
		$this->config = $this->createMock(IConfig::class);

		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->userSession->method('getUser')->willReturn($this->user('alice'));
		$this->appConfigValues = [
			'austit_store:user_apps' => '{"esign":[]}',
			'austit_store:system_apps' => '[]',
		];
		$this->config->method('getAppValue')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->appConfigValues[$app . ':' . $key] ?? $default
		);
	}

	public function testUserSelectionIsStoredWithoutChangingInstanceAppState(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'esign',
			'selected' => true,
			default => null,
		});
		$this->installer->method('listCustomApps')->willReturn([['id' => 'esign', 'name' => 'eSign', 'version' => '1.0']]);
		$this->config->method('getUserValue')->willReturn('[]');
		$this->config->expects($this->once())
			->method('setUserValue')
			->with('alice', 'austit_store', 'selected_apps', '["esign"]');

		$response = $this->controller()->setSelection();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['appId' => 'esign', 'selected' => true], $response->getData());
	}

	public function testUserCannotDeselectSystemApp(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'files',
			'selected' => false,
			default => null,
		});
		$this->appConfigValues = array_replace($this->appConfigValues, [
			'austit_store:system_apps' => '["files"]',
			'austit_store:user_apps' => '{}',
		]);
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller()->setSelection();

		$this->assertSame(403, $response->getStatus());
	}

	public function testUserCannotSelectAnAppRestrictedToAnotherGroup(): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'appId' => 'esign',
			'selected' => true,
			default => null,
		});
		$this->appConfigValues['austit_store:user_apps'] = '{"esign":["staff"]}';
		$this->groupManager->method('getUserGroups')->willReturn([]);
		$this->config->expects($this->never())->method('setUserValue');

		$response = $this->controller()->setSelection();

		$this->assertSame(403, $response->getStatus());
	}

	public function testNonAdminCannotInstallApps(): void {
		$this->github->expects($this->never())->method('downloadZipball');
		$this->installer->expects($this->never())->method('installFromZip');

		$response = $this->controller()->install();

		$this->assertSame(403, $response->getStatus());
	}

	public function testGroupManagerCannotInstallFromUnapprovedRepository(): void {
		$this->appConfigValues['austit_store:group_managers'] = '{"alice":["class-a"]}';
		$this->groupManager->method('get')->with('class-a')->willReturn($this->createMock(IGroup::class));
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'repo' => 'Austitdev/Unapproved',
			'groups' => ['class-a'],
			default => null,
		});
		$this->github->expects($this->never())->method('downloadZipball');
		$this->installer->expects($this->never())->method('installFromZip');

		$response = $this->controller()->install();

		$this->assertSame(403, $response->getStatus());
	}

	public function testGroupManagerCannotInstallForUnassignedGroup(): void {
		$this->appConfigValues['austit_store:group_managers'] = '{"alice":["class-a"]}';
		$this->appConfigValues['austit_store:approved_repos'] = '["Austitdev/Approved"]';
		$this->groupManager->method('get')->with('class-a')->willReturn($this->createMock(IGroup::class));
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'repo' => 'Austitdev/Approved',
			'groups' => ['class-b'],
			default => null,
		});
		$this->github->expects($this->never())->method('downloadZipball');
		$this->installer->expects($this->never())->method('installFromZip');

		$response = $this->controller()->install();

		$this->assertSame(403, $response->getStatus());
	}

	public function testGroupManagerCannotUpdateAppEnabledOutsideManagedGroups(): void {
		$this->appConfigValues = array_replace($this->appConfigValues, [
			'austit_store:group_managers' => '{"alice":["class-a"]}',
			'austit_store:approved_repos' => '["Austitdev/Approved"]',
			'austit_store:user_apps' => '{"esign":["class-a"]}',
			'esign:enabled' => '["other-group"]',
		]);
		$this->groupManager->method('get')->with('class-a')->willReturn($this->createMock(IGroup::class));
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'repo' => 'Austitdev/Approved',
			'groups' => ['class-a'],
			default => null,
		});
		$this->github->method('listRepos')->willReturn([[
			'name' => 'Approved',
			'full_name' => 'Austitdev/Approved',
			'description' => '',
			'updated_at' => '',
			'private' => false,
			'default_branch' => 'main',
		]]);
		$this->github->method('downloadZipball')->with('Austitdev', 'Approved', 'main')->willReturn('zip-bytes');
		$this->installer->method('inspectZip')->with('zip-bytes')->willReturn(['appId' => 'esign', 'version' => '1.0']);
		$this->installer->expects($this->never())->method('installFromZip');

		$response = $this->controller()->install();

		$this->assertSame(403, $response->getStatus());
	}

	public function testGroupManagerCannotInstallAppApprovedForAllUsers(): void {
		$this->appConfigValues = array_replace($this->appConfigValues, [
			'austit_store:group_managers' => '{"alice":["class-a"]}',
			'austit_store:approved_repos' => '["Austitdev/Approved"]',
			'austit_store:user_apps' => '{"esign":[]}',
		]);
		$this->groupManager->method('get')->with('class-a')->willReturn($this->createMock(IGroup::class));
		$this->request->method('getParam')->willReturnCallback(static fn (string $key): mixed => match ($key) {
			'repo' => 'Austitdev/Approved',
			'groups' => ['class-a'],
			default => null,
		});
		$this->github->method('listRepos')->willReturn([[
			'name' => 'Approved',
			'full_name' => 'Austitdev/Approved',
			'description' => '',
			'updated_at' => '',
			'private' => false,
			'default_branch' => 'main',
		]]);
		$this->github->method('downloadZipball')->with('Austitdev', 'Approved', 'main')->willReturn('zip-bytes');
		$this->installer->method('inspectZip')->with('zip-bytes')->willReturn(['appId' => 'esign', 'version' => '1.0']);
		$this->installer->expects($this->never())->method('installFromZip');

		$response = $this->controller()->install();

		$this->assertSame(403, $response->getStatus());
	}

	private function controller(): StoreController {
		return new StoreController(
			$this->request,
			$this->userSession,
			$this->groupManager,
			$this->github,
			$this->installer,
			$this->config,
		);
	}

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}
}
