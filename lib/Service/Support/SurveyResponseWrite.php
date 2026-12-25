<?php

/**
 * Pipelinq SurveyResponseWrite.
 *
 * Writes a survey response to OpenRegister.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * Writes a survey response to OpenRegister.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait SurveyResponseWrite {

	/**
	 * Write the response.
	 *
	 * @param array<string, mixed> $response The response.
	 *
	 * @return string The response's uuid, or '' when it could not be written.
	 */
	private function writeResponse(array $response): string {
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'surveyResponse_schema', '');
		if ($register === '' || $schema === '') {
			return '';
		}

		try {
			$saved = $this->objectService->saveObject(
				object: $response,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema)),
				_rbac: false,
				_multitenancy: false
			);

			return (string)($saved->getUuid() ?? '');
		} catch (Throwable $e) {
			$this->logger->error(
				'SurveyResponseService: the response could not be saved',
				['exception' => $e->getMessage()]
			);

			return '';
		}
	}//end writeResponse()
}//end trait
