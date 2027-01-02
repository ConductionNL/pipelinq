<?php

/**
 * Unit tests for EntityActivityController.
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

use InvalidArgumentException;
use OCA\Pipelinq\Controller\EntityActivityController;
use OCA\Pipelinq\Kernel\Contracts\EntityActivityServiceInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The activity feed of an entity: its guards, its paging and its static error bodies.
 */
class EntityActivityControllerTest extends TestCase
{

    /**
     * @var EntityActivityServiceInterface&MockObject
     */
    private EntityActivityServiceInterface $service;

    /**
     * @var IUserSession&MockObject
     */
    private IUserSession $session;

    /**
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface $logger;

    /**
     * Build mocks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->service = $this->createMock(EntityActivityServiceInterface::class);
        $this->session = $this->createMock(IUserSession::class);
        $this->logger  = $this->createMock(LoggerInterface::class);
    }//end setUp()

    /**
     * Build the controller over a request that answers the given query parameters.
     *
     * @param array<string, mixed> $params The query parameters.
     *
     * @return EntityActivityController
     */
    private function controller(array $params=[]): EntityActivityController
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default=null): mixed => ($params[$name] ?? $default)
        );

        return new EntityActivityController($request, $this->service, $this->session, $this->logger);
    }//end controller()

    /**
     * Sign a user in.
     *
     * @return void
     */
    private function signIn(): void
    {
        $this->session->method('getUser')->willReturn($this->createMock(IUser::class));
    }//end signIn()

    /**
     * An anonymous caller is a 401 and the service is not asked.
     *
     * @return void
     */
    public function testAnonymousIsUnauthorized(): void
    {
        $this->session->method('getUser')->willReturn(null);
        $this->service->expects($this->never())->method('isAllowedEntityType');
        $this->service->expects($this->never())->method('getActivity');

        $response = $this->controller()->index('client', 'c1');

        $this->assertSame(401, $response->getStatus());
        $this->assertSame(['message' => 'Authentication required'], $response->getData());
    }//end testAnonymousIsUnauthorized()

    /**
     * An entity type outside the allowlist is a static 400 and no feed is loaded.
     *
     * @return void
     */
    public function testUnknownEntityTypeIsAStatic400(): void
    {
        $this->signIn();
        $this->service->method('isAllowedEntityType')->with('invoice')->willReturn(false);
        $this->service->expects($this->never())->method('getActivity');

        $response = $this->controller()->index('invoice', 'x');

        $this->assertSame(400, $response->getStatus());
        $this->assertSame(['message' => 'Invalid entity type'], $response->getData());
    }//end testUnknownEntityTypeIsAStatic400()

    /**
     * The feed is loaded with the defaults when the query string is empty.
     *
     * @return void
     */
    public function testFeedUsesTheDefaults(): void
    {
        $this->signIn();
        $this->service->method('isAllowedEntityType')->willReturn(true);
        $this->service->expects($this->once())->method('getActivity')->with(['entityType' => 'lead', 'entityId' => 'l1', 'type' => 'all'], ['page' => 1, 'limit' => 20])
            ->willReturn(['results' => []]);

        $response = $this->controller()->index('lead', 'l1');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['results' => []], $response->getData());
    }//end testFeedUsesTheDefaults()

    /**
     * The type, page and limit come from the query string, cast to their types.
     *
     * @return void
     */
    public function testFeedReadsTypePageAndLimit(): void
    {
        $this->signIn();
        $this->service->method('isAllowedEntityType')->willReturn(true);
        $this->service->expects($this->once())->method('getActivity')->with(['entityType' => 'client', 'entityId' => 'c1', 'type' => 'notes'], ['page' => 3, 'limit' => 50])
            ->willReturn(['results' => [1]]);

        $this->controller(['type' => 'notes', '_page' => '3', '_limit' => '50'])->index('client', 'c1');
    }//end testFeedReadsTypePageAndLimit()

    /**
     * A service-level rejection is logged at info and answered with the same static 400.
     *
     * @return void
     */
    public function testServiceRejectionIsLoggedAndStatic(): void
    {
        $this->signIn();
        $this->service->method('isAllowedEntityType')->willReturn(true);
        $this->service->method('getActivity')->willThrowException(new InvalidArgumentException('secret detail'));
        $this->logger->expects($this->once())->method('info');
        $this->logger->expects($this->never())->method('error');

        $response = $this->controller()->index('client', 'c1');

        $this->assertSame(400, $response->getStatus());
        $this->assertSame(['message' => 'Invalid entity type'], $response->getData());
    }//end testServiceRejectionIsLoggedAndStatic()

    /**
     * An unexpected failure is logged at error and never echoed.
     *
     * @return void
     */
    public function testUnexpectedFailureIsLoggedAndNeverEchoed(): void
    {
        $this->signIn();
        $this->service->method('isAllowedEntityType')->willReturn(true);
        $this->service->method('getActivity')->willThrowException(new RuntimeException('db password leaked'));
        $this->logger->expects($this->once())->method('error');

        $response = $this->controller()->index('client', 'c1');

        $this->assertSame(500, $response->getStatus());
        $this->assertSame(['message' => 'Failed to load activity'], $response->getData());
        $this->assertStringNotContainsString('leaked', (string)json_encode($response->getData()));
    }//end testUnexpectedFailureIsLoggedAndNeverEchoed()
}//end class
