<?php

/**
 * Unit tests for the PosCustomerHistory trait: which sales a customer's history lists, how each
 * row is summarised, the newest-first cap and the per-sale item count.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Support trait of PosCustomerLinkService, the point-of-sale specs carry the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\PosCustomerHistory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The pure decisions inside the customer-history trait.
 */
class PosCustomerHistoryTest extends TestCase {

	/**
	 * A host for the trait with the given line schema and object service.
	 *
	 * @param string $lineSchema    The configured posTransactionLine_schema.
	 * @param object $objectService What getObjectService() returns.
	 *
	 * @return object The host.
	 */
	private function host(string $lineSchema, object $objectService): object {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($app === 'pipelinq' && $key === 'posTransactionLine_schema') ? $lineSchema : $default
		);

		return new class ($appConfig, $objectService) {
			use PosCustomerHistory {
				summariseSales as private traitSummarise;
				newestWithItemCounts as private traitNewest;
			}

			public function __construct(private IAppConfig $appConfig, private object $objectService) {
			}

			private function toArray(mixed $object): array {
				return is_array($object) === true ? $object : (array)$object;
			}

			private function getObjectService(): object {
				return $this->objectService;
			}

			public function summarise(array $rows): array {
				return $this->traitSummarise(rows: $rows);
			}

			public function newest(array $history, int $cap, string $register): array {
				return $this->traitNewest(history: $history, cap: $cap, register: $register);
			}
		};
	}

	/**
	 * An object service whose findAll() returns a number of lines per transaction and records each call.
	 *
	 * @param array<string, int> $linesPer Line count per transaction id.
	 *
	 * @return object The service.
	 */
	private function lines(array $linesPer): object {
		return new class ($linesPer) {
			public array $calls = [];

			public function __construct(private array $linesPer) {
			}

			public function findAll(array $config): array {
				$this->calls[] = $config;
				$id = $config['filters']['transaction'];
				return array_fill(0, $this->linesPer[$id] ?? 0, ['id' => 'line']);
			}
		};
	}

	/**
	 * Drafts and parked sales are left out; every other status is summarised.
	 *
	 * @return void
	 */
	public function testDraftAndParkedSalesAreLeftOut(): void {
		$history = $this->host(lineSchema: '', objectService: $this->lines(linesPer: []))->summarise(
			rows: [
				['id' => 'a', 'status' => 'draft'],
				['id' => 'b', 'status' => 'parked'],
				['id' => 'c', 'status' => 'completed'],
				['id' => 'd', 'status' => 'refunded'],
				['id' => 'e'],
			]
		);

		$this->assertSame(['c', 'd', 'e'], array_column($history, 'id'));
	}

	/**
	 * A full row keeps its own figures and casts them to their types.
	 *
	 * @return void
	 */
	public function testARowIsSummarisedWithItsOwnFigures(): void {
		$history = $this->host(lineSchema: '', objectService: $this->lines(linesPer: []))->summarise(
			rows: [
				[
					'id'          => 'tx-1',
					'uuid'        => 'ignored',
					'reference'   => 'POS-0001',
					'confirmedAt' => '2026-12-01T10:00:00Z',
					'settledAt'   => '2026-12-02T10:00:00Z',
					'total'       => '12.50',
					'totalTax'    => 2,
					'tenderType'  => 'card',
					'status'      => 'completed',
				],
			]
		);

		$this->assertSame(
			[
				[
					'id'         => 'tx-1',
					'reference'  => 'POS-0001',
					'createdAt'  => '2026-12-01T10:00:00Z',
					'total'      => 12.5,
					'totalTax'   => 2.0,
					'tenderType' => 'card',
					'status'     => 'completed',
				],
			],
			$history
		);
	}

	/**
	 * A sparse row falls back to the uuid, the settlement time, then the @self block, and to cash.
	 *
	 * @return void
	 */
	public function testASparseRowFallsBackStepByStep(): void {
		$host = $this->host(lineSchema: '', objectService: $this->lines(linesPer: []));

		$byUuid = $host->summarise(rows: [['uuid' => 'u-1', 'settledAt' => '2026-11-30']])[0];
		$this->assertSame('u-1', $byUuid['id']);
		$this->assertSame('2026-11-30', $byUuid['createdAt']);

		$bySelf = $host->summarise(rows: [['@self' => ['id' => 's-1', 'created' => '2026-11-29']]])[0];
		$this->assertSame('s-1', $bySelf['id']);
		$this->assertSame('2026-11-29', $bySelf['createdAt']);
		$this->assertSame('', $bySelf['reference']);
		$this->assertSame(0.0, $bySelf['total']);
		$this->assertSame(0.0, $bySelf['totalTax']);
		$this->assertSame('cash', $bySelf['tenderType']);
		$this->assertSame('', $bySelf['status']);

		$nothing = $host->summarise(rows: [['@self' => 'not an array']])[0];
		$this->assertSame('', $nothing['id']);
		$this->assertSame('', $nothing['createdAt']);
	}

	/**
	 * The history is sorted newest first, capped, and each kept sale gets its line count.
	 *
	 * @return void
	 */
	public function testNewestFirstCappedWithItemCounts(): void {
		$service = $this->lines(linesPer: ['new' => 3, 'mid' => 1, 'old' => 7]);
		$history = $this->host(lineSchema: 'line-schema', objectService: $service)->newest(
			history: [
				['id' => 'old', 'createdAt' => '2026-10-01'],
				['id' => 'new', 'createdAt' => '2026-12-01'],
				['id' => 'mid', 'createdAt' => '2026-11-01'],
			],
			cap: 2,
			register: 'reg-1'
		);

		$this->assertSame(['new', 'mid'], array_column($history, 'id'));
		$this->assertSame([3, 1], array_column($history, 'itemCount'));
		$this->assertCount(2, $service->calls, 'the sale cut by the cap is not counted');
		$this->assertSame(
			['filters' => ['register' => 'reg-1', 'schema' => 'line-schema', 'transaction' => 'new'], 'limit' => 500],
			$service->calls[0]
		);
	}

	/**
	 * Without a line schema, or for a sale without an id, the count is 0 and nothing is read.
	 *
	 * @return void
	 */
	public function testNoSchemaOrNoIdCountsZeroWithoutReading(): void {
		$service = $this->lines(linesPer: ['tx' => 4]);
		$history = $this->host(lineSchema: '', objectService: $service)->newest(
			history: [['id' => 'tx', 'createdAt' => '2026-12-01']],
			cap: 5,
			register: 'reg'
		);
		$this->assertSame(0, $history[0]['itemCount']);

		$history = $this->host(lineSchema: 'line-schema', objectService: $service)->newest(
			history: [['id' => '', 'createdAt' => '2026-12-01']],
			cap: 5,
			register: 'reg'
		);
		$this->assertSame(0, $history[0]['itemCount']);
		$this->assertSame([], $service->calls);
	}

	/**
	 * A failing line read counts 0 instead of breaking the history.
	 *
	 * @return void
	 */
	public function testAFailingLineReadCountsZero(): void {
		$service = new class () {
			public function findAll(array $config): array {
				throw new RuntimeException('down');
			}
		};

		$history = $this->host(lineSchema: 'line-schema', objectService: $service)->newest(
			history: [['id' => 'tx', 'createdAt' => '2026-12-01']],
			cap: 1,
			register: 'reg'
		);

		$this->assertSame(0, $history[0]['itemCount']);
	}
}
