<?php

/**
 * Pipelinq LeadSourceController.
 *
 * Controller for managing lead source tags via SystemTagService.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

/**
 * Controller for lead source management.
 *
 * @spec openspec/specs/lead-management/spec.md#requirement-lead-crud-mvp
 */
class LeadSourceController extends SystemTagController {
	private const OBJECT_TYPE = 'pipelinq_lead_source';

	/**
	 * The kind of tag this controller manages.
	 *
	 * @return SystemTagKind The kind.
	 */
	protected function tagKind(): SystemTagKind {
		return new SystemTagKind(objectType: self::OBJECT_TYPE, logLabel: 'LeadSourceController');
	}//end tagKind()
}//end class
