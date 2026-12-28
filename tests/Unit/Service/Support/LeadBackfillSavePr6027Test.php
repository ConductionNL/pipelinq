<?php

/**
 * Behavioural tests for LeadBackfillSave.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\\Cti\\Adapter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Repair\Support\SchemaWriteTarget;
use OCA\Pipelinq\Service\Support\LeadBackfillSave;
use PHPUnit\Framework\TestCase;

/**
 * A backfilled lead is saved through the object service; a failure is logged and reported as stuck.
 *
 * @covers \OCA\Pipelinq\Service\Support\LeadBackfillSave
 */
class LeadBackfillSavePr6027Test extends TestCase {

	/**
	 * Build a host whose container returns the given object service.
	 *
	 * @param object $service The object service.
	 *
	 * @return object The host with a public `errors` log.
	 */
	private function host(object $service): object {
		$container = new class($service) {
			public function __construct(private object $service) {
			}

			public function get(string $id): object {
				return $this->service;
			}
		};
		$logger = new class {
			public array $errors = [];

			public function error(string $message, array $context=[]): void {
				$this->errors[] = [$message, $context];
			}
		};

		return new class($container, $logger) {
			use LeadBackfillSave;

			public function __construct(public object $container, public object $logger) {
			}

			public function save(array $lead, string $uuid, SchemaWriteTarget $target): string {
				return $this->saveBackfilledLead(lead: $lead, uuid: $uuid, target: $target);
			}
		};
	}//end host()

	/**
	 * A successful save reports fixed and passes the lead and uuid through.
	 *
	 * @return void
	 */
	public function testSuccessfulSaveIsFixed(): void {
		$service = new class {
			public array $calls = [];

			public function saveObject(...$args): void {
				$this->calls[] = $args;
			}
		};
		$host = $this->host($service);
		$target = new SchemaWriteTarget($service, 'reg', 'lead', null);

		$this->assertSame('fixed', $host->save(['title' => 'L'], 'u-1', $target));
		$this->assertSame(['title' => 'L'], $service->calls[0]['object']);
		$this->assertSame('u-1', $service->calls[0]['options']->uuid);
		$this->assertFalse($service->calls[0]['_rbac']);
		$this->assertFalse($service->calls[0]['_multitenancy']);
		$this->assertSame([], $host->logger->errors);
	}//end testSuccessfulSaveIsFixed()

	/**
	 * A thrown error is logged with the uuid and the lead is reported stuck.
	 *
	 * @return void
	 */
	public function testFailedSaveIsStuckAndLogged(): void {
		$service = new class {
			public function saveObject(...$args): void {
				throw new \RuntimeException('boom');
			}
		};
		$host = $this->host($service);
		$target = new SchemaWriteTarget($service, 'reg', 'lead', null);

		$this->assertSame('stuck', $host->save([], 'u-2', $target));
		$this->assertSame('u-2', $host->logger->errors[0][1]['uuid']);
		$this->assertSame('boom', $host->logger->errors[0][1]['error']);
	}//end testFailedSaveIsStuckAndLogged()
}//end class
