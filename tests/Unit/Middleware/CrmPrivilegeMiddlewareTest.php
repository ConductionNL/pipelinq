<?php

/**
 * CrmPrivilegeMiddleware answers a #[CrmPrivileged] method's refusal with the
 * same 401 and 403 bodies CrmPrivilegeCheck gives, and leaves unmarked methods
 * and other exceptions alone.
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Middleware
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Middleware;

use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivileged;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A controller double with one method of each shape and one unmarked method.
 */
final class CrmPrivilegeMiddlewareTestController {

	/**
	 * Default shape.
	 *
	 * @return void
	 */
	#[CrmPrivileged]
	public function errorShape(): void {
	}//end errorShape()

	/**
	 * Message shape.
	 *
	 * @return void
	 */
	#[CrmPrivileged(shape: CrmPrivileged::SHAPE_MESSAGE)]
	public function messageShape(): void {
	}//end messageShape()

	/**
	 * Translated shape.
	 *
	 * @return void
	 */
	#[CrmPrivileged(shape: CrmPrivileged::SHAPE_TRANSLATED)]
	public function translatedShape(): void {
	}//end translatedShape()

	/**
	 * Own bodies.
	 *
	 * @return void
	 */
	#[CrmPrivileged(unauthenticated: ['error' => 'notAuthenticated'], forbidden: ['error' => 'forbidden'])]
	public function ownBodies(): void {
	}//end ownBodies()

	/**
	 * No marker.
	 *
	 * @return void
	 */
	public function open(): void {
	}//end open()
}//end class

#[CoversClass(CrmPrivilegeMiddleware::class)]
#[CoversClass(CrmPrivilegeRefused::class)]
#[CoversClass(CrmPrivileged::class)]
#[UsesClass(CrmPrivilegeCheck::class)]
final class CrmPrivilegeMiddlewareTest extends TestCase {

	/**
	 * The middleware over a caller that is signed out, or signed in with or without the privilege.
	 *
	 * @param string|null $uid        The caller, null when signed out.
	 * @param bool        $privileged Whether the caller has the CRM privilege.
	 *
	 * @return CrmPrivilegeMiddleware
	 */
	private function middleware(?string $uid, bool $privileged): CrmPrivilegeMiddleware {
		$session = $this->createStub(type: IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createStub(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$policy = $this->createStub(type: ObjectOwnerAccessPolicy::class);
		$policy->method('isPrivileged')->willReturn($privileged);
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		return new CrmPrivilegeMiddleware(check: new CrmPrivilegeCheck(userSession: $session, policy: $policy), l10n: $l10n);
	}//end middleware()

	/**
	 * Each shape and caller with the answer CrmPrivilegeCheck gives.
	 *
	 * @return array<string, array{string, string|null, int, array<string, string>}>
	 */
	public static function refusals(): array {
		return [
			'error, signed out'          => ['errorShape', null, Http::STATUS_UNAUTHORIZED, ['error' => 'Authentication required']],
			'error, not privileged'      => ['errorShape', 'sanne', Http::STATUS_FORBIDDEN, ['error' => 'Forbidden']],
			'message, signed out'        => ['messageShape', null, Http::STATUS_UNAUTHORIZED, ['message' => 'Authentication required']],
			'message, not privileged'    => ['messageShape', 'sanne', Http::STATUS_FORBIDDEN, ['message' => 'Forbidden']],
			'translated, signed out'     => ['translatedShape', null, Http::STATUS_UNAUTHORIZED, ['error' => 'nl:Authentication required']],
			'translated, not privileged' => ['translatedShape', 'sanne', Http::STATUS_FORBIDDEN, ['error' => 'nl:Forbidden']],
			'own bodies, signed out'     => ['ownBodies', null, Http::STATUS_UNAUTHORIZED, ['error' => 'notAuthenticated']],
			'own bodies, not privileged' => ['ownBodies', 'sanne', Http::STATUS_FORBIDDEN, ['error' => 'forbidden']],
		];
	}//end refusals()

	/**
	 * A refused caller gets the check's answer in the method's shape.
	 *
	 * @param string              $method The controller method.
	 * @param string|null         $uid    The caller.
	 * @param int                 $status The expected status.
	 * @param array<string,string> $body  The expected body.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusedCallerGetsTheChecksAnswer(string $method, ?string $uid, int $status, array $body): void {
		$middleware = $this->middleware(uid: $uid, privileged: false);
		$controller = new CrmPrivilegeMiddlewareTestController();
		try {
			$middleware->beforeController($controller, $method);
			$this->fail(message: 'A refused caller must not reach the method.');
		} catch (CrmPrivilegeRefused $refused) {
			$response = $middleware->afterException($controller, $method, $refused);
		}

		$this->assertSame(expected: $status, actual: $response->getStatus());
		$this->assertSame(expected: $body, actual: $response->getData());
	}//end testARefusedCallerGetsTheChecksAnswer()

	/**
	 * A privileged caller, and any caller of an unmarked method, goes on.
	 *
	 * @return void
	 */
	public function testAPrivilegedCallerAndAnUnmarkedMethodGoOn(): void {
		$controller = new CrmPrivilegeMiddlewareTestController();
		$this->middleware(uid: 'admin', privileged: true)->beforeController($controller, 'errorShape');
		$this->middleware(uid: null, privileged: false)->beforeController($controller, 'open');
		$this->middleware(uid: null, privileged: false)->beforeController($controller, 'noSuchMethod');
		$this->addToAssertionCount(count: 3);
	}//end testAPrivilegedCallerAndAnUnmarkedMethodGoOn()

	/**
	 * Any other exception is thrown on unchanged.
	 *
	 * @return void
	 */
	public function testEveryOtherExceptionIsLeftAlone(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'boom');
		$this->middleware(uid: null, privileged: false)->afterException(new CrmPrivilegeMiddlewareTestController(), 'open', new RuntimeException('boom'));
	}//end testEveryOtherExceptionIsLeftAlone()
}//end class
