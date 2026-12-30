<?php

/**
 * The forecast override desk: the payload it reads, and how it hands creates, reads and deletes on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/forecast-roll-up-and-categories/spec.md#REQ-FRC-006
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ForecastOverrideDesk;
use OCA\Pipelinq\Service\ForecastOverrideService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The desk over a mocked override service and logger.
 */
#[CoversClass(\OCA\Pipelinq\Service\ForecastOverrideDesk::class)]
class ForecastOverrideDeskTest extends TestCase {
	/**
	 * The override service the desk talks to.
	 *
	 * @var ForecastOverrideService&MockObject
	 */
	private ForecastOverrideService $service;

	/**
	 * The logger the desk reports a failed create to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The desk under test.
	 *
	 * @var ForecastOverrideDesk
	 */
	private ForecastOverrideDesk $desk;

	/**
	 * Build the desk over fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(originalClassName: ForecastOverrideService::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$this->desk    = new ForecastOverrideDesk(overrideService: $this->service, logger: $this->logger);
	}//end setUp()

	/**
	 * A request that answers getParam from a map, and the default for what it lacks.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return $request;
	}//end request()

	/**
	 * The payload carries the six override fields, as strings except the amount.
	 *
	 * @return void
	 */
	public function testThePayloadCarriesTheSixOverrideFields(): void {
		$payload = $this->desk->payloadOf(request: $this->request(params: [
			'period_id'         => 'fy26-q3',
			'override_owner_id' => 'bob',
			'level'             => 'team',
			'category'          => 'best_case',
			'override_amount'   => 12500,
			'reason'            => 'Signed on Friday',
		]));

		$this->assertSame(
			expected: [
				'period_id'         => 'fy26-q3',
				'override_owner_id' => 'bob',
				'level'             => 'team',
				'category'          => 'best_case',
				'override_amount'   => 12500,
				'reason'            => 'Signed on Friday',
			],
			actual: $payload
		);
	}//end testThePayloadCarriesTheSixOverrideFields()

	/**
	 * Left out, the category is commit, the texts are empty and the amount is null.
	 *
	 * @return void
	 */
	public function testAnEmptyRequestGivesTheDefaults(): void {
		$payload = $this->desk->payloadOf(request: $this->request(params: []));

		$this->assertSame(expected: 'commit', actual: $payload['category']);
		$this->assertSame(expected: '', actual: $payload['period_id']);
		$this->assertSame(expected: '', actual: $payload['override_owner_id']);
		$this->assertSame(expected: '', actual: $payload['level']);
		$this->assertSame(expected: '', actual: $payload['reason']);
		$this->assertNull(actual: $payload['override_amount']);
	}//end testAnEmptyRequestGivesTheDefaults()

	/**
	 * Invalidity is what the service says about the payload.
	 *
	 * @return void
	 */
	public function testInvalidityIsTheServiceVerdict(): void {
		$this->service->method('validatePayload')->willReturnOnConsecutiveCalls('Unknown level', null);

		$this->assertSame(expected: 'Unknown level', actual: $this->desk->invalidity(payload: ['level' => 'x']));
		$this->assertNull(actual: $this->desk->invalidity(payload: ['level' => 'team']));
	}//end testInvalidityIsTheServiceVerdict()

	/**
	 * A create returns the override the service made, for the acting manager.
	 *
	 * @return void
	 */
	public function testACreateReturnsTheCreatedOverride(): void {
		$this->service->expects($this->once())
			->method('createOverride')
			->with(['level' => 'team'], 'mgr1')
			->willReturn(['id' => 'o1']);
		$this->logger->expects($this->never())->method('error');

		$this->assertSame(expected: ['id' => 'o1'], actual: $this->desk->create(payload: ['level' => 'team'], managerId: 'mgr1'));
	}//end testACreateReturnsTheCreatedOverride()

	/**
	 * A failed create is logged with its message and answered as null.
	 *
	 * @return void
	 */
	public function testAFailedCreateIsLoggedAndAnsweredAsNull(): void {
		$this->service->method('createOverride')->willThrowException(new RuntimeException('register is down'));
		$this->logger->expects($this->once())
			->method('error')
			->with(
				'Pipelinq: failed to create forecast override',
				['exception' => 'register is down']
			);

		$this->assertNull(actual: $this->desk->create(payload: [], managerId: 'mgr1'));
	}//end testAFailedCreateIsLoggedAndAnsweredAsNull()

	/**
	 * A read and a delete go to the service with the id given.
	 *
	 * @return void
	 */
	public function testStoredAndDeleteHandOnTheId(): void {
		$this->service->expects($this->once())->method('getOverride')->with('o1')->willReturn(['id' => 'o1']);
		$this->service->expects($this->once())->method('deleteOverride')->with('o2')->willReturn(true);

		$this->assertSame(expected: ['id' => 'o1'], actual: $this->desk->stored(id: 'o1'));
		$this->assertTrue(condition: $this->desk->delete(id: 'o2'));
	}//end testStoredAndDeleteHandOnTheId()
}//end class
