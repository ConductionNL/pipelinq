<?php

/**
 * Unit tests for the observability block of the manifest.
 *
 * OpenRegister's observability engine serves the metrics and health checks
 * from the `observability` block of src/manifest.json at request time, so the
 * metric names, labels, sums and checks the prometheus-metrics scenarios
 * describe hold exactly as long as that block declares them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/prometheus-metrics/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the metrics and health checks the manifest declares.
 */
class ObservabilityManifestCrmGaugesTest extends TestCase {
	/**
	 * The observability block of the shipped manifest.
	 *
	 * @var array<string, mixed>
	 */
	private array $observability;

	/**
	 * Load the observability block of the manifest.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$manifest = json_decode(
			(string) file_get_contents(__DIR__.'/../../../src/manifest.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);
		$this->observability = $manifest['observability'];
	}//end setUp()

	/**
	 * Find a declared metric by name, without the engine's pipelinq_ prefix.
	 *
	 * @param string $name The metric name.
	 *
	 * @return array<string, mixed>
	 */
	private function metric(string $name): array {
		foreach ($this->observability['metrics'] as $metric) {
			if ($metric['name'] === $name) {
				return $metric;
			}
		}

		$this->fail('Metric '.$name.' is not declared.');
	}//end metric()

	/**
	 * Find a declared health check by id.
	 *
	 * @param string $id The check id.
	 *
	 * @return array<string, mixed>
	 */
	private function check(string $id): array {
		foreach ($this->observability['health']['checks'] as $check) {
			if ($check['id'] === $id) {
				return $check;
			}
		}

		$this->fail('Health check '.$id.' is not declared.');
	}//end check()

	/**
	 * Clients and contacts are each counted as one ungrouped gauge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-client-and-contact-totals
	 */
	public function testClientsAndContactsAreCountedAsGauges(): void {
		foreach (['clients_total' => 'client', 'contacts_total' => 'contact'] as $name => $schema) {
			$metric = $this->metric($name);

			$this->assertSame('gauge', $metric['type']);
			$this->assertSame('objectCount', $metric['source']['kind']);
			$this->assertSame('pipelinq', $metric['source']['register']);
			$this->assertSame($schema, $metric['source']['schema']);
			$this->assertArrayNotHasKey('groupBy', $metric['source']);
			$this->assertArrayNotHasKey('filter', $metric['source']);
		}
	}//end testClientsAndContactsAreCountedAsGauges()

	/**
	 * Leads are counted per status and pipeline.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-lead-counts-by-status-and-pipeline
	 */
	public function testLeadsAreCountedByStatusAndPipeline(): void {
		$metric = $this->metric('leads_total');

		$this->assertSame('gauge', $metric['type']);
		$this->assertSame('objectCount', $metric['source']['kind']);
		$this->assertSame('lead', $metric['source']['schema']);
		$this->assertSame(['status', 'pipeline'], $metric['source']['groupBy']);
	}//end testLeadsAreCountedByStatusAndPipeline()

	/**
	 * Service requests are the tickets of type request, counted per status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-service-request-counts-by-status
	 */
	public function testServiceRequestsAreCountedByStatus(): void {
		$metric = $this->metric('service_requests_total');

		$this->assertSame('objectCount', $metric['source']['kind']);
		$this->assertSame('ticket', $metric['source']['schema']);
		$this->assertSame(['ticketType' => 'request'], $metric['source']['filter']);
		$this->assertSame(['status'], $metric['source']['groupBy']);
	}//end testServiceRequestsAreCountedByStatus()

	/**
	 * Pipeline value sums the lead value per pipeline, with no status filter.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-pipeline-value-by-pipeline-name
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-pipeline-value-excludes-lost-leads
	 */
	public function testPipelineValueSumsEveryLeadPerPipeline(): void {
		$metric = $this->metric('leads_value_total');

		$this->assertSame('gauge', $metric['type']);
		$this->assertSame('objectSum', $metric['source']['kind']);
		$this->assertSame('lead', $metric['source']['schema']);
		$this->assertSame('value', $metric['source']['field']);
		$this->assertSame(['pipeline'], $metric['source']['groupBy']);
		$this->assertArrayNotHasKey('filter', $metric['source'], 'the full pipeline is tracked, whatever the status');
	}//end testPipelineValueSumsEveryLeadPerPipeline()

	/**
	 * The database check is declared without a lowered severity, and the
	 * filesystem check only degrades the health.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-database-failure-produces-error-status
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-filesystem-failure-produces-degraded-status
	 */
	public function testOnlyTheFilesystemCheckIsDegradedSeverity(): void {
		$database   = $this->check('database');
		$filesystem = $this->check('filesystem');

		$this->assertSame('database', $database['type']);
		$this->assertArrayNotHasKey('severity', $database, 'a database failure keeps the default, failing severity');
		$this->assertSame('filesystem', $filesystem['type']);
		$this->assertSame('degraded', $filesystem['severity']);
	}//end testOnlyTheFilesystemCheckIsDegradedSeverity()

	/**
	 * The manifest declares the five CRM gauges and the two health checks,
	 * and nothing else: the counters, histogram, conversion rate and
	 * dependency checks the spec describes are not built.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#scenario-conversion-rate-calculation
	 */
	public function testTheManifestDeclaresOnlyTheFiveCrmGauges(): void {
		$names = array_column($this->observability['metrics'], 'name');
		sort($names);

		$this->assertSame(
			['clients_total', 'contacts_total', 'leads_total', 'leads_value_total', 'service_requests_total'],
			$names
		);
		$this->assertSame(['gauge'], array_values(array_unique(array_column($this->observability['metrics'], 'type'))));
		$this->assertSame(['database', 'filesystem'], array_column($this->observability['health']['checks'], 'id'));
	}//end testTheManifestDeclaresOnlyTheFiveCrmGauges()
}//end class
