<?php

/**
 * DemoUserFields: example records' user fields point at real accounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Demo;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCA\Pipelinq\Service\Demo\DemoUserFields;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Service\Demo\DemoUserFields::class)]
#[UsesClass(\OCA\Pipelinq\Service\Demo\ExampleUserAccounts::class)]
class DemoUserFieldsTest extends TestCase {

	/**
	 * The schemas the config loader answers.
	 *
	 * @var array<string, mixed>
	 */
	private const CONFIG = [
		'components' => [
			'schemas' => [
				'lead' => [
					'properties' => [
						'assignee' => ['type' => 'string', 'format' => 'user'],
						'watchers' => ['type' => 'array', 'items' => ['referenceType' => 'nextcloud-user']],
						'title'    => ['type' => 'string'],
					],
				],
			],
		],
	];

	/**
	 * The service, with `real` the only existing account.
	 *
	 * @param string|null          $actingUid Who is signed in, or null.
	 * @param array<string, mixed> $config    What the config loader answers.
	 *
	 * @return DemoUserFields
	 */
	private function fields(?string $actingUid, array $config = self::CONFIG): DemoUserFields {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($actingUid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($actingUid);
		}
		$session->method('getUser')->willReturn($user);

		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'real');

		$loader = $this->createMock(ConfigFileLoaderService::class);
		$loader->method('loadConfigurationFile')->willReturn($config);

		return new DemoUserFields($session, $users, $loader);
	}//end fields()

	/**
	 * Demo names become the signed-in user; real users and other fields stay;
	 * a record of an unknown schema is untouched.
	 *
	 * @return void
	 */
	public function testDemoNamesBecomeTheSignedInUser(): void {
		$objects = [
			['@self' => ['schema' => 'lead'], 'assignee' => 'jan.smit', 'watchers' => ['real', 'emma.bakker'], 'title' => 'jan.smit'],
			['@self' => ['schema' => 'lead'], 'assignee' => 'real'],
			['@self' => ['schema' => 'other'], 'assignee' => 'jan.smit'],
			['assignee' => 'jan.smit'],
		];

		$result = $this->fields('admin')->withRealUsers($objects);

		$this->assertSame(
			[
				['@self' => ['schema' => 'lead'], 'assignee' => 'admin', 'watchers' => ['real', 'admin'], 'title' => 'jan.smit'],
				['@self' => ['schema' => 'lead'], 'assignee' => 'real'],
				['@self' => ['schema' => 'other'], 'assignee' => 'jan.smit'],
				['assignee' => 'jan.smit'],
			],
			$result
		);
	}//end testDemoNamesBecomeTheSignedInUser()

	/**
	 * Without a signed-in user (occ), demo names are left out.
	 *
	 * @return void
	 */
	public function testWithoutASignedInUserDemoNamesAreLeftOut(): void {
		$result = $this->fields(null)->withRealUsers([
			['@self' => ['schema' => 'lead'], 'assignee' => 'jan.smit', 'watchers' => ['emma.bakker', 'real']],
		]);

		$this->assertSame([['@self' => ['schema' => 'lead'], 'watchers' => ['real']]], $result);
	}//end testWithoutASignedInUserDemoNamesAreLeftOut()

	/**
	 * A configuration without schemas leaves every record as it is.
	 *
	 * @return void
	 */
	public function testNoSchemasLeavesRecordsAlone(): void {
		$objects = [['@self' => ['schema' => 'lead'], 'assignee' => 'jan.smit']];
		$this->assertSame($objects, $this->fields('admin', [])->withRealUsers($objects));
	}//end testNoSchemasLeavesRecordsAlone()

	/**
	 * assign() takes the schemas and the account check directly.
	 *
	 * @return void
	 */
	public function testAssignUsesTheGivenCheck(): void {
		$result = $this->fields(null)->assign(
			objects: [['@self' => ['schema' => 's'], 'owner' => 'x']],
			schemas: ['s' => ['properties' => ['owner' => ['format' => 'username']]]],
			userExists: static fn (string $uid): bool => false,
			actingUid: 'me'
		);
		$this->assertSame([['@self' => ['schema' => 's'], 'owner' => 'me']], $result);
	}//end testAssignUsesTheGivenCheck()
}//end class
