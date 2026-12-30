<?php

/**
 * CrmCallerGate tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\CrmCallerGate;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who a CRM call comes from, and the refusals for a caller who is not signed in or not privileged.
 */
#[CoversClass(\OCA\Pipelinq\Controller\CrmCallerGate::class)]
class CrmCallerGateTest extends TestCase {

	/**
	 * A gate for the given session user and privilege.
	 *
	 * @param string|null $uid        The signed-in account, or null for nobody.
	 * @param bool        $privileged Whether the policy counts the account as privileged.
	 *
	 * @return CrmCallerGate
	 */
	private function gate(?string $uid, bool $privileged=false): CrmCallerGate {
		$session = $this->createMock(originalClassName: IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$policy = $this->createMock(originalClassName: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);

		return new CrmCallerGate(userSession: $session, policy: $policy);
	}//end gate()

	/**
	 * The user id is the signed-in account, or null for nobody.
	 *
	 * @return void
	 */
	public function testTheUserIdIsTheSignedInAccount(): void {
		$this->assertSame(expected: 'alice', actual: $this->gate(uid: 'alice')->userId());
		$this->assertNull(actual: $this->gate(uid: null)->userId());
	}//end testTheUserIdIsTheSignedInAccount()

	/**
	 * A privileged caller gets their account back.
	 *
	 * @return void
	 */
	public function testAPrivilegedCallerGetsTheirAccountBack(): void {
		$this->assertSame(expected: 'alice', actual: $this->gate(uid: 'alice', privileged: true)->requirePrivilegedUserId());
	}//end testAPrivilegedCallerGetsTheirAccountBack()

	/**
	 * Nobody signed in is answered 401, a caller without the privilege 403.
	 *
	 * @return void
	 */
	public function testRefusalsAre401WithoutASessionAnd403WithoutThePrivilege(): void {
		$anonymous = $this->gate(uid: null, privileged: true)->requirePrivilegedUserId();
		$this->assertSame(expected: 401, actual: $anonymous->getStatus());
		$this->assertSame(expected: ['error' => 'Authentication required'], actual: $anonymous->getData());

		$plain = $this->gate(uid: 'bob', privileged: false)->requirePrivilegedUserId();
		$this->assertSame(expected: 403, actual: $plain->getStatus());
		$this->assertSame(expected: ['error' => 'Forbidden'], actual: $plain->getData());
	}//end testRefusalsAre401WithoutASessionAnd403WithoutThePrivilege()

	/**
	 * The unauthorized answer is a 401 on its own too.
	 *
	 * @return void
	 */
	public function testUnauthorizedIsA401(): void {
		$response = $this->gate(uid: 'alice')->unauthorized();

		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Authentication required'], actual: $response->getData());
	}//end testUnauthorizedIsA401()
}//end class
