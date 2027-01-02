<?php

/**
 * The lead schema refuses an out-of-range probability and an assignee that is no user.
 *
 * Pipelinq writes leads through OpenRegister, which validates the saved object against the
 * schema. So the refusal of a probability of 150 and of an unknown assignee is the schema's
 * own `maximum`/`minimum` and `format: user`, and this test reads them from the register
 * configuration OpenRegister receives (the monolith with every fragment merged on top).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/lead-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

class LeadSchemaConstraintsTest extends TestCase {

	private const SETTINGS = __DIR__ . '/../../../lib/Settings';

	/**
	 * The lead schema's properties as OpenRegister receives them, fragments merged over the monolith.
	 *
	 * @return array<string, array<string, mixed>> The properties.
	 */
	private function leadProperties(): array {
		$fragments = glob(pattern: self::SETTINGS . '/register.d/*.json');
		sort(array: $fragments);
		$properties = [];
		foreach (array_merge([self::SETTINGS . '/pipelinq_register.json'], $fragments) as $file) {
			$register = json_decode(json: (string) file_get_contents(filename: $file), associative: true);
			$lead = $register['components']['schemas']['lead']['properties'] ?? [];
			$properties = array_replace_recursive($properties, $lead);
		}

		return $properties;
	}//end leadProperties()

	/**
	 * A probability is an integer from 0 to 100, so 150 is refused on save.
	 *
	 * @return void
	 */
	public function testProbabilityIsBoundedToAPercentage(): void {
		$probability = $this->leadProperties()['probability'];

		$this->assertSame(expected: 'integer', actual: $probability['type']);
		$this->assertSame(expected: 0, actual: $probability['minimum']);
		$this->assertSame(expected: 100, actual: $probability['maximum']);
	}//end testProbabilityIsBoundedToAPercentage()

	/**
	 * The assignee is a Nextcloud user id, so OpenRegister refuses a uid that is no user.
	 *
	 * @return void
	 */
	public function testAssigneeMustBeANextcloudUser(): void {
		$assignee = $this->leadProperties()['assignee'];

		$this->assertSame(expected: 'string', actual: $assignee['type']);
		$this->assertSame(expected: 'user', actual: $assignee['format']);
	}//end testAssigneeMustBeANextcloudUser()

	/**
	 * A lead's priority is ranked by its place in the enum, lowest first, and defaults to normal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/lead-management/spec.md
	 */
	public function testPriorityIsRankedLowToUrgentAndDefaultsToNormal(): void {
		$priority = $this->leadProperties()['priority'];

		$this->assertSame(expected: ['low', 'normal', 'high', 'urgent'], actual: $priority['enum']);
		$this->assertTrue(condition: $priority['x-enum-ranked']);
		$this->assertSame(expected: 'normal', actual: $priority['default']);
	}//end testPriorityIsRankedLowToUrgentAndDefaultsToNormal()
}//end class
