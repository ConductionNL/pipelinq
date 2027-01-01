<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Service\PosRefundService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Coverage tests for PosRefundService's failure paths: transition error
 * mapping, CloudEvent dispatch failures and refund-line persistence.
 */
#[CoversClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\RandomUuid::class)]
#[UsesTrait(\OCA\Pipelinq\Service\Support\PosRegisterSchemaIds::class)]
#[UsesTrait(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PosObjectFetch::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\PosRefundTransitionErrors::class)]
class PosRefundServiceCoverageTest extends TestCase {

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var WebhookService&MockObject
	 */
	private WebhookService $webhooks;

	/**
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * find() payloads keyed by schema key then id; a Throwable is thrown.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * Schema keys whose saveObject() throws.
	 *
	 * @var array<int, string>
	 */
	private array $saveFails = [];

	/**
	 * Schema keys saved, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $saves = [];

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$row = ($this->rows[(string)$options?->schema][(string)$id] ?? null);
				if ($row instanceof \Throwable) {
					throw $row;
				}

				return ($row === null) ? null : self::entity((string)$id, $row);
			}
		);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) {
				$schema = (string)$options->target->schema;
				$this->saves[] = $schema . ':' . (string)$options->uuid;
				if (in_array($schema, $this->saveFails, true) === true) {
					throw new RuntimeException('save failed');
				}

				return self::entity((string)$options->uuid, $object);
			}
		);
		$this->webhooks = $this->createMock(WebhookService::class);
		$this->engine = $this->createMock(TransitionEngine::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build an ObjectEntity around a payload.
	 *
	 * @param string $uuid The uuid.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(string $uuid, array $payload): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($payload);
		return $entity;
	}//end entity()

	private function service(): PosRefundService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '') => ($key === 'register') ? 'reg' : $key
		);

		return new PosRefundService(
			appConfig: $appConfig,
			logger: $this->logger,
			webhookService: $this->webhooks,
			objectService: $this->objects,
			transitionEngine: $this->engine,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	public function testConfirmRefundRejectsARefundWithoutLines(): void {
		$this->rows['posRefund_schema']['r1'] = ['originalTransaction' => 't1'];
		$this->objects->method('findAll')->willThrowException(new RuntimeException('lines down'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: failed to fetch refund lines', ['exception' => 'lines down']);
		$this->engine->expects($this->never())->method('transition');

		$this->expectException(OCSBadRequestException::class);
		$this->expectExceptionMessage('Selecteer ten minste één artikel om terug te geven.');
		$this->service()->confirmRefund('r1', 'manager');
	}//end testConfirmRefundRejectsARefundWithoutLines()

	/**
	 * @return array<string, array{0: \Throwable, 1: class-string, 2: string}>
	 */
	public static function transitionErrors(): array {
		return [
			'not authorized without message' => [new NotAuthorizedException(''), OCSForbiddenException::class, 'Geen toegang tot deze retour.'],
			'not authorized with message' => [new NotAuthorizedException('Nope'), OCSForbiddenException::class, 'Nope'],
			'permission wording' => [new RuntimeException('Missing permission to update'), OCSForbiddenException::class, 'Missing permission to update'],
			'not found' => [new RuntimeException('Object not found'), OCSNotFoundException::class, 'Object not found'],
			'unrecognised' => [new \LogicException('boom'), \LogicException::class, 'boom'],
		];
	}//end transitionErrors()

	/**
	 *
	 * @param \Throwable $thrown The engine error.
	 * @param class-string $expected Expected exception class.
	 * @param string $message Expected message.
	 */
	#[DataProvider('transitionErrors')]
	public function testRejectRefundMapsTransitionErrors(\Throwable $thrown, string $expected, string $message): void {
		$this->rows['posRefund_schema']['r1'] = ['status' => 'pending'];
		$this->engine->method('transition')->willThrowException($thrown);

		try {
			$this->service()->rejectRefund('r1', 'damaged', 'manager');
			$this->fail('expected ' . $expected);
		} catch (\Throwable $e) {
			$this->assertSame($expected, $e::class);
			$this->assertSame($message, $e->getMessage());
		}
	}//end testRejectRefundMapsTransitionErrors()

	public function testEmitRefundEventReturnsEmptyWhenDispatchFails(): void {
		$this->webhooks->method('dispatchEvent')->willThrowException(new RuntimeException('no consumer'));
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: POS refund CloudEvent not dispatched (no consumer or OR unavailable)', ['exception' => 'no consumer']);

		$this->assertSame('', $this->service()->emitRefundEvent(['id' => 'r1']));
	}//end testEmitRefundEventReturnsEmptyWhenDispatchFails()

	public function testStockMovementsCountOnlySuccessfulDispatches(): void {
		$this->rows['posRefund_schema']['r1'] = ['originalTransaction' => 't1'];
		$this->rows['posTransactionLine_schema']['ol-ok'] = ['product' => 'p-1'];
		$this->rows['posTransactionLine_schema']['ol-broken'] = new RuntimeException('line gone');
		$this->objects->method('findAll')->willReturn(
			[
				['originalLine' => 'ol-broken', 'returnedQuantity' => 1],
				['originalLine' => 'ol-ok', 'returnedQuantity' => 2],
				['originalLine' => 'ol-ok', 'returnedQuantity' => 2, 'restock' => false],
			]
		);
		$payloads = [];
		$this->webhooks->expects($this->exactly(2))->method('dispatchEvent')->willReturnCallback(
			function (string $eventName, array $payload) use (&$payloads): void {
				$payloads[] = $payload['data'];
				if (count($payloads) === 1) {
					throw new RuntimeException('stock down');
				}
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: POS stock movement CloudEvent not dispatched (no consumer or OR unavailable)');

		$this->assertSame(1, $this->service()->emitStockMovementEvents('r1'));
		$this->assertSame('', $payloads[0]['productId']);
		$this->assertSame('p-1', $payloads[1]['productId']);
	}//end testStockMovementsCountOnlySuccessfulDispatches()

	public function testRecalculateTotalsSkipsIdlessLinesAndSurvivesLineSaveFailure(): void {
		$this->rows['posRefund_schema']['r1'] = ['originalTransaction' => 't1'];
		$this->rows['posTransactionLine_schema']['ol'] = ['quantity' => 2, 'taxAmount' => 2.0, 'lineTotal' => 12.0];
		$this->objects->method('findAll')->willReturn(
			[
				['originalLine' => 'ol', 'returnedQuantity' => 1],
				['id' => 'rl-2', 'originalLine' => 'ol', 'returnedQuantity' => 1],
			]
		);
		$this->saveFails = ['posRefundLine_schema'];
		$this->logger->expects($this->once())->method('warning')
			->with('Pipelinq: failed to persist refund line', ['exception' => 'save failed']);

		$refund = $this->service()->recalculateTotals('r1');

		$this->assertSame(['posRefundLine_schema:rl-2', 'posRefund_schema:r1'], $this->saves);
		$this->assertSame(10.0, $refund['refundAmount']);
		$this->assertSame(2.0, $refund['totalTax']);
	}//end testRecalculateTotalsSkipsIdlessLinesAndSurvivesLineSaveFailure()
}//end class
