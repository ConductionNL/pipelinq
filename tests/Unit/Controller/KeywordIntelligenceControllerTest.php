<?php

/**
 * Unit tests for KeywordIntelligenceController.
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

use OCA\Pipelinq\Controller\KeywordIntelligenceController;
use OCA\Pipelinq\Kernel\Contracts\KeywordProposalsInterface;
use OCA\Pipelinq\Kernel\Contracts\KeywordTargetServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Keyword proposals, and the confirmation that turns one into a target.
 */
class KeywordIntelligenceControllerTest extends TestCase
{

    /**
     * @var KeywordProposalsInterface&MockObject
     */
    private KeywordProposalsInterface $proposals;

    /**
     * @var KeywordTargetServiceInterface&MockObject
     */
    private KeywordTargetServiceInterface $targets;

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
        $this->proposals = $this->createMock(KeywordProposalsInterface::class);
        $this->targets   = $this->createMock(KeywordTargetServiceInterface::class);
        $this->privilege = $this->createMock(CrmPrivilegeCheck::class);
    }//end setUp()

    /**
     * Build the controller over a request that answers the given parameters.
     *
     * @param array<string, mixed> $params The request parameters.
     *
     * @return KeywordIntelligenceController
     */
    private function controller(array $params=[]): KeywordIntelligenceController
    {
        $request = $this->createStub(IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default=null): mixed => ($params[$name] ?? $default)
        );

        return new KeywordIntelligenceController($request, $this->proposals, $this->targets, $this->privilege);
    }//end controller()

    /**
     * A refused caller gets the refusal from every endpoint and nothing is read or stored.
     *
     * @return void
     */
    public function testRefusedCallerGetsTheRefusalEverywhere(): void
    {
        $refusal = new JSONResponse(['error' => 'Forbidden'], 403);
        $this->privilege->method('refusal')->willReturn($refusal);
        $this->proposals->expects($this->never())->method('forWindow');
        $this->targets->expects($this->never())->method('all');
        $this->targets->expects($this->never())->method('confirm');

        $controller = $this->controller();
        $this->assertSame($refusal, $controller->proposals());
        $this->assertSame($refusal, $controller->targets());
        $this->assertSame($refusal, $controller->confirm());
    }//end testRefusedCallerGetsTheRefusalEverywhere()

    /**
     * The proposals are derived for the requested window and carry the confirmed terms.
     *
     * @return void
     */
    public function testProposalsForTheRequestedWindow(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->proposals->expects($this->once())->method('forWindow')
            ->with(['from' => '2026-11-01', 'to' => '2026-11-30', 'property' => null])
            ->willReturn(['buckets' => [1, 2]]);
        $this->targets->method('confirmedTerms')->willReturn(['crm software']);

        $response = $this->controller(['from' => '2026-11-01', 'to' => '2026-11-30'])->proposals();

        $this->assertSame(200, $response->getStatus());
        $this->assertSame(['buckets' => [1, 2], 'confirmedTerms' => ['crm software']], $response->getData());
    }//end testProposalsForTheRequestedWindow()

    /**
     * A non-string window value is a bare 400 and nothing is derived.
     *
     * @return void
     */
    public function testNonStringWindowIsABare400(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->proposals->expects($this->never())->method('forWindow');

        $this->assertSame(400, $this->controller(['from' => ['2026-11-01']])->proposals()->getStatus());
    }//end testNonStringWindowIsABare400()

    /**
     * The confirmed targets are listed.
     *
     * @return void
     */
    public function testTargetsAreListed(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->targets->method('all')->willReturn([['term' => 'crm']]);

        $this->assertSame(['targets' => [['term' => 'crm']]], $this->controller()->targets()->getData());
    }//end testTargetsAreListed()

    /**
     * A confirmation passes the payload in its stored order, with defaults, as the acting user.
     *
     * @return void
     */
    public function testConfirmStoresTheTargetAs201(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->privilege->method('actingUserId')->willReturn('alice');
        $this->targets->expects($this->once())->method('confirm')->with(
            [
                'term'          => 'crm software',
                'status'        => 'watch',
                'proposalKind'  => 'manual',
                'intent'        => '',
                'targetPageRef' => '',
                'property'      => '',
                'notes'         => '',
            ],
            'alice'
        )->willReturn(['id' => 't1']);

        $response = $this->controller(['term' => 'crm software'])->confirm();

        $this->assertSame(201, $response->getStatus());
        $this->assertSame(['id' => 't1'], $response->getData());
    }//end testConfirmStoresTheTargetAs201()

    /**
     * An invalid confirmation is a 400 with the service's message.
     *
     * @return void
     */
    public function testInvalidConfirmationIsA400WithTheMessage(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->privilege->method('actingUserId')->willReturn('alice');
        $this->targets->method('confirm')->willThrowException(new UnexpectedValueException('status must be use-more, use-less or watch'));

        $response = $this->controller(['term' => 'x', 'status' => 'bogus'])->confirm();

        $this->assertSame(400, $response->getStatus());
        $this->assertSame(['error' => 'status must be use-more, use-less or watch'], $response->getData());
    }//end testInvalidConfirmationIsA400WithTheMessage()

    /**
     * A target that cannot be stored is a 503.
     *
     * @return void
     */
    public function testUnstorableTargetIsA503(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->privilege->method('actingUserId')->willReturn('alice');
        $this->targets->method('confirm')->willReturn(null);

        $response = $this->controller(['term' => 'x'])->confirm();

        $this->assertSame(503, $response->getStatus());
        $this->assertSame(['error' => 'The keyword target could not be stored.'], $response->getData());
    }//end testUnstorableTargetIsA503()

    /**
     * A non-string confirmation value is a bare 400 and nothing is stored.
     *
     * @return void
     */
    public function testNonStringConfirmationValueIsABare400(): void
    {
        $this->privilege->method('refusal')->willReturn(null);
        $this->targets->expects($this->never())->method('confirm');

        $this->assertSame(400, $this->controller(['term' => ['x']])->confirm()->getStatus());
    }//end testNonStringConfirmationValueIsABare400()
}//end class
