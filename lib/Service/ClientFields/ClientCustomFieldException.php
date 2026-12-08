<?php

/**
 * Pipelinq ClientCustomFieldException.
 *
 * A refused change of the custom client fields, with the HTTP status that
 * answers it.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ClientFields;

use RuntimeException;

/**
 * A refused change of the custom client fields.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
class ClientCustomFieldException extends RuntimeException {
	/**
	 * A refusal and the HTTP status that answers it: 400 for an invalid field,
	 * 404 for an unknown field, 409 for a key already in use, 503 when the client
	 * schema cannot be reached or saved.
	 *
	 * @param string  $message    What was refused, in English; the page translates it.
	 * @param integer $httpStatus The HTTP status.
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function __construct(string $message, public readonly int $httpStatus) {
		parent::__construct(message: $message, code: $httpStatus);
	}//end __construct()
}//end class
