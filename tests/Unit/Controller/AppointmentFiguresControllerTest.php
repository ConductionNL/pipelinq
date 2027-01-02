<?php

/**
 * Unit tests for AppointmentFiguresController.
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

use OCA\Pipelinq\Controller\AppointmentFiguresController;
use OCA\Pipelinq\Kernel\Contracts\BookingFiguresServiceInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\AppointmentFiguresReader;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The service and resource figures answer only a signed-in, CRM-privileged caller.
 */
class AppointmentFiguresControllerTest extends TestCase
{

    /**
     * @var BookingFiguresServiceInterface&MockObject
     */
    private BookingFiguresServiceInterface $figures;

    /**
     * @var AppointmentFiguresReader&MockObject
     */
    private AppointmentFiguresReader $reader;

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
        $this->figures = $this->createMock(BookingFiguresServiceInterface::class);
        $this->reader  = $this->createMock(AppointmentFiguresReader::class);
        $this->session = $this->createMock(IUserSession::class);
        $this->policy  = $this->createMock(ObjectOwnerAccessPolicy::class);
    }//end setUp()

    /**
     * Build the controller.
     *
     * @return AppointmentFiguresController
     */
    private function controller(): AppointmentFiguresController
    {
        $l10n = $this->createStub(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);

        return new AppointmentFiguresController(
            $this->createMock(IRequest::class),
            $this->figures,
            $this->reader,
            $this->session,
            $this->policy,
            $l10n
        );
    }//end controller()

    /**
     * Sign a user in, or nobody, and set the privilege.
     *
     * @param string|null $uid        The user id.
     * @param bool        $privileged Whether the CRM policy allows them.
     *
     * @return void
     */
    private function caller(?string $uid, bool $privileged=true): void
    {
        $user = null;
        if ($uid !== null) {
            $user = $this->createStub(IUser::class);
            $user->method('getUID')->willReturn($uid);
        }

        $this->session->method('getUser')->willReturn($user);
        $this->policy->method('isPrivileged')->willReturn($privileged);
    }//end caller()

    /**
     * The two endpoints.
     *
     * @return array<string, array{string}>
     */
    public static function endpointProvider(): array
    {
        return [
            'service'  => ['serviceFigures'],
            'resource' => ['resourceFigures'],
        ];
    }//end endpointProvider()

    /**
     * Nobody signed in is a 401 and no figure is read.
     *
     * @param string $method The endpoint.
     *
     * @return void
     */
    #[DataProvider('endpointProvider')]
    public function testSignedOutIsUnauthorized(string $method): void
    {
        $this->caller(null);
        $this->reader->expects($this->never())->method('serviceFigures');
        $this->figures->expects($this->never())->method('resourceFigures');

        $response = $this->controller()->$method('abc');

        $this->assertSame(401, $response->getStatus());
        $this->assertSame(['error' => 'Authentication required'], $response->getData());
    }//end testSignedOutIsUnauthorized()

    /**
     * A signed-in user without CRM privilege is a 403 and no figure is read.
     *
     * @param string $method The endpoint.
     *
     * @return void
     */
    #[DataProvider('endpointProvider')]
    public function testUnprivilegedIsForbidden(string $method): void
    {
        $this->caller('bob', false);
        $this->reader->expects($this->never())->method('serviceFigures');
        $this->figures->expects($this->never())->method('resourceFigures');

        $response = $this->controller()->$method('abc');

        $this->assertSame(403, $response->getStatus());
        $this->assertSame(['error' => 'Forbidden'], $response->getData());
    }//end testUnprivilegedIsForbidden()

    /**
     * A privileged caller gets the service's figures for the id asked.
     *
     * @return void
     */
    public function testServiceFiguresAreReadForThePrivilegedCaller(): void
    {
        $this->caller('alice');
        $this->reader->expects($this->once())->method('serviceFigures')->with('svc-1')
            ->willReturn(['bookingsThisWeek' => 4, 'noShowsThisMonth' => 1]);

        $response = $this->controller()->serviceFigures('svc-1');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['bookingsThisWeek' => 4, 'noShowsThisMonth' => 1], $response->getData());
    }//end testServiceFiguresAreReadForThePrivilegedCaller()

    /**
     * When the engine cannot render the report the service figures answer 503, not zeros.
     *
     * @return void
     */
    public function testAnUnavailableEngineAnswers503(): void
    {
        $this->caller('alice');
        $this->reader->method('serviceFigures')->willThrowException(new \RuntimeException('not installed'));

        $response = $this->controller()->serviceFigures('svc-1');

        $this->assertSame(503, $response->getStatus());
        $this->assertSame(['message' => 'The appointment figures are not available'], $response->getData());
    }//end testAnUnavailableEngineAnswers503()

    /**
     * A privileged caller gets the resource's figures for the id asked.
     *
     * @return void
     */
    public function testResourceFiguresAreReadForThePrivilegedCaller(): void
    {
        $figures = ['bookingsThisWeek' => 3, 'bookedMinutes' => 90, 'bookableMinutes' => 600, 'bookedShare' => 0.15];
        $this->caller('alice');
        $this->figures->expects($this->once())->method('resourceFigures')->with('res-1')->willReturn($figures);

        $response = $this->controller()->resourceFigures('res-1');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame($figures, $response->getData());
    }//end testResourceFiguresAreReadForThePrivilegedCaller()
}//end class
