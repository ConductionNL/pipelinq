<?php

/**
 * Unit tests for AdministratorSetupStatus: who gets the setup status document.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Controller\SetupController;
use OCA\Pipelinq\Service\AdministratorSetupStatus;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\AdministratorSetupStatus::class)]
class AdministratorSetupStatusTest extends TestCase {

	/**
	 * Build the subject over a container holding the given services.
	 *
	 * @param IUser|null          $user       The signed-in user.
	 * @param bool                $isAdmin    Whether the group manager calls the user an admin.
	 * @param SetupController|null $controller The setup controller.
	 *
	 * @return AdministratorSetupStatus
	 */
	private function subject(?IUser $user, bool $isAdmin, ?SetupController $controller): AdministratorSetupStatus {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				IUserSession::class => $session,
				IGroupManager::class => $groups,
				SetupController::class => $controller ?? throw new RuntimeException('no controller'),
			}
		);

		return new AdministratorSetupStatus($container);
	}//end subject()

	/**
	 * A user object with a uid.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		return $user;
	}//end user()

	/**
	 * A controller answering the given response.
	 *
	 * @param DataResponse $response The answer of status().
	 *
	 * @return SetupController
	 */
	private function controller(DataResponse $response): SetupController {
		$controller = $this->createMock(SetupController::class);
		$controller->method('status')->willReturn($response);
		return $controller;
	}//end controller()

	/**
	 * A full administrator gets the status document.
	 *
	 * @return void
	 */
	public function testAdministratorGetsTheStatusDocument(): void {
		$subject = $this->subject($this->user(), true, $this->controller(new DataResponse(['configured' => false])));

		$this->assertSame(['configured' => false], $subject->forSignedInAdministrator());
	}//end testAdministratorGetsTheStatusDocument()

	/**
	 * Nobody signed in gets nothing.
	 *
	 * @return void
	 */
	public function testNobodySignedInGetsNull(): void {
		$subject = $this->subject(null, true, $this->controller(new DataResponse(['a' => 1])));

		$this->assertNull($subject->forSignedInAdministrator());
	}//end testNobodySignedInGetsNull()

	/**
	 * A user who is not a full administrator gets nothing.
	 *
	 * @return void
	 */
	public function testNonAdministratorGetsNull(): void {
		$subject = $this->subject($this->user(), false, $this->controller(new DataResponse(['a' => 1])));

		$this->assertNull($subject->forSignedInAdministrator());
	}//end testNonAdministratorGetsNull()

	/**
	 * An answer that is not a 200 gives nothing.
	 *
	 * @return void
	 */
	public function testNon200AnswerGivesNull(): void {
		$subject = $this->subject(
			$this->user(),
			true,
			$this->controller(new DataResponse(['error' => 'no'], Http::STATUS_FORBIDDEN))
		);

		$this->assertNull($subject->forSignedInAdministrator());
	}//end testNon200AnswerGivesNull()

	/**
	 * A failed read gives nothing instead of throwing.
	 *
	 * @return void
	 */
	public function testFailedReadGivesNull(): void {
		$subject = $this->subject($this->user(), true, null);

		$this->assertNull($subject->forSignedInAdministrator());
	}//end testFailedReadGivesNull()
}//end class
