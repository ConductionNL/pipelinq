<?php

/**
 * Behavioural tests for the marketing blast documentation: the CHANGELOG entry and the user guide.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Docs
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
 * @spec openspec/specs/marketing-docs/spec.md#requirement-feature-documentation
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Docs;

use PHPUnit\Framework\TestCase;

/**
 * The marketing blast feature is documented in the CHANGELOG and in a Dutch and an English user guide.
 */
class MarketingBlastDocsTest extends TestCase {

	/**
	 * Read a file of the repository.
	 *
	 * @param string $path Path relative to the repository root.
	 *
	 * @return string The file's text, empty when it is missing.
	 */
	private function read(string $path): string {
		$file = dirname(__DIR__, 3).'/'.$path;
		return is_file($file) === true ? (string) file_get_contents($file) : '';
	}//end read()

	/**
	 * The CHANGELOG entry names each part of the feature.
	 *
	 * @return void
	 */
	public function testChangelogEntrySummarisesTheFeature(): void {
		$changelog = $this->read('CHANGELOG.md');

		$this->assertNotSame('', $changelog);
		foreach (['Rule-based segments', 'Multi-channel sends', 'Compliance enforcement', 'A/B testing', 'Revenue attribution'] as $part) {
			$this->assertStringContainsString('**'.$part, $changelog, $part);
		}
	}//end testChangelogEntrySummarisesTheFeature()

	/**
	 * The English guide walks through the whole workflow.
	 *
	 * @return void
	 */
	public function testEnglishGuideCoversTheWorkflow(): void {
		$guide = $this->read('docs/user/marketing-blasts.md');

		$this->assertNotSame('', $guide);
		foreach (['## 1. Create a segment', '## 2. Create a compliant template', '## 3. Schedule and send a blast', '## 4. A/B testing', '## 5. Monitor delivery and attribution'] as $heading) {
			$this->assertStringContainsString($heading, $guide, $heading);
		}
	}//end testEnglishGuideCoversTheWorkflow()

	/**
	 * The Dutch guide has the same five sections as the English one.
	 *
	 * @return void
	 */
	public function testDutchGuideHasTheSameSections(): void {
		$english = $this->read('docs/user/marketing-blasts.md');
		$dutch   = $this->read('docs/user/marketing-blasts.nl.md');

		$this->assertNotSame('', $dutch);
		preg_match_all('/^## \d\. /m', $english, $en);
		preg_match_all('/^## \d\. /m', $dutch, $nl);
		$this->assertCount(5, $en[0]);
		$this->assertSame($en[0], $nl[0]);
		foreach (['## 1. Maak een segment', '## 3. Een blast inplannen en versturen', '## 5. Levering en attributie bewaken'] as $heading) {
			$this->assertStringContainsString($heading, $dutch, $heading);
		}
	}//end testDutchGuideHasTheSameSections()
}//end class
