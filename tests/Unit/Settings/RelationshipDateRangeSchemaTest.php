<?php

/**
 * The relationship schema stores the date range of a relationship.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#scenario-relationship-with-date-range
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The register file declares a start date and an end date on a relationship, both as plain dates.
 */
#[CoversNothing]
class RelationshipDateRangeSchemaTest extends TestCase {

	/**
	 * The properties of the relationship schema, as the register file declares them.
	 *
	 * @return array<string, mixed>
	 */
	private function properties(): array {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/pipelinq_register.json'), true, flags: JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['relationship']['properties'];
	}//end properties()

	/**
	 * A relationship can store a start date and an end date, both as dates.
	 *
	 * @return void
	 */
	public function testARelationshipStoresBothDatesOfItsRange(): void {
		$properties = $this->properties();

		foreach (['startDate', 'endDate'] as $name) {
			$this->assertArrayHasKey($name, $properties, $name . ' is a relationship property');
			$this->assertSame('string', $properties[$name]['type'], $name);
			$this->assertSame('date', $properties[$name]['format'], $name . ' is a plain date');
		}
	}//end testARelationshipStoresBothDatesOfItsRange()

	/**
	 * Neither date is required, so a relationship without an end stays active.
	 *
	 * @return void
	 */
	public function testNeitherDateIsRequired(): void {
		$register = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/pipelinq_register.json'), true, flags: JSON_THROW_ON_ERROR);
		$required = ($register['components']['schemas']['relationship']['required'] ?? []);

		$this->assertNotContains('startDate', $required);
		$this->assertNotContains('endDate', $required);
	}//end testNeitherDateIsRequired()
}//end class
