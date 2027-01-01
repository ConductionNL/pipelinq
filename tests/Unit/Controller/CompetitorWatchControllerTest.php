<?php

/**
 * Unit tests for CompetitorWatchController.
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

use OCA\Pipelinq\Controller\CompetitorWatchController;
use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ConnectorEgressInterface;
use OCA\Pipelinq\Kernel\Contracts\WatchEventStoreInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The competitors page: what the watches saw, and running one watch by hand.
 */
class CompetitorWatchControllerTest extends TestCase
{

    /**
     * @var CompetitorWatchServiceInterface&MockObject
     */
    private CompetitorWatchServiceInterface $watches;

    /**
     * @var WatchEventStoreInterface&MockObject
     */
    private WatchEventStoreInterface $events;

    /**
     * @var ConnectorEgressInterface&MockObject
     */
    private ConnectorEgressInterface $egress;

    /**
     * @var CrmPrivilegeCheck&MockObject
     */
    private CrmPrivilegeCheck $privilege;

    /**
     * Build mocks.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->watches   = $this->createMock(CompetitorWatchServiceInterface::class);
        $this->events    = $this->createMock(WatchEventStoreInterface::class);
        $this->egress    = $this->createMock(ConnectorEgressInterface::class);
        $this->privilege = $this->createMock(CrmPrivilegeCheck::class);
    }//end setUp()

    /**
     * Build the controller.
     *
     * @return CompetitorWatchController
     */
    private function controller(): CompetitorWatchController
    {
        return new CompetitorWatchController(
            'pipelinq',
            $this->createMock(IRequest::class),
            $this->watches,
            $this->events,
            $this->egress,
            $this->privilege
        );
    }//end controller()

    /**
     * A refused caller gets the refusal and nothing is read or run.
     *
     * @return void
     */
    public function testRefusedCallerReadsAndRunsNothing(): void
    {
        $refusal = new JSONResponse(['error' => 'Forbidden'], 403);
        $this->privilege->method('refusal')->willReturn($refusal);
        $this->watches->expects($this->never())->method('competitors');
        $this->watches->expects($this->never())->method('watch');
        $this->watches->expects($this->never())->method('runOne');

        $this->assertSame($refusal, $this->controller()->index());
        $this->assertSame($refusal, $this->controller()->run('w1'));
    }//end testRefusedCallerReadsAndRunsNothing()

    /**
     * The page lists events newest first and says nothing is wrong when egress is configured.
     *
     * @return void
     */
    public function testIndexListsEventsNewestFirst(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->egress->method('isConfigured')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['competitor.egress_source'], array_slice($args, 0, count(['competitor.egress_source']))) ?? true));
        $this->watches->method('competitors')->willReturn([['id' => 'c1']]);
        $this->watches->method('watches')->willReturn([['id' => 'w1']]);
        $this->events->method('all')->willReturn(
            [
                ['id' => 'old', 'seenAt' => '2026-12-01T10:00:00Z'],
                ['id' => 'new', 'seenAt' => '2026-12-20T10:00:00Z'],
                ['id' => 'none'],
            ]
        );

        $data = $this->controller()->index()->getData();

        $this->assertTrue($data['configured']);
        $this->assertSame('', $data['reason']);
        $this->assertSame([['id' => 'c1']], $data['competitors']);
        $this->assertSame([['id' => 'w1']], $data['watches']);
        $this->assertSame(['new', 'old', 'none'], array_column($data['events'], 'id'));
    }//end testIndexListsEventsNewestFirst()

    /**
     * Without an egress source the page says why nothing is read.
     *
     * @return void
     */
    public function testIndexExplainsAMissingEgressSource(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->egress->method('isConfigured')->willReturn(false);
        $this->watches->method('competitors')->willReturn([]);
        $this->watches->method('watches')->willReturn([]);
        $this->events->method('all')->willReturn([]);

        $data = $this->controller()->index()->getData();

        $this->assertFalse($data['configured']);
        $this->assertSame('No egress source is configured for competitor watches, so nothing is read.', $data['reason']);
    }//end testIndexExplainsAMissingEgressSource()

    /**
     * The page gets at most the newest MAX_EVENTS events.
     *
     * @return void
     */
    public function testIndexCapsTheEvents(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->egress->method('isConfigured')->willReturn(true);
        $this->watches->method('competitors')->willReturn([]);
        $this->watches->method('watches')->willReturn([]);
        $all = [];
        for ($i = 0; $i < CompetitorWatchController::MAX_EVENTS + 5; $i++) {
            $all[] = ['id' => 'e'.$i, 'seenAt' => sprintf('2026-01-01T00:%02d:%02dZ', intdiv($i, 60), ($i % 60))];
        }

        $this->events->method('all')->willReturn($all);

        $events = $this->controller()->index()->getData()['events'];

        $this->assertCount(CompetitorWatchController::MAX_EVENTS, $events);
        $this->assertSame('e'.(CompetitorWatchController::MAX_EVENTS + 4), $events[0]['id']);
    }//end testIndexCapsTheEvents()

    /**
     * Running an unknown watch is a 404 and nothing runs.
     *
     * @return void
     */
    public function testRunOfAnUnknownWatchIsNotFound(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->watches->method('watch')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['nope'], array_slice($args, 0, count(['nope']))) ?? null));
        $this->watches->expects($this->never())->method('runOne');

        $response = $this->controller()->run('nope');

        $this->assertSame(404, $response->getStatus());
        $this->assertSame(['error' => 'No such watch'], $response->getData());
    }//end testRunOfAnUnknownWatchIsNotFound()

    /**
     * A known watch runs once, as the acting user, and its outcome is answered.
     *
     * @return void
     */
    public function testRunRunsTheWatchAsTheActingUser(): void
    {
        $watch = ['id' => 'w1', 'url' => 'https://competitor.example'];
        $this->privilege->method('refusal')->willReturn(null);
        $this->privilege->method('actingUserId')->willReturn('alice');
        $this->watches->method('watch')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['w1'], array_slice($args, 0, count(['w1']))) ?? $watch));
        $this->watches->expects($this->once())->method('runOne')->with($watch, 'alice')
            ->willReturn(['written' => 1]);

        $response = $this->controller()->run('w1');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['written' => 1], $response->getData());
    }//end testRunRunsTheWatchAsTheActingUser()
}//end class
