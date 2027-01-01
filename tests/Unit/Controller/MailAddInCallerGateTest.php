<?php

/**
 * MailAddInCallerGate tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\MailAddInCallerGate;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who a mail add-in call comes from: a signed-in user who sent the add-in's app password.
 */
#[CoversClass(\OCA\Pipelinq\Controller\MailAddInCallerGate::class)]
class MailAddInCallerGateTest extends TestCase {

	/**
	 * A gate for the given session user, Authorization header and privilege.
	 *
	 * @param string|null $uid        The signed-in account, or null for nobody.
	 * @param string      $header     The Authorization header of the call.
	 * @param bool        $privileged Whether the policy counts the account as privileged.
	 *
	 * @return MailAddInCallerGate
	 */
	private function gate(?string $uid, string $header='', bool $privileged=false): MailAddInCallerGate {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['Authorization'], array_slice($args, 0, count(['Authorization']))) ?? $header));
		$session = $this->createMock(type: IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$policy = $this->createMock(type: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);

		return new MailAddInCallerGate(request: $request, userSession: $session, policy: $policy);
	}//end gate()

	/**
	 * A signed-in user who sent an Authorization header is the caller, with no refusal.
	 *
	 * @return void
	 */
	public function testASignedInCallerWithTheAppPasswordIsAccepted(): void {
		[$uid, $refusal] = $this->gate(uid: 'alice', header: 'Basic abc')->caller();

		$this->assertSame(expected: 'alice', actual: $uid);
		$this->assertNull(actual: $refusal);
	}//end testASignedInCallerWithTheAppPasswordIsAccepted()

	/**
	 * Nobody signed in is answered 401 and no account.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsAnswered401(): void {
		[$uid, $refusal] = $this->gate(uid: null, header: 'Basic abc')->caller();

		$this->assertSame(expected: '', actual: $uid);
		$this->assertSame(expected: 401, actual: $refusal->getStatus());
		$this->assertSame(expected: ['error' => 'Sign in first.'], actual: $refusal->getData());
	}//end testNobodySignedInIsAnswered401()

	/**
	 * A signed-in user whose call carries no Authorization header, or a blank one, is answered 403.
	 *
	 * @return void
	 */
	public function testAMissingOrBlankAuthorizationHeaderIsAnswered403(): void {
		foreach (['', '   '] as $header) {
			[$uid, $refusal] = $this->gate(uid: 'alice', header: $header)->caller();

			$this->assertSame(expected: '', actual: $uid);
			$this->assertSame(expected: 403, actual: $refusal->getStatus());
			$this->assertSame(expected: ['error' => 'Send the app password of the add-in with this call.'], actual: $refusal->getData());
		}
	}//end testAMissingOrBlankAuthorizationHeaderIsAnswered403()

	/**
	 * Adding contacts follows the owner-access policy.
	 *
	 * @return void
	 */
	public function testAddingContactsFollowsThePolicy(): void {
		$this->assertTrue(condition: $this->gate(uid: 'alice', privileged: true)->mayAddContacts(uid: 'alice'));
		$this->assertFalse(condition: $this->gate(uid: 'bob', privileged: false)->mayAddContacts(uid: 'bob'));
	}//end testAddingContactsFollowsThePolicy()
}//end class
