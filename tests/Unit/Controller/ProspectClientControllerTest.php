<?php

/**
 * Tests for ProspectClientController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ProspectClientController;
use OCA\Pipelinq\Kernel\Contracts\ContactSyncServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ProspectDiscoveryServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Adding a prospect as a client goes through the contact-first create.
 */
class ProspectClientControllerTest extends TestCase {

	/**
	 * The contact-first create.
	 *
	 * @var ContactSyncServiceInterface&MockObject
	 */
	private ContactSyncServiceInterface $contactSync;

	/**
	 * The controller over one known prospect.
	 *
	 * @param bool $privileged Whether the user holds the CRM privilege.
	 *
	 * @return ProspectClientController
	 */
	private function controller(bool $privileged=true): ProspectClientController {
		$discovery = $this->createMock(ProspectDiscoveryServiceInterface::class);
		$discovery->method('discover')->willReturn(
			['prospects' => [['kvkNumber' => '12345678', 'tradeName' => 'Acme BV', 'address' => ['city' => 'Utrecht']]], 'total' => 1]
		);
		$this->contactSync = $this->createMock(ContactSyncServiceInterface::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('sales-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$policy = $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => $privileged, 'mayAccess' => $privileged]);
		$l10n   = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ProspectClientController(
			request: $this->createMock(IRequest::class),
			discoveryService: $discovery,
			contactSync: $this->contactSync,
			privilege: new CrmPrivilegeCheck($session, $policy),
			l10n: $l10n
		);
	}//end controller()

	/**
	 * A known prospect is created as a client organisation from its own fields.
	 *
	 * @return void
	 */
	public function testAKnownProspectBecomesAClient(): void {
		$controller = $this->controller();
		$this->contactSync->expects($this->once())->method('createWithContact')
			->with('client', ['name' => 'Acme BV', 'type' => 'organization', 'address' => 'Utrecht', 'notes' => 'KVK: 12345678'])
			->willReturn(['id' => 'c-1']);

		$response = $controller->create(kvk: '12345678');

		$this->assertSame(expected: [201, ['success' => true, 'object' => ['id' => 'c-1']]], actual: [$response->getStatus(), $response->getData()]);
	}//end testAKnownProspectBecomesAClient()

	/**
	 * A KVK number that is not in the results answers 404 and creates nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownProspectIsNotFound(): void {
		$controller = $this->controller();
		$this->contactSync->expects($this->never())->method('createWithContact');

		$this->assertSame(expected: 404, actual: $controller->create(kvk: '99999999')->getStatus());
		$this->assertSame(expected: 404, actual: $controller->create(kvk: '')->getStatus());
	}//end testAnUnknownProspectIsNotFound()

	/**
	 * A form the create refuses answers 400 with its reason.
	 *
	 * @return void
	 */
	public function testARefusedFormIsABadRequest(): void {
		$controller = $this->controller();
		$this->contactSync->method('createWithContact')->willThrowException(new \RuntimeException('duplicate'));

		$response = $controller->create(kvk: '12345678');

		$this->assertSame(expected: [400, ['error' => 'duplicate']], actual: [$response->getStatus(), $response->getData()]);
	}//end testARefusedFormIsABadRequest()

	/**
	 * A user without the CRM privilege is refused before anything is read or created.
	 *
	 * @return void
	 */
	public function testAUserWithoutTheCrmPrivilegeIsRefused(): void {
		$controller = $this->controller(privileged: false);
		$this->contactSync->expects($this->never())->method('createWithContact');

		$this->assertSame(expected: 403, actual: $controller->create(kvk: '12345678')->getStatus());
	}//end testAUserWithoutTheCrmPrivilegeIsRefused()
}//end class
