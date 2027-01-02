<?php

/**
 * Pipelinq RequestChannelController.
 *
 * Controller for managing request channel tags via SystemTagService.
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
 * Controller for request channel management.
 *
 * @spec openspec/specs/omnichannel-registratie/spec.md#requirement-unified-contact-registration-form
 */
class RequestChannelController extends SystemTagController {
	private const OBJECT_TYPE = 'pipelinq_request_channel';

	/**
	 * The kind of tag this controller manages.
	 *
	 * @return SystemTagKind The kind.
	 */
	protected function tagKind(): SystemTagKind {
		return new SystemTagKind(objectType: self::OBJECT_TYPE, logLabel: 'RequestChannelController');
	}//end tagKind()
}//end class
