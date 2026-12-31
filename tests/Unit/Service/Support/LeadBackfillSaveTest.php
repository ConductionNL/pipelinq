<?php

/**
 * Unit tests for the LeadBackfillSave trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use OCA\Pipelinq\Service\Support\LeadBackfillSave;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the LeadBackfillSave trait, through a small host class.
 */
class LeadBackfillSaveTest extends TestCase {

	/**
	 * Build a host whose container hands out the given object service.
	 *
	 * @param object          $objectService The object service the container returns.
	 * @param LoggerInterface $logger        The logger.
	 *
	 * @return object The host.
	 */
	private function host(object $objectService, LoggerInterface $logger): object {
		return new class($objectService, $logger) {
			use LeadBackfillSave;

			public object $container;

			public function __construct(object $objectService, public LoggerInterface $logger) {
				$this->container = new class($objectService) {
					public function __construct(private object $service) {
					}

					public function get(string $id): object {
						return $this->service;
					}
				};
			}

			public function save(array $lead, string $uuid, SchemaWriteTarget $target): string {
				return $this->saveBackfilledLead(lead: $lead, uuid: $uuid, target: $target);
			}
		};
	}//end host()

	/**
	 * A successful save is reported as fixed and sends the lead to the target's register and schema.
	 *
	 * @return void
	 */
	public function testSuccessfulSaveIsFixed(): void {
		$service = new class {
			public array $seen = [];

			public ?string $uuid = null;

			public function saveObject(object|array $object, mixed $options=null, mixed $_rbac=null, mixed $_multitenancy=null): void {
				$this->seen = [$object, $_rbac, $_multitenancy];
				$this->uuid = $options->uuid;
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$target = new SchemaWriteTarget($service, 'reg', 'sch', null);
		$result = $this->host($service, $logger)->save(['title' => 'Lead'], 'u1', $target);

		$this->assertSame('fixed', $result);
		$this->assertSame([['title' => 'Lead'], false, false], $service->seen);
		$this->assertSame('u1', $service->uuid, 'the lead is saved under the uuid it was backfilled for');
	}//end testSuccessfulSaveIsFixed()

	/**
	 * A failing save is logged with the lead uuid and reported as stuck, not thrown.
	 *
	 * @return void
	 */
	public function testFailingSaveIsStuckAndLogged(): void {
		$service = new class {
			public function saveObject(object|array $object, mixed $options=null, mixed $_rbac=null, mixed $_multitenancy=null): void {
				throw new RuntimeException('boom');
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with($this->anything(), ['uuid' => 'u2', 'error' => 'boom']);

		$target = new SchemaWriteTarget($service, 'reg', 'sch', null);

		$this->assertSame('stuck', $this->host($service, $logger)->save(['title' => 'Lead'], 'u2', $target));
	}//end testFailingSaveIsStuckAndLogged()
}//end class
