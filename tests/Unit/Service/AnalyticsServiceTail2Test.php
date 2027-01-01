<?php

/**
 * Tail coverage for AnalyticsService: unconfigured / failing OpenRegister
 * reads, period validation and `@self.id` object ids.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\AnalyticsService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Tail tests for AnalyticsService.
 */
#[CoversClass(\OCA\Pipelinq\Service\AnalyticsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ProductCategoryNames::class)]
#[UsesClass(\OCA\Pipelinq\Service\ReportingWindow::class)]
#[UsesTrait(\OCA\Pipelinq\Repair\Support\ReadsSchemaRows::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class AnalyticsServiceTail2Test extends TestCase {
	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $bySchema        Rows per schema key.
	 * @param bool                                            $registerMissing Leave `register` unconfigured.
	 * @param bool                                            $throw           Make findAll throw.
	 *
	 * @return AnalyticsService
	 */
	private function build(array $bySchema = [], bool $registerMissing = false, bool $throw = false): AnalyticsService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $appId, string $key, string $default = '') use ($registerMissing): string {
				if ($key === 'register') {
					return $registerMissing === true ? '' : 'register-1';
				}
				return $key;
			}
		);

		$this->logger = $this->createMock(LoggerInterface::class);

		$ticketService = $this->createMock(TicketService::class);
		$ticketService->method('findByType')->willReturn([]);

		return new AnalyticsService(
			appConfig: $appConfig,
			logger: $this->logger,
			ticketService: $ticketService,
			objectService: $this->objectService(bySchema: $bySchema, throw: $throw),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}

	/**
	 * A fixture-backed ObjectService (overrides findAll with the parent signature).
	 *
	 * @param array<string, array<int, array<string, mixed>>> $bySchema Rows per schema key.
	 * @param bool                                            $throw    Make findAll throw.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(array $bySchema, bool $throw): ObjectServiceInterface {
		return new class($bySchema, $throw) extends ObjectService {
			/**
			 * @param array<string, array<int, array<string, mixed>>> $bySchema Rows per schema key.
			 * @param bool                                            $throw    Make findAll throw.
			 */
			public function __construct(
				private array $bySchema,
				private bool $throw,
			) {
			}

			/**
			 * @param array<string, mixed> $config        The query configuration.
			 * @param bool                 $_rbac         Whether to enforce RBAC checks.
			 * @param bool                 $_multitenancy Whether to enforce tenant scoping.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(
				array $config = [],
				bool $_rbac = true,
				bool $_multitenancy = true,
			): array {
				if ($this->throw === true) {
					throw new \RuntimeException('or down');
				}
				return $this->bySchema[(string)($config['filters']['schema'] ?? '')] ?? [];
			}
		};
	}

	/**
	 * An unconfigured register is "no data": logged at info, nothing thrown.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegisterIsLoggedAndYieldsNoLeads(): void {
		$service = $this->build(registerMissing: true);
		$this->logger->expects($this->atLeastOnce())->method('info')->with(
			'[AnalyticsService] register or schema not configured',
			$this->callback(static fn (array $ctx): bool => isset($ctx['schemaKey']) === true)
		);

		$trend = $service->getTrends(metric: 'leads', period: 'week');

		$this->assertSame('leads', $trend['metric']);
		$this->assertSame(0, array_sum(array_column($trend['series'], 'value')));
	}

	/**
	 * A failing findAll is logged and surfaced as a generic RuntimeException.
	 *
	 * @return void
	 */
	public function testFindAllFailureIsWrappedWithoutLeakingTheCause(): void {
		$service = $this->build(throw: true);
		$this->logger->expects($this->once())->method('warning')->with(
			'[AnalyticsService] findAll failed',
			['schemaKey' => 'lead_schema', 'error' => 'or down']
		);

		try {
			$service->getOverview(period: 'week');
			$this->fail('Expected RuntimeException');
		} catch (RuntimeException $e) {
			$this->assertSame('Analytics query failed', $e->getMessage());
			$this->assertSame('or down', $e->getPrevious()?->getMessage());
		}
	}

	/**
	 * getOverview rejects an unknown period.
	 *
	 * @return void
	 */
	public function testGetOverviewRejectsUnknownPeriod(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid period');
		$this->build()->getOverview(period: 'decade');
	}

	/**
	 * getTrends rejects an unknown period for a valid metric.
	 *
	 * @return void
	 */
	public function testGetTrendsRejectsUnknownPeriod(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid period');
		$this->build()->getTrends(metric: 'leads', period: 'decade');
	}

	/**
	 * Object ids are read from `@self.id`: the revenue-by-category join works
	 * when transactions, products and categories carry only `@self.id`.
	 *
	 * @return void
	 */
	public function testRevenueByCategoryJoinsOnSelfIds(): void {
		$recent = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);
		$service = $this->build(bySchema: [
			'posTransaction_schema' => [
				['@self' => ['id' => 'txn-1'], 'status' => 'settled', 'settledAt' => $recent],
			],
			'posTransactionLine_schema' => [
				['transaction' => 'txn-1', 'product' => 'prod-1', 'lineTotal' => 12.5],
				['transaction' => 'txn-other', 'product' => 'prod-1', 'lineTotal' => 99],
			],
			'product_schema' => [
				['@self' => ['id' => 'prod-1'], 'category' => 'cat-1'],
			],
			'productCategory_schema' => [
				['@self' => ['id' => 'cat-1'], 'name' => 'Hardware'],
			],
		]);

		$trend = $service->getTrends(metric: 'revenue-by-product-category', period: 'month');

		$this->assertSame([['date' => 'Hardware', 'value' => 12.5]], $trend['series']);
	}
}
