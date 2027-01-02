<?php

/**
 * Pipelinq SlaEscalationRunTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Sla
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaEscalationRun;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the escalation run value object.
 */
class SlaEscalationRunTest extends TestCase {
	/**
	 * The run carries the object, targets and fired level it was built with.
	 *
	 * @return void
	 */
	public function testARunKeepsWhatItWasBuiltWith(): void {
		$targets = [['kind' => 'response', 'percentage' => 80]];
		$run = new SlaEscalationRun(object: new SlaTrackedObject(type: 'request', id: 'req-1'), targets: $targets, alreadyFired: 2);

		$this->assertSame(expected: 'request', actual: $run->object->type);
		$this->assertSame(expected: 'req-1', actual: $run->object->id);
		$this->assertSame(expected: $targets, actual: $run->targets);
		$this->assertSame(expected: 2, actual: $run->alreadyFired);
	}//end testARunKeepsWhatItWasBuiltWith()
}//end class
