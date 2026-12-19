<?php

/**
 * The crm-sales-and-service example set: configuration only.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/crm-setup-set-and-external-key/specs/crm-setup-set/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/example-sets/crm-sales-and-service.json and checks the
 * pipelines, stages and categories the spec names, and that it holds no records.
 */
class CrmSalesAndServiceSetTest extends TestCase {

	/**
	 * The set file, decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$file = __DIR__.'/../../../lib/Settings/example-sets/crm-sales-and-service.json';
		$set  = json_decode((string) file_get_contents($file), true);
		$this->assertIsArray($set, 'The set file does not parse.');
		$this->assertSame('crm-sales-and-service', $set['set']);

		return $set;
	}//end set()

	/**
	 * The pipeline with one title.
	 *
	 * @param string $title The pipeline title.
	 *
	 * @return array<string, mixed>
	 */
	private function pipeline(string $title): array {
		foreach ($this->set()['objects'] as $object) {
			if ($object['schema'] === 'pipeline' && $object['data']['title'] === $title) {
				return $object['data'];
			}
		}

		$this->fail('No pipeline '.$title.'.');
	}//end pipeline()

	/**
	 * Every object is a pipeline or a ticket category: no records.
	 *
	 * @return void
	 */
	public function testTheSetHoldsConfigurationOnly(): void {
		foreach ($this->set()['objects'] as $object) {
			$this->assertContains($object['schema'], ['pipeline', 'ticketCategory'], $object['key']);
			$this->assertSame('pipelinq', $object['register'], $object['key']);
		}
	}//end testTheSetHoldsConfigurationOnly()

	/**
	 * The Sales pipeline runs on leads, with won and lost closing it.
	 *
	 * @return void
	 */
	public function testTheSalesPipeline(): void {
		$sales = $this->pipeline(title: 'Sales');
		$this->assertSame('lead', $sales['propertyMappings'][0]['schemaSlug']);
		$this->assertSame(
			['Nieuw', 'Lead', 'Gekwalificeerd', 'Prospect', 'Offerte', 'Gewonnen', 'Verloren'],
			array_column($sales['stages'], 'name')
		);
		$won  = $sales['stages'][5];
		$lost = $sales['stages'][6];
		$this->assertTrue($won['isWon'] && $won['isClosed']);
		$this->assertTrue($lost['isClosed']);
		$this->assertArrayNotHasKey('isWon', $lost);
	}//end testTheSalesPipeline()

	/**
	 * The Service pipeline runs on tickets.
	 *
	 * @return void
	 */
	public function testTheServicePipeline(): void {
		$service = $this->pipeline(title: 'Service');
		$this->assertSame('ticket', $service['propertyMappings'][0]['schemaSlug']);
		$this->assertSame(
			['Nieuw', 'In behandeling', 'Wacht op klant', 'Opgelost', 'Gesloten'],
			array_column($service['stages'], 'name')
		);
		$this->assertTrue($service['stages'][4]['isClosed']);
	}//end testTheServicePipeline()

	/**
	 * The six ticket categories, each active.
	 *
	 * @return void
	 */
	public function testTheTicketCategories(): void {
		$keys = [];
		foreach ($this->set()['objects'] as $object) {
			if ($object['schema'] === 'ticketCategory') {
				$this->assertTrue($object['data']['active']);
				$keys[] = $object['data']['key'];
			}
		}

		$this->assertSame(['verstoring', 'klantvraag', 'implementatie', 'update', 'bug', 'wens'], $keys);
	}//end testTheTicketCategories()
}//end class
