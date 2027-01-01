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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\WebhookService;
use OCA\Pipelinq\Service\PosRefundService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every refund step writes through OpenRegister's object service and the
 * lifecycle engine, which is the write OpenRegister's audit trail records,
 * and logs the acting user.
 *
 * @spec openspec/changes/archive/2026-05-31-pos-refund-return/tasks.md#8.9
 */
#[CoversClass(\OCA\Pipelinq\Service\PosRefundService::class)]
#[UsesClass(\OCA\Pipelinq\Util\CastingPayloadToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\RandomUuid::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\PosRegisterSchemaIds::class)]
#[UsesClass(\OCA\Pipelinq\Util\InjectedObjectService::class)]
#[UsesClass(\OCA\Pipelinq\Util\PosObjectFetch::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\PosRefundTransitionErrors::class)]
class PosRefundAuditWritesTest extends TestCase {

	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Writes in call order: a saved object as 'save:<schema>:<uuid>', a lifecycle move as 'transition:<id>:<action>'.
	 *
	 * @var array<int, string>
	 */
	private array $writes = [];

	protected function setUp(): void {
		$this->writes = [];
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ObjectEntity {
				return self::entity(uuid: (string)$id, payload: ['status' => 'pending', 'originalTransaction' => 't1', 'quantity' => 2, 'taxAmount' => 2.0, 'lineTotal' => 12.0]);
			}
		);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, $options): ObjectEntity {
				$this->writes[] = 'save:' . (string)$options->target->schema . ':' . (string)$options->uuid;
				return self::entity(uuid: (string)$options->uuid, payload: $object);
			}
		);
		$this->engine = $this->createMock(originalClassName: TransitionEngine::class);
		$this->engine->method('transition')->willReturnCallback(
			function (string $objectId, string $action): ObjectEntity {
				$this->writes[] = 'transition:' . $objectId . ':' . $action;
				return self::entity(uuid: $objectId, payload: ['status' => ($action === 'complete') ? 'completed' : 'rejected']);
			}
		);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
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
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '') => ($key === 'register') ? 'reg' : $key
		);

		return new PosRefundService(
			appConfig: $appConfig,
			logger: $this->logger,
			webhookService: $this->createMock(originalClassName: WebhookService::class),
			objectService: $this->objects,
			transitionEngine: $this->engine,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	public function testRejectingSavesTheReasonThroughTheObjectServiceThenTransitions(): void {
		$this->logger->expects($this->once())->method('info')
			->with('Pipelinq: POS refund rejected', ['id' => 'r1', 'userId' => 'manager-1']);

		$saved = $this->service()->rejectRefund(id: 'r1', reason: ' damaged box ', userId: 'manager-1');

		$this->assertSame(expected: ['save:posRefund_schema:r1', 'transition:r1:reject'], actual: $this->writes);
		$this->assertSame(expected: 'rejected', actual: $saved['status']);
	}//end testRejectingSavesTheReasonThroughTheObjectServiceThenTransitions()

	public function testRejectingStampsTheTimeAndTheTrimmedReasonOnTheSavedObject(): void {
		$payloads = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			fn (int|string $id, ?ObjectFindOptions $options = null): ObjectEntity => self::entity(uuid: (string)$id, payload: ['status' => 'pending'])
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) use (&$payloads): ObjectEntity {
				$payloads[] = $object;
				return self::entity(uuid: (string)$options->uuid, payload: $object);
			}
		);
		$this->objects = $objects;

		$this->service()->rejectRefund(id: 'r1', reason: ' damaged box ', userId: 'manager-1');

		$this->assertCount(expectedCount: 1, haystack: $payloads);
		$this->assertSame(expected: 'damaged box', actual: $payloads[0]['rejectionReason']);
		$this->assertNotEmpty(actual: $payloads[0]['rejectedAt']);
	}//end testRejectingStampsTheTimeAndTheTrimmedReasonOnTheSavedObject()

	public function testConfirmingSavesTheTotalsAndTheCompletionStampBeforeTheTransition(): void {
		$this->objects->method('findAll')->willReturn(value: [['id' => 'rl-1', 'originalLine' => 'ol', 'returnedQuantity' => 1]]);
		$this->logger->expects($this->once())->method('info')
			->with('Pipelinq: POS refund completed', ['id' => 'r1', 'userId' => 'manager-1']);

		$saved = $this->service()->confirmRefund(id: 'r1', userId: 'manager-1');

		$this->assertSame(
			expected: ['save:posRefundLine_schema:rl-1', 'save:posRefund_schema:r1', 'save:posRefund_schema:r1', 'transition:r1:complete'],
			actual: array_slice(array: $this->writes, offset: 0, length: 4)
		);
		$this->assertSame(expected: 'completed', actual: $saved['status']);
	}//end testConfirmingSavesTheTotalsAndTheCompletionStampBeforeTheTransition()

	public function testEditingRecalculatesAndSavesTheRefundThroughTheObjectService(): void {
		$this->objects->method('findAll')->willReturn(value: []);

		$this->service()->recalculateTotals(refundId: 'r1');

		$this->assertSame(expected: ['save:posRefund_schema:r1'], actual: $this->writes);
	}//end testEditingRecalculatesAndSavesTheRefundThroughTheObjectService()
}//end class
