<?php

/**
 * Tests for ClientCustomFieldPurgeJob.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\ClientCustomFieldPurgeJob;
use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The job clears as the administrator and then leaves the session empty.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
final class ClientCustomFieldPurgeJobTest extends TestCase {

	/**
	 * Run the job's protected run().
	 *
	 * @param ClientCustomFieldPurgeJob $job      The job.
	 * @param mixed                     $argument The argument.
	 *
	 * @return void
	 */
	private function runJob(ClientCustomFieldPurgeJob $job, mixed $argument): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * The job clears the field as the administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testItClearsAsTheAdministrator(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with('anouk')->willReturn($user);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->expects($this->exactly(2))->method('setUser')->willReturnCallback(
			static function (?IUser $set) use ($user): void {
				static $calls = 0;
				$calls++;
				self::assertSame($calls === 1 ? $user : null, $set);
			}
		);
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->expects($this->once())->method('purge')->with('oudId')->willReturn(30);

		$job = new ClientCustomFieldPurgeJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			service: $service,
			userManager: $users,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$this->runJob(job: $job, argument: ['key' => 'oudId', 'userId' => 'anouk']);
	}//end testItClearsAsTheAdministrator()

	/**
	 * Without the administrator nothing is cleared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function testWithoutTheAdministratorNothingIsCleared(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn(null);
		$service = $this->createMock(originalClassName: ClientCustomFieldServiceInterface::class);
		$service->expects($this->never())->method('purge');

		$job = new ClientCustomFieldPurgeJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			service: $service,
			userManager: $users,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$this->runJob(job: $job, argument: ['key' => 'oudId', 'userId' => 'gone']);
	}//end testWithoutTheAdministratorNothingIsCleared()
}//end class
