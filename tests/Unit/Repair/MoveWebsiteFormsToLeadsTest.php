<?php

/**
 * Behavioural tests for the MoveWebsiteFormsToLeads repair step.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The repair step that moves the shipped website forms to leads.
 */
#[CoversClass(\OCA\Pipelinq\Repair\MoveWebsiteFormsToLeads::class)]
class MoveWebsiteFormsToLeadsTest extends TestCase {

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testItHasAName(): void {
		$step = new MoveWebsiteFormsToLeads($this->createMock(WebFormLeadDefaults::class));

		$this->assertSame('Let the shipped contact and partner website forms create leads', $step->getName());
	}//end testItHasAName()

	/**
	 * Running the step reports the moved, skipped and failed counts of the defaults.
	 *
	 * @return void
	 */
	public function testRunReportsTheCounts(): void {
		$defaults = $this->createMock(WebFormLeadDefaults::class);
		$defaults->expects($this->once())->method('run')->willReturn(['moved' => 2, 'skipped' => 1, 'failed' => 3]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'MoveWebsiteFormsToLeads: 2 form(s) now create a lead, 1 left as they are, 3 could not be saved.'
		);

		(new MoveWebsiteFormsToLeads($defaults))->run($output);
	}//end testRunReportsTheCounts()
}//end class
