<?php

/**
 * Tests for the schema row reader the repair steps share.
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Repair
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use Exception;
use OCA\Pipelinq\Repair\Support\ReadsSchemaRows;
use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reading every row of one schema as the system.
 */
class ReadsSchemaRowsTest extends TestCase {
	/**
	 * The config findAll was last asked with.
	 *
	 * @var array<string,mixed>
	 */
	private array $config = [];

	/**
	 * Build a reader over a fake object service.
	 *
	 * @param array<int,mixed>|Exception $answer The rows, or what findAll throws.
	 * @param LoggerInterface            $logger The logger.
	 *
	 * @return object The reader with a public read().
	 */
	private function reader(array|Exception $answer, LoggerInterface $logger): object {
		$test = $this;
		$service = new class($answer, $test) {
			public function __construct(private readonly array|Exception $answer, private readonly ReadsSchemaRowsTest $test) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->test->record(config: $config, rbac: $_rbac, multitenancy: $_multitenancy);
				if ($this->answer instanceof Exception) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
		$target = new SchemaWriteTarget($service, 'reg-1', 'sch-1', null);

		return new ReadsSchemaRowsHarness($logger, $target);
	}//end reader()

	/**
	 * Remember what findAll was asked.
	 *
	 * @param array<string,mixed> $config       The config.
	 * @param bool                $rbac         The rbac flag.
	 * @param bool                $multitenancy The multitenancy flag.
	 *
	 * @return void
	 */
	public function record(array $config, bool $rbac, bool $multitenancy): void {
		$this->config = $config + ['rbac' => $rbac, 'multitenancy' => $multitenancy];
	}//end record()

	/**
	 * The rows are read for the register and schema, as the system, with the batch limit.
	 *
	 * @return void
	 */
	public function testRowsAreReadForTheSchemaAsTheSystem(): void {
		$rows = $this->reader([['id' => 'a'], ['id' => 'b']], $this->createMock(LoggerInterface::class))->read();

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $rows);
		$this->assertSame(['register' => 'reg-1', 'schema' => 'sch-1'], $this->config['filters']);
		$this->assertSame(10000, $this->config['limit']);
		$this->assertFalse($this->config['rbac']);
		$this->assertFalse($this->config['multitenancy']);
	}//end testRowsAreReadForTheSchemaAsTheSystem()

	/**
	 * A read that fails is logged and yields no rows.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndYieldsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('findAll failed'),
			['schema' => 'sch-1', 'error' => 'database is away']
		);

		$this->assertSame([], $this->reader(new Exception('database is away'), $logger)->read());
	}//end testAFailedReadIsLoggedAndYieldsNothing()
}//end class

/**
 * Exposes the trait's private reader to the test above.
 */
class ReadsSchemaRowsHarness {
	use ReadsSchemaRows;

	private const BATCH_LIMIT = 10000;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface   $logger The logger the trait writes to.
	 * @param SchemaWriteTarget $target The schema to read.
	 *
	 * @return void
	 */
	public function __construct(private readonly LoggerInterface $logger, private readonly SchemaWriteTarget $target) {
	}//end __construct()

	/**
	 * Read every row of the target.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 */
	public function read(): array {
		return $this->readAll(target: $this->target);
	}//end read()
}//end class
