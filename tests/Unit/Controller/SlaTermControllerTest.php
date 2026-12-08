<?php

/**
 * Tests for SlaTermController: the term New request names before saving.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use DateTimeInterface;
use OCA\Pipelinq\Controller\SlaTermController;
use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
class SlaTermControllerTest extends TestCase {

	/**
	 * @var SlaEngineServiceInterface&MockObject
	 */
	private SlaEngineServiceInterface&MockObject $engine;

	/**
	 * @var CrmPrivilegeCheck&MockObject
	 */
	private CrmPrivilegeCheck&MockObject $privilege;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->engine = $this->createMock(SlaEngineServiceInterface::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller with `type` as the query.
	 *
	 * @param string $type The kind of ticket asked.
	 *
	 * @return SlaTermController
	 */
	private function controller(string $type): SlaTermController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($key === 'type' ? $type : $default));
		return new SlaTermController($request, $this->engine, $this->privilege, $this->logger);
	}//end controller()

	/**
	 * A request gets the matched policy's answer target.
	 *
	 * @return void
	 */
	public function testARequestGetsThePolicysAnswerTerm(): void {
		$this->privilege->method('refusalWith')->willReturn(null);
		$policy = ['name' => 'Verzoeken', 'targets' => [['kind' => 'resolution', 'duration' => 'P2D', 'calendar' => 'business']]];
		$this->engine->expects($this->once())->method('resolvePolicyForObject')->with('request', '', [])->willReturn($policy);
		$this->engine->expects($this->once())->method('initialiseStatus')
			->with($policy, $this->isInstanceOf(DateTimeInterface::class))
			->willReturn(['targets' => [['kind' => 'resolution', 'duration' => 'P2D', 'calendar' => 'business', 'dueAt' => '2026-10-09T15:00:00+00:00']]]);

		$response = $this->controller('request')->term();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['term' => ['policy' => 'Verzoeken', 'kind' => 'resolution', 'duration' => 'P2D', 'calendar' => 'business', 'dueAt' => '2026-10-09T15:00:00+00:00']],
			$response->getData()
		);
	}//end testARequestGetsThePolicysAnswerTerm()

	/**
	 * A kind the engine does not track by policy has no term and asks nothing.
	 *
	 * @return void
	 */
	public function testAnUntrackedKindHasNoTerm(): void {
		$this->privilege->method('refusalWith')->willReturn(null);
		$this->engine->expects($this->never())->method('resolvePolicyForObject');

		$this->assertSame(['term' => null], $this->controller('complaint')->term()->getData());
		$this->assertSame(['term' => null], $this->controller('')->term()->getData());
	}//end testAnUntrackedKindHasNoTerm()

	/**
	 * No matching policy, no term.
	 *
	 * @return void
	 */
	public function testNoPolicyNoTerm(): void {
		$this->privilege->method('refusalWith')->willReturn(null);
		$this->engine->method('resolvePolicyForObject')->willReturn(null);
		$this->engine->expects($this->never())->method('initialiseStatus');

		$this->assertSame(['term' => null], $this->controller('request')->term()->getData());
	}//end testNoPolicyNoTerm()

	/**
	 * Someone outside the CRM gets the refusal and nothing is resolved.
	 *
	 * @return void
	 */
	public function testOnlyCrmStaffAsk(): void {
		$this->privilege->method('refusalWith')->willReturn(new JSONResponse(['error' => 'forbidden'], Http::STATUS_FORBIDDEN));
		$this->engine->expects($this->never())->method('resolvePolicyForObject');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller('request')->term()->getStatus());
	}//end testOnlyCrmStaffAsk()

	/**
	 * A failure is logged and answered without its detail.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedAndHidden(): void {
		$this->privilege->method('refusalWith')->willReturn(null);
		$this->engine->method('resolvePolicyForObject')->willThrowException(new RuntimeException('register missing'));
		$this->logger->expects($this->once())->method('error')->with('SlaTermController: term failed', ['error' => 'register missing']);

		$response = $this->controller('request')->term();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'termFailed'], $response->getData());
	}//end testAFailureIsLoggedAndHidden()
}//end class
