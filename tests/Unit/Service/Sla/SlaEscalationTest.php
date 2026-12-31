<?php

/**
 * Unit tests for SlaEscalation.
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
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-escalation-chain-execution
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaEscalation;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use PHPUnit\Framework\TestCase;

/**
 * An escalation step read with its defaults.
 */
class SlaEscalationTest extends TestCase {

	/**
	 * Build an escalation over a step.
	 *
	 * @param array<string, mixed> $step The step.
	 *
	 * @return SlaEscalation
	 */
	private function escalation(array $step): SlaEscalation {
		return new SlaEscalation(policy: [], object: new SlaTrackedObject(type: 'ticket', id: 't-1'), step: $step, level: 2);
	}//end escalation()

	/**
	 * An empty step notifies the assignee through a Nextcloud notification, with no template.
	 *
	 * @return void
	 */
	public function testAnEmptyStepUsesTheDefaults(): void {
		$escalation = $this->escalation(step: []);

		$this->assertSame(expected: 'nextcloud-notification', actual: $escalation->channel());
		$this->assertSame(expected: 'assignee', actual: $escalation->notify());
		$this->assertSame(expected: '', actual: $escalation->templateId());
		$this->assertSame(expected: 2, actual: $escalation->level);
	}//end testAnEmptyStepUsesTheDefaults()

	/**
	 * A declared step overrides the defaults and the template id is trimmed.
	 *
	 * @return void
	 */
	public function testADeclaredStepOverridesTheDefaults(): void {
		$escalation = $this->escalation(step: ['channel' => 'email', 'notify' => 'manager', 'templateId' => '  tpl-9 ']);

		$this->assertSame(expected: 'email', actual: $escalation->channel());
		$this->assertSame(expected: 'manager', actual: $escalation->notify());
		$this->assertSame(expected: 'tpl-9', actual: $escalation->templateId());
	}//end testADeclaredStepOverridesTheDefaults()
}//end class
