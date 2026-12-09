<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Relationship;

use OCA\Pipelinq\Service\Relationship\RelationshipTypes;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The types in force are the configured list, else the shipped ones.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */
#[CoversClass(RelationshipTypes::class)]
class RelationshipTypesTest extends TestCase {

	/**
	 * Types over an app config that holds the given list.
	 *
	 * @param string $stored The stored JSON list.
	 *
	 * @return RelationshipTypes
	 */
	private function typesWith(string $stored): RelationshipTypes {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $key === RelationshipTypes::CONFIG_KEY ? $stored : $default
		);
		return new RelationshipTypes(appConfig: $config);
	}//end typesWith()

	/**
	 * Nothing configured: the shipped types.
	 *
	 * @return void
	 */
	public function testEmptyConfigReadsTheShippedTypes(): void {
		$types = $this->typesWith(stored: '');
		$this->assertSame('kind', $types->inverseOf(type: 'ouder'));
		$this->assertSame(['from' => 'organization', 'to' => 'naturalPerson'], $types->endKinds(type: 'werkgever'));
	}//end testEmptyConfigReadsTheShippedTypes()

	/**
	 * A configured type has its inverse and end kinds; a shipped one left out is unknown.
	 *
	 * @return void
	 */
	public function testConfiguredTypesReplaceTheShippedOnes(): void {
		$types = $this->typesWith(
			stored: json_encode(
				[
					['value' => 'adviseur van', 'inverse' => 'klant van', 'from' => 'naturalPerson', 'to' => 'organization'],
					['value' => 'klant van', 'inverse' => 'adviseur van', 'from' => 'organization', 'to' => 'naturalPerson'],
					['value' => 'buur', 'symmetric' => true],
				]
			)
		);

		$this->assertSame('klant van', $types->inverseOf(type: 'adviseur van'));
		$this->assertSame(['from' => 'naturalPerson', 'to' => 'organization'], $types->endKinds(type: 'adviseur van'));
		$this->assertSame('buur', $types->inverseOf(type: 'buur'));
		$this->assertNull($types->endKinds(type: 'buur'));
		$this->assertNull($types->endKinds(type: 'werkgever'));
	}//end testConfiguredTypesReplaceTheShippedOnes()

	/**
	 * A malformed stored list falls back to the shipped types.
	 *
	 * @return void
	 */
	public function testMalformedConfigFallsBackToTheShippedTypes(): void {
		$types = $this->typesWith(stored: '{"value": "x"}');
		$this->assertSame('kind', $types->inverseOf(type: 'ouder'));
	}//end testMalformedConfigFallsBackToTheShippedTypes()

	/**
	 * Only an empty value or a list of types with a value may be stored.
	 *
	 * @return void
	 */
	public function testIsStorable(): void {
		$this->assertTrue(RelationshipTypes::isStorable(raw: ''));
		$this->assertTrue(RelationshipTypes::isStorable(raw: '[{"value":"buur"}]'));
		$this->assertFalse(RelationshipTypes::isStorable(raw: 'not json'));
		$this->assertFalse(RelationshipTypes::isStorable(raw: '[]'));
		$this->assertFalse(RelationshipTypes::isStorable(raw: '[{"label":"no value"}]'));
		$this->assertFalse(RelationshipTypes::isStorable(raw: '{"value":"buur"}'));
		$this->assertFalse(RelationshipTypes::isStorable(raw: '[{"value":"buur"}, "ouder"]'));
		$this->assertNull(RelationshipTypes::parse(raw: '["ouder"]'));
	}//end testIsStorable()
}//end class
