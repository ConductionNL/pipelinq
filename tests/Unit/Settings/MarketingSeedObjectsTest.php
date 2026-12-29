<?php

/**
 * Behavioural tests for the marketing segments and templates the example register ships.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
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
 *
 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-seed-data-includes-realistic-examples
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The example register holds the Dutch demo segments, each with a rule tree, and the campaign templates.
 */
class MarketingSeedObjectsTest extends TestCase {

	/**
	 * The example register's objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 */
	private function objectsOf(string $schema): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/pipelinq_example_register.json';
		$register = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		return array_values(
			array_filter(
				$register['components']['objects'],
				static fn (array $object): bool => (($object['@self']['schema'] ?? $object['schema'] ?? '') === $schema)
			)
		);
	}//end objectsOf()

	/**
	 * Whether a rule tree has an AND or OR group with at least one rule below it.
	 *
	 * @param array<string, mixed> $node The rule node.
	 *
	 * @return bool
	 */
	private function isGroupWithRules(array $node): bool {
		return in_array($node['type'] ?? '', ['AND', 'OR'], true) === true && ($node['children'] ?? []) !== [];
	}//end isGroupWithRules()

	/**
	 * At least five segments with the named Dutch examples, on contacts and customers, each with a rule tree of AND or OR.
	 *
	 * @return void
	 */
	public function testTheSegmentSeedsHaveRuleTrees(): void {
		$segments = $this->objectsOf('segment');
		$names = array_column($segments, 'name');

		$this->assertGreaterThanOrEqual(5, count($segments));
		foreach (['Gemeente Contact Blast', 'Enterprise High-Value', 'Inactive Leads', 'Retention Newsletter', 'Technical Leads'] as $name) {
			$this->assertContains($name, $names);
		}

		$this->assertSame($names, array_values(array_unique($names)), 'the segment names are unique');
		$this->assertEqualsCanonicalizing(['contact', 'customer'], array_values(array_unique(array_column($segments, 'entityType'))));
		foreach ($segments as $segment) {
			$this->assertTrue($this->isGroupWithRules($segment['rules']), $segment['name'].' has a rule tree');
		}
	}//end testTheSegmentSeedsHaveRuleTrees()

	/**
	 * At least three templates: two e-mail templates with the unsubscribe token and an SMS one without a footer.
	 *
	 * @return void
	 */
	public function testTheTemplateSeedsCoverEmailAndSms(): void {
		$byName = [];
		foreach ($this->objectsOf('campaignTemplate') as $template) {
			$byName[$template['name']] = $template;
		}

		$this->assertGreaterThanOrEqual(3, count($byName));
		foreach (['Q4 Product Launch', 'Renewal Reminder'] as $name) {
			$this->assertSame('email', $byName[$name]['channel'], $name);
			$this->assertStringContainsString('{{unsubscribe_link}}', json_encode($byName[$name]), $name);
		}

		$this->assertSame('sms', $byName['Appointment Confirmation']['channel']);
		$this->assertEmpty($byName['Appointment Confirmation']['footerOverride'] ?? '');
	}//end testTheTemplateSeedsCoverEmailAndSms()
}//end class
