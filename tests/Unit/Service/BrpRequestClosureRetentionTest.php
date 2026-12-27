<?php

/**
 * Tests for BrpRequestClosureRetention.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BrpRequestClosureRetention;
use OCA\Pipelinq\Service\Support\BrpClosureRetention;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Closing a request starts the retention period of the BRP persons fetched for it.
 */
#[CoversClass(BrpRequestClosureRetention::class)]
#[UsesClass(BrpClosureRetention::class)]
class BrpRequestClosureRetentionTest extends TestCase {

	/**
	 * An in-memory ObjectService over lookups and persons.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows     Rows per schema slug.
	 * @param bool                                      $failSave Whether a save throws.
	 *
	 * @return object
	 */
	private function objects(array $rows, bool $failSave = false): object {
		return new class($rows, $failSave) {
			/**
			 * The saves, as [uuid, schema, object].
			 *
			 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
			 */
			public array $saved = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, list<array<string, mixed>>> $rows     Rows per schema slug.
			 * @param bool                                      $failSave Whether a save throws.
			 */
			public function __construct(private array $rows, private bool $failSave) {
			}//end __construct()

			/**
			 * Rows of a schema matching every filter.
			 *
			 * @param object $target        The register and schema slugs.
			 * @param array  $filters       Property filters.
			 * @param bool   $_rbac         Unused.
			 * @param bool   $_multitenancy Unused.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function searchObjectsBySlug(object $target, array $filters, bool $_rbac = true, bool $_multitenancy = true): array {
				return array_values(array_filter(
					$this->rows[$target->schema] ?? [],
					static fn (array $row): bool => array_intersect_assoc($filters, $row) === $filters
				));
			}//end searchObjectsBySlug()

			/**
			 * Record a save.
			 *
			 * @param array  $object  The object.
			 * @param object $options The save options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, object $options): array {
				if ($this->failSave === true) {
					throw new RuntimeException('refused');
				}

				$this->saved[] = [$options->uuid, $options->target->schema, $object];
				return $object;
			}//end saveObject()
		};
	}//end objects()

	/**
	 * The persons of every lookup linked to the request get the date; others are left alone.
	 *
	 * @return void
	 */
	public function testSetsTheRetentionDateOnThePersonsOfTheRequest(): void {
		$objects = $this->objects(rows: [
			'brpLookupVerzoek' => [
				['@self' => ['id' => 'look-1'], 'linkedRequest' => 'req-1'],
				['@self' => ['id' => 'look-2'], 'linkedRequest' => 'req-1'],
				['@self' => ['id' => 'look-9'], 'linkedRequest' => 'req-9'],
			],
			'brpPersoon' => [
				['@self' => ['id' => 'p-1'], 'lookupRequestId' => 'look-1', 'surname' => 'Jansen', 'retentionTo' => '2026-12-04T00:00:00+00:00'],
				['@self' => ['id' => 'p-2'], 'lookupRequestId' => 'look-2', 'surname' => 'Vos'],
				['@self' => ['id' => 'p-9'], 'lookupRequestId' => 'look-9', 'surname' => 'Other'],
			],
		]);
		$service = new BrpRequestClosureRetention(objects: $objects, retention: new BrpClosureRetention(days: 7), logger: new NullLogger());

		$this->assertSame(expected: 2, actual: $service->apply(requestUuid: 'req-1', closedAt: '2026-12-03T10:00:00+00:00'));
		$this->assertSame(
			expected: [
				['p-1', 'brpPersoon', ['lookupRequestId' => 'look-1', 'surname' => 'Jansen', 'retentionTo' => '2026-12-10T10:00:00+00:00']],
				['p-2', 'brpPersoon', ['lookupRequestId' => 'look-2', 'surname' => 'Vos', 'retentionTo' => '2026-12-10T10:00:00+00:00']],
			],
			actual: $objects->saved
		);
	}//end testSetsTheRetentionDateOnThePersonsOfTheRequest()

	/**
	 * A request without lookups, or without a uuid, changes nothing.
	 *
	 * @return void
	 */
	public function testARequestWithoutLookupsChangesNothing(): void {
		$objects = $this->objects(rows: ['brpPersoon' => [['@self' => ['id' => 'p-1'], 'lookupRequestId' => 'look-1']]]);
		$service = new BrpRequestClosureRetention(objects: $objects, retention: new BrpClosureRetention(), logger: new NullLogger());

		$this->assertSame(expected: 0, actual: $service->apply(requestUuid: 'req-1', closedAt: '2026-12-03'));
		$this->assertSame(expected: 0, actual: $service->apply(requestUuid: '', closedAt: '2026-12-03'));
		$this->assertSame(expected: [], actual: $objects->saved);
	}//end testARequestWithoutLookupsChangesNothing()

	/**
	 * A person that cannot be saved is not counted, and the others still are tried.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsNotCounted(): void {
		$objects = $this->objects(
			rows: [
				'brpLookupVerzoek' => [['@self' => ['id' => 'look-1'], 'linkedRequest' => 'req-1']],
				'brpPersoon'       => [['@self' => ['id' => 'p-1'], 'lookupRequestId' => 'look-1']],
			],
			failSave: true
		);
		$service = new BrpRequestClosureRetention(objects: $objects, retention: new BrpClosureRetention(), logger: new NullLogger());

		$this->assertSame(expected: 0, actual: $service->apply(requestUuid: 'req-1', closedAt: '2026-12-03'));
	}//end testAFailedSaveIsNotCounted()
}//end class
