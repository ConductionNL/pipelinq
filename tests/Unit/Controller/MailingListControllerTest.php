<?php

/**
 * Unit tests for MailingListController.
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

use OCA\Pipelinq\Controller\MailingListController;
use OCA\Pipelinq\Kernel\Contracts\MailingListServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SubscriptionQueryServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The REST controller for mailing lists: the CRM gate and how each service result maps to a status.
 */
class MailingListControllerTest extends TestCase
{

    /**
     * @var MailingListServiceInterface&MockObject
     */
    private MailingListServiceInterface $lists;

    /**
     * @var SubscriptionQueryServiceInterface&MockObject
     */
    private SubscriptionQueryServiceInterface $queries;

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
        $this->lists   = $this->createMock(MailingListServiceInterface::class);
        $this->queries = $this->createMock(SubscriptionQueryServiceInterface::class);
        $this->session = $this->createMock(IUserSession::class);
        $this->policy  = $this->createMock(ObjectOwnerAccessPolicy::class);
    }//end setUp()

    /**
     * Build the controller over a request that answers the given parameters.
     *
     * @param array<string, mixed> $params The request parameters.
     *
     * @return MailingListController
     */
    private function controller(array $params=[]): MailingListController
    {
        $request = $this->createStub(IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default=null): mixed => ($params[$name] ?? $default)
        );

        return new MailingListController($request, $this->lists, $this->queries, $this->session, $this->policy);
    }//end controller()

    /**
     * Sign in a CRM user.
     *
     * @param string $uid The user id.
     *
     * @return void
     */
    private function asCrmUser(string $uid='alice'): void
    {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn($uid);
        $this->session->method('getUser')->willReturn($user);
        $this->policy->method('isPrivileged')->willReturn(true);
    }//end asCrmUser()

    /**
     * Signed out and unprivileged callers get the same 403 and nothing is read or written.
     *
     * @return void
     */
    public function testNonCrmCallersGetTheSame403(): void
    {
        $this->lists->expects($this->never())->method($this->anything());
        $this->queries->expects($this->never())->method($this->anything());

        $signedOut = $this->controller()->index();
        $this->assertSame(403, $signedOut->getStatus());
        $this->assertSame(['error' => 'Forbidden'], $signedOut->getData());

        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('bob');
        $this->session->method('getUser')->willReturn($user);
        $this->policy->method('isPrivileged')->willReturn(false);
        foreach ([$this->controller()->show('l1'), $this->controller()->create(), $this->controller()->update('l1'), $this->controller()->subscriptions('l1')] as $response) {
            $this->assertSame(403, $response->getStatus());
        }
    }//end testNonCrmCallersGetTheSame403()

    /**
     * The list is paged as asked.
     *
     * @return void
     */
    public function testIndexPassesPageAndLimit(): void
    {
        $this->asCrmUser();
        $this->lists->expects($this->once())->method('listMailingLists')->with(2, 5)
            ->willReturn(['data' => [['id' => 'l1']], 'pagination' => ['page' => 2]]);

        $response = $this->controller()->index(2, 5);

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['data' => [['id' => 'l1']], 'pagination' => ['page' => 2]], $response->getData());
    }//end testIndexPassesPageAndLimit()

    /**
     * One list is answered with its per-state counts, or a 404.
     *
     * @return void
     */
    public function testShowAnswersTheListWithCountsOr404(): void
    {
        $this->asCrmUser();
        $this->lists->method('getMailingListById')->willReturnMap([['l1', ['id' => 'l1']], ['gone', null]]);
        $this->queries->method('countsForList')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['l1'], array_slice($args, 0, count(['l1']))) ?? ['confirmed' => 3]));

        $found = $this->controller()->show('l1');
        $this->assertSame(['list' => ['id' => 'l1'], 'counts' => ['confirmed' => 3]], $found->getData());

        $missing = $this->controller()->show('gone');
        $this->assertSame(404, $missing->getStatus());
        $this->assertSame(['error' => 'Not found'], $missing->getData());
    }//end testShowAnswersTheListWithCountsOr404()

    /**
     * A list is created from the known fields only, as the caller, and answered with 201.
     *
     * @return void
     */
    public function testCreateKeepsOnlyKnownFieldsAndAnswers201(): void
    {
        $this->asCrmUser('alice');
        $this->lists->expects($this->once())->method('createMailingList')->with(
            ['name' => 'Newsletter', 'optInMode' => 'double', 'publicSignup' => true],
            'alice'
        )->willReturn(['list' => ['id' => 'l1']]);

        $response = $this->controller(
            ['name' => 'Newsletter', 'optInMode' => 'double', 'publicSignup' => 'yes', 'isAdmin' => 'true']
        )->create();

        $this->assertSame(201, $response->getStatus());
        $this->assertSame(['list' => ['id' => 'l1']], $response->getData());
    }//end testCreateKeepsOnlyKnownFieldsAndAnswers201()

    /**
     * A refused creation is a 400 naming the bad field.
     *
     * @return void
     */
    public function testCreateWithABadFieldIsA400(): void
    {
        $this->asCrmUser();
        $this->lists->method('createMailingList')->willReturn(['error' => 'optInMode is invalid']);

        $response = $this->controller(['name' => 'x', 'optInMode' => 'bogus'])->create();

        $this->assertSame(400, $response->getStatus());
        $this->assertSame(['error' => 'optInMode is invalid'], $response->getData());
    }//end testCreateWithABadFieldIsA400()

    /**
     * Only the fields the request carries are patched, and false-like signup values read as false.
     *
     * @return void
     */
    public function testUpdatePatchesOnlyWhatTheRequestCarries(): void
    {
        $this->asCrmUser();
        $this->lists->expects($this->once())->method('updateMailingList')
            ->with('l1', ['description' => 'New', 'publicSignup' => false])
            ->willReturn(['list' => ['id' => 'l1']]);

        $response = $this->controller(['description' => 'New', 'publicSignup' => 'false'])->update('l1');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['list' => ['id' => 'l1']], $response->getData());
    }//end testUpdatePatchesOnlyWhatTheRequestCarries()

    /**
     * An update of an unknown list is a 404 and any other service error a 400.
     *
     * @return void
     */
    public function testUpdateMapsServiceErrors(): void
    {
        $this->asCrmUser();
        $this->lists->method('updateMailingList')->willReturnOnConsecutiveCalls(
            ['error' => 'Not found'],
            ['error' => 'status is invalid']
        );

        $this->assertSame(404, $this->controller(['status' => 'x'])->update('gone')->getStatus());

        $bad = $this->controller(['status' => 'x'])->update('l1');
        $this->assertSame(400, $bad->getStatus());
        $this->assertSame(['error' => 'status is invalid'], $bad->getData());
    }//end testUpdateMapsServiceErrors()

    /**
     * The memberships come with the page envelope and the counts.
     *
     * @return void
     */
    public function testSubscriptionsCarryTheCounts(): void
    {
        $this->asCrmUser();
        $this->queries->expects($this->once())->method('listSubscriptionsForList')->with('l1', 3, 10)
            ->willReturn(['data' => [['id' => 's1']], 'pagination' => ['page' => 3]]);
        $this->queries->method('countsForList')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['l1'], array_slice($args, 0, count(['l1']))) ?? ['pending' => 1]));

        $response = $this->controller()->subscriptions('l1', 3, 10);

        $this->assertSame(
            ['data' => [['id' => 's1']], 'pagination' => ['page' => 3], 'counts' => ['pending' => 1]],
            $response->getData()
        );
    }//end testSubscriptionsCarryTheCounts()
}//end class
