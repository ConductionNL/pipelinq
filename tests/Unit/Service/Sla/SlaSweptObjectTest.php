<?php

/**
 * Unit tests for SlaSweptObject.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Sla
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaSweptObject;
use PHPUnit\Framework\TestCase;

/**
 * An object the SLA sweep looks at.
 */
class SlaSweptObjectTest extends TestCase {

	/**
	 * A running SLA status is returned as it is.
	 *
	 * @return void
	 */
	public function testARunningSlaStatusIsActive(): void {
		$status = ['policyId' => 'p-1', 'pausedAt' => null];

		$this->assertSame(expected: $status, actual: (new SlaSweptObject(data: ['slaStatus' => $status], uuid: 'o-1'))->activeSlaStatus());
	}//end testARunningSlaStatusIsActive()

	/**
	 * No status, a status without a policy and a paused status are not active.
	 *
	 * @return void
	 */
	public function testMissingPolicylessAndPausedStatusesAreNotActive(): void {
		$this->assertNull(actual: (new SlaSweptObject(data: [], uuid: 'o-2'))->activeSlaStatus());
		$this->assertNull(actual: (new SlaSweptObject(data: ['slaStatus' => 'text'], uuid: 'o-3'))->activeSlaStatus());
		$this->assertNull(actual: (new SlaSweptObject(data: ['slaStatus' => ['policyId' => '']], uuid: 'o-4'))->activeSlaStatus());
		$paused = new SlaSweptObject(data: ['slaStatus' => ['policyId' => 'p-1', 'pausedAt' => '2026-12-01']], uuid: 'o-5');
		$this->assertNull(actual: $paused->activeSlaStatus());
	}//end testMissingPolicylessAndPausedStatusesAreNotActive()

	/**
	 * Setting a status returns a new object and leaves the original untouched.
	 *
	 * @return void
	 */
	public function testWithSlaStatusLeavesTheOriginalUntouched(): void {
		$original = new SlaSweptObject(data: ['title' => 'T', 'slaStatus' => ['policyId' => 'old']], uuid: 'o-6');

		$changed = $original->withSlaStatus(slaStatus: ['policyId' => 'new']);

		$this->assertSame(expected: 'old', actual: $original->data['slaStatus']['policyId']);
		$this->assertSame(expected: ['title' => 'T', 'slaStatus' => ['policyId' => 'new']], actual: $changed->data);
		$this->assertSame(expected: 'o-6', actual: $changed->uuid);
	}//end testWithSlaStatusLeavesTheOriginalUntouched()
}//end class
