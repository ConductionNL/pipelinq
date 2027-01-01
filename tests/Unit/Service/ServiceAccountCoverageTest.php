<?php

/**
 * Coverage tests for the ServiceAccount base class's group handling.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Pipelinq\Service\ServiceAccount;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for ensureGroup() and assign() when the group cannot be created.
 */
#[CoversClass(\OCA\Pipelinq\Service\ServiceAccount::class)]
class ServiceAccountCoverageTest extends TestCase {
	/**
	 * Build a concrete service account over the given group manager and logger.
	 *
	 * @param IGroupManager   $groups    The group manager.
	 * @param LoggerInterface $logger    The logger.
	 * @param IUserManager    $users     The user manager.
	 * @param IAppConfig|null $appConfig The app config, or a mock.
	 *
	 * @return ServiceAccount
	 */
	private function account(IGroupManager $groups, LoggerInterface $logger, ?IUserManager $users = null, ?IAppConfig $appConfig = null): ServiceAccount {
		return new class(
			($appConfig ?? $this->createMock(IAppConfig::class)),
			($users ?? $this->createMock(IUserManager::class)),
			$groups,
			$this->createMock(IUserSession::class),
			$logger,
		) extends ServiceAccount {
			/**
			 * @return string The config key.
			 */
			protected function configKey(): string {
				return 'test_service_account';
			}

			/**
			 * @return string The group.
			 */
			public function group(): string {
				return 'pipelinq-test-service';
			}

			/**
			 * @param string $userId The user.
			 * @param string $reason The reason.
			 *
			 * @return never
			 */
			protected function refuse(string $userId, string $reason): never {
				throw new RuntimeException($reason);
			}
		};
	}//end account()

	/**
	 * An existing group is returned as it is, without creating one.
	 *
	 * @return void
	 */
	public function testEnsureGroupReturnsTheExistingGroup(): void {
		$group = $this->createMock(IGroup::class);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['pipelinq-test-service'], array_slice($args, 0, count(['pipelinq-test-service']))) ?? $group));
		$groups->expects($this->never())->method('createGroup');

		$this->assertSame($group, $this->account(groups: $groups, logger: $this->createMock(LoggerInterface::class))->ensureGroup());
	}//end testEnsureGroupReturnsTheExistingGroup()

	/**
	 * A group that cannot be created is logged, and assigning an account then
	 * refuses without storing the account.
	 *
	 * @return void
	 */
	public function testAssignRefusesWhenTheGroupCannotBeCreated(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn(null);
		$groups->method('createGroup')->willThrowException(new RuntimeException('backend read-only'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Pipelinq: could not create a service group',
			['app' => 'pipelinq', 'group' => 'pipelinq-test-service', 'exception' => 'backend read-only']
		);
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['svc'], array_slice($args, 0, count(['svc']))) ?? $user));
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The group pipelinq-test-service could not be created.');

		$this->account(groups: $groups, logger: $logger, users: $users, appConfig: $appConfig)->assign(userId: ' svc ');
	}//end testAssignRefusesWhenTheGroupCannotBeCreated()
}//end class
