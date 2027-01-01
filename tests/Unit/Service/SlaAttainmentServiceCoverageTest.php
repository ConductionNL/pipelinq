<?php

/**
 * Coverage tests for SlaAttainmentService: unconfigured / unavailable / failing sources.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Pipelinq\Service\SlaAttainmentService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\SlaAttainmentService::class)]
#[UsesClass(\OCA\Pipelinq\Service\SlaAttainmentFigures::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectServiceLookup::class)]
#[UsesClass(\OCA\Pipelinq\Service\BreachTally::class)]
#[UsesClass(\OCA\Pipelinq\Service\SlaGrouping::class)]
class SlaAttainmentServiceCoverageTest extends TestCase {
	private const CONFIG = [
		'sla_register' => '26',
		'sla_breach_event_schema' => '296',
		'sla_policy_schema' => '295',
		'register' => '24',
		'client_schema' => '242',
		'callback_schema' => '250',
	];

	private LoggerInterface $logger;
	private TicketService $tickets;

	protected function setUp(): void {
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->tickets = $this->createMock(TicketService::class);
	}

	/**
	 * @param array<string, string> $config  App config.
	 * @param mixed                 $service Object service, or a Throwable the container throws.
	 */
	private function service(array $config, mixed $service): SlaAttainmentService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$container = $this->createMock(ContainerInterface::class);
		if ($service instanceof \Throwable) {
			$container->method('get')->willThrowException($service);
		} else {
			$container->method('get')->willReturn($service);
		}
		return new SlaAttainmentService($container, $appConfig, $this->tickets, $this->logger);
	}

	public function testUnconfiguredRegisterReadsNothing(): void {
		$objectService = new class {
			public int $calls = 0;

			public function findAll(array $config): array {
				$this->calls++;
				return [];
			}
		};
		$result = $this->service([], $objectService)->compute(['bucket' => 'day', 'date' => '2026-10-01']);
		$this->assertSame(0, $result['breached']);
		$this->assertSame(0, $result['total']);
		$this->assertSame(0, $objectService->calls);
	}

	public function testMissingObjectServiceIsLoggedAndReadsAsEmpty(): void {
		$this->logger->expects($this->once())->method('warning')
			->with('SlaAttainmentService: ObjectService not available', ['error' => 'no OR']);
		$result = $this->service(self::CONFIG, new RuntimeException('no OR'))->compute(['bucket' => 'day', 'date' => '2026-10-01']);
		$this->assertSame(0, $result['breached']);
		$this->assertSame(0, $result['total']);
	}

	public function testFailingFindAllIsLoggedAndReadsAsEmpty(): void {
		$objectService = new class {
			public function findAll(array $config): array {
				throw new RuntimeException('db gone');
			}
		};
		$this->logger->expects($this->once())->method('warning')
			->with('SlaAttainmentService: findAll failed', ['error' => 'db gone']);
		$result = $this->service(self::CONFIG, $objectService)->compute(['bucket' => 'day', 'date' => '2026-10-01']);
		$this->assertSame(0, $result['breached']);
	}

	public function testTrackedRowsAreNormalisedFromJsonSerializable(): void {
		$met = new class implements JsonSerializable {
			public function jsonSerialize(): mixed {
				return [
					'id' => 't1',
					'slaStatus' => [
						'policyId' => 'p1',
						'targets' => [['kind' => 'resolution', 'status' => 'met', 'withAt' => '2026-10-01T09:00:00+00:00']],
					],
				];
			}
		};
		$scalarJson = new class implements JsonSerializable {
			public function jsonSerialize(): mixed {
				return 'not an array';
			}
		};
		$this->tickets->method('findByType')->willReturnCallback(
			static fn (string $type): array => ($type === TicketService::TYPE_REQUEST ? [$met, $scalarJson, 42] : [])
		);
		$objectService = new class {
			public function findAll(array $config): array {
				return [];
			}
		};
		$result = $this->service(self::CONFIG, $objectService)->compute(['bucket' => 'day', 'date' => '2026-10-01']);
		$this->assertSame(1, $result['met']);
		$this->assertSame(1, $result['total']);
	}
}//end class
