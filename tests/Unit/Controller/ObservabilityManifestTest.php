<?php

/**
 * Unit tests for the observability block Pipelinq ships in its manifest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-crm-entity-count-metrics
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * The metrics and health checks the OpenRegister observability engine renders come from `src/manifest.json`.
 */
class ObservabilityManifestTest extends TestCase {

	/**
	 * The shipped observability block.
	 *
	 * @return array<string, mixed>
	 */
	private static function observability(): array {
		$manifest = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true, 512, JSON_THROW_ON_ERROR);

		return $manifest['observability'];
	}//end observability()

	/**
	 * One declared metric by name.
	 *
	 * @param string $name The metric name.
	 *
	 * @return array<string, mixed>
	 */
	private static function metric(string $name): array {
		foreach (self::observability()['metrics'] as $metric) {
			if ($metric['name'] === $name) {
				return $metric;
			}
		}

		self::fail("The manifest declares no metric '$name'.");
	}//end metric()

	/**
	 * Clients and contacts are counted as gauges over their own schemas.
	 *
	 * @return void
	 */
	public function testClientAndContactTotalsAreGaugesOverTheirSchemas(): void {
		foreach (['clients_total' => 'client', 'contacts_total' => 'contact'] as $name => $schema) {
			$metric = self::metric(name: $name);

			self::assertSame('gauge', $metric['type']);
			self::assertSame(['kind' => 'objectCount', 'register' => 'pipelinq', 'schema' => $schema], $metric['source']);
		}
	}//end testClientAndContactTotalsAreGaugesOverTheirSchemas()

	/**
	 * Leads are counted per status and pipeline.
	 *
	 * @return void
	 */
	public function testLeadsAreCountedByStatusAndPipeline(): void {
		$metric = self::metric(name: 'leads_total');

		self::assertSame('gauge', $metric['type']);
		self::assertSame('objectCount', $metric['source']['kind']);
		self::assertSame('lead', $metric['source']['schema']);
		self::assertSame(['status', 'pipeline'], $metric['source']['groupBy']);
	}//end testLeadsAreCountedByStatusAndPipeline()

	/**
	 * Service requests are the tickets of type request, counted per status.
	 *
	 * @return void
	 */
	public function testServiceRequestsAreRequestTicketsCountedByStatus(): void {
		$source = self::metric(name: 'service_requests_total')['source'];

		self::assertSame('objectCount', $source['kind']);
		self::assertSame('ticket', $source['schema']);
		self::assertSame(['ticketType' => 'request'], $source['filter']);
		self::assertSame(['status'], $source['groupBy']);
	}//end testServiceRequestsAreRequestTicketsCountedByStatus()

	/**
	 * The pipeline value sums the lead value per pipeline, whatever the lead's status.
	 *
	 * @return void
	 */
	public function testPipelineValueSumsEveryLeadPerPipeline(): void {
		$source = self::metric(name: 'leads_value_total')['source'];

		self::assertSame('objectSum', $source['kind']);
		self::assertSame('lead', $source['schema']);
		self::assertSame('value', $source['field']);
		self::assertSame(['pipeline'], $source['groupBy']);
		self::assertArrayNotHasKey('filter', $source);
	}//end testPipelineValueSumsEveryLeadPerPipeline()

	/**
	 * Every declared metric has a name, a type and a help text, and no name is declared twice.
	 *
	 * @return void
	 */
	public function testEveryMetricIsNamedTypedAndDescribedOnce(): void {
		$names = [];
		foreach (self::observability()['metrics'] as $metric) {
			self::assertNotSame('', (string)($metric['name'] ?? ''));
			self::assertNotSame('', (string)($metric['type'] ?? ''));
			self::assertNotSame('', (string)($metric['help'] ?? ''));
			$names[] = $metric['name'];
		}

		self::assertSame(array_values(array_unique($names)), $names);
	}//end testEveryMetricIsNamedTypedAndDescribedOnce()

	/**
	 * The health check covers the database and, as degraded only, the filesystem.
	 *
	 * @return void
	 */
	public function testHealthChecksTheDatabaseAndTheFilesystemAsDegraded(): void {
		$checks = [];
		foreach (self::observability()['health']['checks'] as $check) {
			$checks[$check['id']] = $check;
		}

		self::assertSame('database', $checks['database']['type']);
		self::assertArrayNotHasKey('severity', $checks['database']);
		self::assertSame('filesystem', $checks['filesystem']['type']);
		self::assertSame('degraded', $checks['filesystem']['severity']);
	}//end testHealthChecksTheDatabaseAndTheFilesystemAsDegraded()
}//end class
