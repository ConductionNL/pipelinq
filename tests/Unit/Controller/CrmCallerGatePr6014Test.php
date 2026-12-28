<?php

/**
 * Unit tests for CrmCallerGate.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\CrmCallerGate;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The caller check of the blast, segment and template controllers.
 */
class CrmCallerGatePr6014Test extends TestCase
{

    /**
     * @var IUserSession&MockObject
     */
    private IUserSession $session;

    /**
     * @var ObjectOwnerAccessPolicy&MockObject
     */
    private ObjectOwnerAccessPolicy $policy;

    /**
     * Build the gate over mocks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->session = $this->createMock(IUserSession::class);
        $this->policy  = $this->createMock(ObjectOwnerAccessPolicy::class);
    }//end setUp()

    /**
     * Sign a user in, or nobody.
     *
     * @param string|null $uid The user id.
     *
     * @return void
     */
    private function signIn(?string $uid): void
    {
        $user = null;
        if ($uid !== null) {
            $user = $this->createMock(IUser::class);
            $user->method('getUID')->willReturn($uid);
        }

        $this->session->method('getUser')->willReturn($user);
    }//end signIn()

    /**
     * Build the gate.
     *
     * @return CrmCallerGate
     */
    private function gate(): CrmCallerGate
    {
        return new CrmCallerGate($this->session, $this->policy);
    }//end gate()

    /**
     * The user id is returned, or null without a session user.
     *
     * @return void
     */
    public function testUserIdIsNullWithoutUser(): void
    {
        $this->signIn(null);
        $this->assertNull($this->gate()->userId());
    }//end testUserIdIsNullWithoutUser()

    /**
     * A signed-in user has an id.
     *
     * @return void
     */
    public function testUserIdIsTheSessionUid(): void
    {
        $this->signIn('alice');
        $this->assertSame('alice', $this->gate()->userId());
    }//end testUserIdIsTheSessionUid()

    /**
     * No user is a 401 and the policy is not asked.
     *
     * @return void
     */
    public function testNoUserIsUnauthorizedWithoutAskingThePolicy(): void
    {
        $this->signIn(null);
        $this->policy->expects($this->never())->method('isPrivileged');

        $result = $this->gate()->requirePrivilegedUserId();
        $this->assertInstanceOf(JSONResponse::class, $result);
        $this->assertSame(401, $result->getStatus());
        $this->assertSame(['error' => 'Authentication required'], $result->getData());
    }//end testNoUserIsUnauthorizedWithoutAskingThePolicy()

    /**
     * A user without CRM privilege is a 403.
     *
     * @return void
     */
    public function testUnprivilegedUserIsForbidden(): void
    {
        $this->signIn('bob');
        $this->policy->method('isPrivileged')->with(uid: 'bob')->willReturn(false);

        $result = $this->gate()->requirePrivilegedUserId();
        $this->assertInstanceOf(JSONResponse::class, $result);
        $this->assertSame(403, $result->getStatus());
        $this->assertSame(['error' => 'Forbidden'], $result->getData());
    }//end testUnprivilegedUserIsForbidden()

    /**
     * A privileged user gets their id back.
     *
     * @return void
     */
    public function testPrivilegedUserGetsTheirId(): void
    {
        $this->signIn('carol');
        $this->policy->method('isPrivileged')->with(uid: 'carol')->willReturn(true);

        $this->assertSame('carol', $this->gate()->requirePrivilegedUserId());
    }//end testPrivilegedUserGetsTheirId()
}//end class
