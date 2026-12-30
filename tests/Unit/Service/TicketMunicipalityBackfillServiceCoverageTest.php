<?php

/**
 * TicketMunicipalityBackfillService: the refusals and row shapes the main test leaves out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ObjectEventSilence;
use OCA\Pipelinq\Service\TicketMunicipalityBackfillService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Service\TicketMunicipalityBackfillService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class TicketMunicipalityBackfillServiceCoverageTest extends TestCase {

	/**
	 * A configured app config.
	 *
	 * @return IAppConfig
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'reg',
				'client_schema' => 'clients',
				'ticket_schema' => 'tickets',
				default => $default,
			}
		);
		return $config;
	}//end config()

	/**
	 * An object service running the operation in scope.
	 *
	 * @param callable(array<string, mixed>): array<int, mixed> $findAll What findAll answers.
	 *
	 * @return ObjectServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function objects(callable $findAll): ObjectServiceInterface {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $op): mixed => $op());
		$objects->method('findAll')->willReturnCallback(static fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $findAll($config));
		return $objects;
	}//end objects()

	/**
	 * The service.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param array<int, bool>       $active  What successive isActive calls answer.
	 * @param LoggerInterface|null   $logger  The logger.
	 *
	 * @return TicketMunicipalityBackfillService
	 */
	private function service(ObjectServiceInterface $objects, array $active, ?LoggerInterface $logger = null): TicketMunicipalityBackfillService {
		$silence = $this->createMock(ObjectEventSilence::class);
		$silence->method('isSupported')->willReturn(true);
		$silence->method('isActive')->willReturnOnConsecutiveCalls(...$active);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn(null);

		return new TicketMunicipalityBackfillService(
			appConfig: $this->config(),
			objectService: $objects,
			silence: $silence,
			groupManager: $groups,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end service()

	/**
	 * A system scope that answers nothing is reported as inactive.
	 *
	 * @return void
	 */
	public function testScopeAnsweringNothingIsInactive(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');

		self::assertSame(
			['status' => 'scope-inactive', 'filled' => 0, 'skipped' => 0, 'failed' => 0],
			$this->service($objects, [true])->backfill()
		);
	}//end testScopeAnsweringNothingIsInactive()

	/**
	 * A read that throws is logged and reported, with nothing written.
	 *
	 * @return void
	 */
	public function testReadFailureIsReported(): void {
		$objects = $this->objects(static function (): array {
			throw new RuntimeException('db down');
		});
		$objects->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Pipelinq: could not read clients or tickets for the municipality backfill',
			['exception' => 'db down']
		);

		self::assertSame(
			['status' => 'read-failed', 'filled' => 0, 'skipped' => 0, 'failed' => 0],
			$this->service($objects, [true], $logger)->backfill()
		);
	}//end testReadFailureIsReported()

	/**
	 * A scope that ends part-way stops the writes; JsonSerializable rows are
	 * read, and rows of another shape count as skipped.
	 *
	 * @return void
	 */
	public function testScopeEndingPartWayStopsAndRowShapes(): void {
		$client = new class implements \JsonSerializable {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'c1'], 'municipality' => 'mun-1'];
			}
		};
		$notArray = new class implements \JsonSerializable {
			/**
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'scalar';
			}
		};
		$objects = $this->objects(static fn (array $config): array => match ($config['filters']['schema']) {
			'clients' => [$client, $notArray, 42],
			default => [
				42,
				['id' => 't1', 'client' => 'c1'],
				['id' => 't2', 'client' => 'c1'],
			],
		});
		$objects->expects($this->never())->method('saveObject');

		// In scope at entry, out of scope at the first write.
		self::assertSame(
			['status' => 'scope-inactive', 'filled' => 0, 'skipped' => 1, 'failed' => 0],
			$this->service($objects, [true, false])->backfill()
		);
	}//end testScopeEndingPartWayStopsAndRowShapes()

	/**
	 * A ticket without an id is skipped even when its client has a municipality.
	 *
	 * @return void
	 */
	public function testATicketWithoutIdIsSkipped(): void {
		$objects = $this->objects(static fn (array $config): array => match ($config['filters']['schema']) {
			'clients' => [['id' => 'c1', 'municipality' => 'mun-1']],
			default => [['client' => 'c1']],
		});
		$objects->expects($this->never())->method('saveObject');

		self::assertSame(
			['status' => 'done', 'filled' => 0, 'skipped' => 1, 'failed' => 0],
			$this->service($objects, [true, true])->backfill()
		);
	}//end testATicketWithoutIdIsSkipped()
}//end class
