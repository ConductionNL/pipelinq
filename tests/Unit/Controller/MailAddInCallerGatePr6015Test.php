<?php

/**
 * Unit tests for MailAddInCallerGate.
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

use OCA\Pipelinq\Controller\MailAddInCallerGate;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The caller check of the mail add-in pane.
 */
class MailAddInCallerGatePr6015Test extends TestCase
{

    /**
     * @var IRequest&MockObject
     */
    private IRequest $request;

    /**
     * @var IUserSession&MockObject
     */
    private IUserSession $session;

    /**
     * @var ObjectOwnerAccessPolicy&MockObject
     */
    private ObjectOwnerAccessPolicy $policy;

    /**
     * Build mocks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->request = $this->createMock(IRequest::class);
        $this->session = $this->createMock(IUserSession::class);
        $this->policy  = $this->createMock(ObjectOwnerAccessPolicy::class);
    }//end setUp()

    /**
     * Build the gate.
     *
     * @return MailAddInCallerGate
     */
    private function gate(): MailAddInCallerGate
    {
        return new MailAddInCallerGate($this->request, $this->session, $this->policy);
    }//end gate()

    /**
     * Sign a user in.
     *
     * @param string $uid The user id.
     *
     * @return void
     */
    private function signIn(string $uid): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn($uid);
        $this->session->method('getUser')->willReturn($user);
    }//end signIn()

    /**
     * Nobody signed in is a 401 and an empty uid.
     *
     * @return void
     */
    public function testNoUserIsUnauthorized(): void
    {
        $this->session->method('getUser')->willReturn(null);

        [$uid, $refusal] = $this->gate()->caller();
        $this->assertSame('', $uid);
        $this->assertSame(401, $refusal->getStatus());
        $this->assertSame(['error' => 'Sign in first.'], $refusal->getData());
    }//end testNoUserIsUnauthorized()

    /**
     * A session without an Authorization header (a ridden browser session) is a 403.
     *
     * @param string $header The Authorization header value.
     *
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('missingHeaderProvider')]
    public function testMissingAuthorizationHeaderIsForbidden(string $header): void
    {
        $this->signIn('alice');
        $this->request->method('getHeader')->with('Authorization')->willReturn($header);

        [$uid, $refusal] = $this->gate()->caller();
        $this->assertSame('', $uid);
        $this->assertSame(403, $refusal->getStatus());
        $this->assertSame(['error' => 'Send the app password of the add-in with this call.'], $refusal->getData());
    }//end testMissingAuthorizationHeaderIsForbidden()

    /**
     * Empty and blank header values.
     *
     * @return array<string, array{string}>
     */
    public static function missingHeaderProvider(): array
    {
        return [
            'empty' => [''],
            'blank' => ['   '],
        ];
    }//end missingHeaderProvider()

    /**
     * A signed-in user with credentials is the caller.
     *
     * @return void
     */
    public function testSignedInCallerWithHeaderIsAccepted(): void
    {
        $this->signIn('alice');
        $this->request->method('getHeader')->with('Authorization')->willReturn('Basic abc');

        $this->assertSame(['alice', null], $this->gate()->caller());
    }//end testSignedInCallerWithHeaderIsAccepted()

    /**
     * Adding contacts follows the CRM privilege policy.
     *
     * @return void
     */
    public function testMayAddContactsFollowsThePolicy(): void
    {
        $this->policy->method('isPrivileged')->willReturnMap(
            [
                ['alice', true],
                ['bob', false],
            ]
        );

        $this->assertTrue($this->gate()->mayAddContacts('alice'));
        $this->assertFalse($this->gate()->mayAddContacts('bob'));
    }//end testMayAddContactsFollowsThePolicy()
}//end class
