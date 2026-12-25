<?php

/**
 * What a website form that creates a lead needs before it is submitted.
 *
 * Ruben, 18 December 2026: the contact and partner forms of the websites land
 * as leads, the support form stays a ticket. A lead has no reporter fields: it
 * names a contact and a client. The lead listener (SubmittedLeadIntake) makes
 * those from what the visitor typed, so a form maps the visitor onto the
 * lead's `submitterName`, `submitterEmail`, `submitterPhone` and
 * `submitterOrganisation`. This class gives the lead its default pipeline when
 * the form fixes none (OpenRegister checks `pipeline` before any listener runs).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\WebForm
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

namespace OCA\Pipelinq\Service\WebForm;

use OCA\Pipelinq\Service\LeadPipelineDefault;

/**
 * Prepares the lead writes of a website form.
 *
 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
 */
class LeadFormWrites {

	/**
	 * The schema slug a lead write names.
	 *
	 * @var string
	 */
	public const LEAD_SCHEMA = 'lead';

	/**
	 * Constructor.
	 *
	 * @param LeadPipelineDefault|null $pipelines Finds the default lead pipeline; null leaves a write without one.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly ?LeadPipelineDefault $pipelines=null,
	) {

	}//end __construct()

	/**
	 * The writes with every lead write made ready to submit.
	 *
	 * @param array<int, array<string, mixed>> $writes The form's writes.
	 *
	 * @return array<int, array<string, mixed>> The writes; those not creating a lead are untouched.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function prepared(array $writes): array {
		$prepared = [];
		foreach ($writes as $write) {
			if ($this->isLead(write: $write) === true) {
				$write = $this->withPipeline(write: $write);
			}

			$prepared[] = $write;
		}

		return $prepared;

	}//end prepared()

	/**
	 * Whether a write creates a lead.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return bool
	 */
	private function isLead(array $write): bool {
		return (string)($write['schema'] ?? '') === self::LEAD_SCHEMA;

	}//end isLead()

	/**
	 * The write with the default lead pipeline fixed, unless the form already fixes one.
	 *
	 * @param array<string, mixed> $write The lead write.
	 *
	 * @return array<string, mixed> The write.
	 */
	private function withPipeline(array $write): array {
		$fixed = (array)($write['mapping']['fixed'] ?? []);
		if (trim((string)($fixed['pipeline'] ?? '')) !== '' || $this->pipelines === null) {
			return $write;
		}

		$pipeline = $this->pipelines->pipelineId();
		if ($pipeline === '') {
			return $write;
		}

		$fixed['pipeline'] = $pipeline;
		$write['mapping'] = array_merge((array)($write['mapping'] ?? []), ['fixed' => $fixed]);

		return $write;

	}//end withPipeline()
}//end class
