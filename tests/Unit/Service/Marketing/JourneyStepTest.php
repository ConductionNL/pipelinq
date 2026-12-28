<?php

/**
 * Unit tests for JourneyStep.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-journey-refuses-a-send-without-consent-and-names-the-contact
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\JourneyStep;
use PHPUnit\Framework\TestCase;

/**
 * A journey step reads its action, segment and template.
 */
class JourneyStepTest extends TestCase {

	/**
	 * A journey with nothing declared yields empty values.
	 *
	 * @return void
	 */
	public function testAnEmptyJourneyYieldsEmptyValues(): void {
		$step = new JourneyStep(journeyId: 'j-1', journey: []);

		$this->assertSame(expected: [], actual: $step->action());
		$this->assertSame(expected: '', actual: $step->segmentId());
		$this->assertSame(expected: '', actual: $step->templateId());
	}//end testAnEmptyJourneyYieldsEmptyValues()

	/**
	 * A declared journey yields its action, a trimmed segment id and its template id.
	 *
	 * @return void
	 */
	public function testADeclaredJourneyYieldsItsValues(): void {
		$step = new JourneyStep(
			journeyId: 'j-2',
			journey: ['audienceSegment' => ' seg-3 ', 'action' => ['type' => 'email', 'templateId' => 'tpl-5']]
		);

		$this->assertSame(expected: 'j-2', actual: $step->journeyId);
		$this->assertSame(expected: ['type' => 'email', 'templateId' => 'tpl-5'], actual: $step->action());
		$this->assertSame(expected: 'seg-3', actual: $step->segmentId());
		$this->assertSame(expected: 'tpl-5', actual: $step->templateId());
	}//end testADeclaredJourneyYieldsItsValues()
}//end class
