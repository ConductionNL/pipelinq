<?php

/**
 * Repair step: the system account gets the address book form contacts are written to.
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

use OCA\Pipelinq\Service\SystemAccountAddressBook;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;

/**
 * Creates the system account's default address book once.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */
class EnsureSystemAccountAddressBook implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param SystemAccountAddressBook $book Does the work.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly SystemAccountAddressBook $book,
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
		return 'Give the Pipelinq system account an address book for the contacts of website forms';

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
		$result = $this->book->ensure();
		$output->info('EnsureSystemAccountAddressBook: ' . $result . '.');

	}//end run()
}//end class
