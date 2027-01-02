<?php

/**
 * Coverage tests for RetentionMetadataBackfillService: a schema whose records
 * cannot be read and a record that cannot be written both count as failed.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\RetentionMetadataBackfillService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Coverage tests for RetentionMetadataBackfillService.
 */
#[CoversClass(\OCA\Pipelinq\Service\RetentionMetadataBackfillService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class RetentionMetadataBackfillServiceCoverageTest extends TestCase {

	/**
	 * Build the service over an object store and OpenRegister services.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param object                 $objects       The MagicMapper stand-in.
	 * @param LoggerInterface        $logger        The logger.
	 *
	 * @return RetentionMetadataBackfillService
	 */
	private function service(ObjectServiceInterface $objectService, object $objects, LoggerInterface $logger): RetentionMetadataBackfillService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ['register' => 'reg', 'client_schema' => 'sch'][$key] ?? $default
		);
		$registers = new class {
			/**
			 * Find a register.
			 *
			 * @param mixed ...$args Unused.
			 *
			 * @return Register
			 */
			public function find(mixed ...$args): Register {
				$register = new Register();
				$register->setId(3);

				return $register;
			}
		};
		$schemas = new class {
			/**
			 * Find a schema.
			 *
			 * @param mixed ...$args Unused.
			 *
			 * @return Schema
			 */
			public function find(mixed ...$args): Schema {
				return new Schema();
			}
		};
		$byClass = [
			'OCA\\OpenRegister\\Service\\RetentionService' => new \stdClass(),
			'OCA\\OpenRegister\\Db\\MagicMapper' => $objects,
			'OCA\\OpenRegister\\Db\\RegisterMapper' => $registers,
			'OCA\\OpenRegister\\Db\\SchemaMapper' => $schemas,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $class): object => $byClass[$class]);

		return new RetentionMetadataBackfillService($appConfig, $objectService, $container, $logger, new RegisterResolverService($appConfig));
	}//end service()

	/**
	 * Records that cannot be listed count one failure and are warned.
	 *
	 * @return void
	 */
	public function testUnreadableRecordsCountAsFailed(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Pipelinq: could not read records for the retention backfill', ['schema' => 'sch', 'exception' => 'down']);

		$counts = $this->service($objectService, new \stdClass(), $logger)->backfill(['client_schema']);

		$this->assertSame(['status' => 'done', 'applied' => 0, 'skipped' => 0, 'failed' => 1], $counts);
	}//end testUnreadableRecordsCountAsFailed()

	/**
	 * A record that cannot be read is logged and counted as failed.
	 *
	 * @return void
	 */
	public function testFailingRecordCountsAsFailed(): void {
		$row = $this->createMock(ObjectEntityInterface::class);
		$row->method('getUuid')->willReturn('u1');
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([$row]);
		$objects = new class {
			/**
			 * Fail to find the record.
			 *
			 * @param MagicIdentifierFind $find  The lookup.
			 * @param RegisterSchema|null $table The table.
			 * @param bool                $_rbac Unused.
			 * @param bool                $_multitenancy Unused.
			 *
			 * @return object
			 */
			public function findObject(MagicIdentifierFind $find, ?RegisterSchema $table = null, bool $_rbac = true, bool $_multitenancy = true): object {
				throw new RuntimeException('locked');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Pipelinq: could not apply retention metadata to a record', ['uuid' => 'u1', 'exception' => 'locked']);

		$counts = $this->service($objectService, $objects, $logger)->backfill(['client_schema']);

		$this->assertSame(['status' => 'done', 'applied' => 0, 'skipped' => 0, 'failed' => 1], $counts);
	}//end testFailingRecordCountsAsFailed()
}//end class
