<?php

/**
 * Repair step: the shipped contact and partner website forms create leads.
 *
 * Changes only the forms that still equal what shipped; see WebFormLeadDefaults.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Service\WebForm\WebFormLeadDefaults;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Moves untouched shipped website forms from a ticket to a lead.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */
class MoveWebsiteFormsToLeads implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param WebFormLeadDefaults $defaults Does the work.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly WebFormLeadDefaults $defaults,
	) {

	}//end __construct()

	/**
	 * The repair step name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	#[Override]
	public function getName(): string {
		return 'Let the shipped contact and partner website forms create leads';

	}//end getName()

	/**
	 * Run the repair step.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	#[Override]
	public function run(IOutput $output): void {
		$result = $this->defaults->run();
		$output->info(
			sprintf(
				'MoveWebsiteFormsToLeads: %d form(s) now create a lead, %d left as they are, %d could not be saved.',
				$result['moved'],
				$result['skipped'],
				$result['failed']
			)
		);

	}//end run()
}//end class
