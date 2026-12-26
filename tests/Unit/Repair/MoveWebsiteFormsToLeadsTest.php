<?php

/**
 * Tests for the MoveWebsiteFormsToLeads repair step.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\MoveWebsiteFormsToLeads;
use OCA\Pipelinq\Service\WebForm\WebFormLeadDefaults;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The step runs the web form lead defaults once and reports their three counts.
 *
 * @covers \OCA\Pipelinq\Repair\MoveWebsiteFormsToLeads
 */
class MoveWebsiteFormsToLeadsTest extends TestCase {

	/**
	 * The name says what the step does.
	 *
	 * @return void
	 */
	public function testTheNameSaysWhatTheStepDoes(): void {
		$step = new MoveWebsiteFormsToLeads(defaults: $this->createMock(WebFormLeadDefaults::class));

		$this->assertSame('Let the shipped contact and partner website forms create leads', $step->getName());
	}//end testTheNameSaysWhatTheStepDoes()

	/**
	 * Run reports the moved, skipped and failed counts in that order.
	 *
	 * @return void
	 */
	public function testRunReportsTheMovedSkippedAndFailedCounts(): void {
		$defaults = $this->createMock(WebFormLeadDefaults::class);
		$defaults->expects($this->once())->method('run')->willReturn(['moved' => 2, 'skipped' => 5, 'failed' => 1]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'MoveWebsiteFormsToLeads: 2 form(s) now create a lead, 5 left as they are, 1 could not be saved.'
		);

		(new MoveWebsiteFormsToLeads(defaults: $defaults))->run($output);
	}//end testRunReportsTheMovedSkippedAndFailedCounts()
}//end class
