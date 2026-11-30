<?php

/**
 * Pipelinq ValidationRefusal.
 *
 * Turns OpenRegister's validation failure on a save into the 422 the caller
 * can act on, with OpenRegister's own message, which names the field. Every
 * other failure stays the service's own 500.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use Throwable;

/**
 * A save's validation failure as a 422 refusal.
 *
 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
 */
final class ValidationRefusal {
	/**
	 * The 422 refusal for a validation failure, or null for any other failure.
	 *
	 * @param Throwable $failure What the save threw.
	 *
	 * @return array{status: int, error: string}|null
	 *
	 * @spec openspec/specs/party-kind-registry/spec.md#requirement-a-party-link-with-an-unaccepted-kind-shall-be-refused-on-the-write-req-pkr-004
	 */
	public function forFailure(Throwable $failure): ?array {
		if ($failure instanceof ValidationException || $failure instanceof CustomValidationException) {
			return ['status' => 422, 'error' => $failure->getMessage()];
		}

		return null;
	}//end forFailure()
}//end class
