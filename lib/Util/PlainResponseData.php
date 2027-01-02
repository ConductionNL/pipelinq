<?php

/**
 * Pipelinq PlainResponseData.
 *
 * The body of an endpoint's answer when it is a plain 200 with an object.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads what a page carries in place of an endpoint call: the answer's data,
 * or null when the answer is not a 200 or its data is not an array.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait PlainResponseData {
	/**
	 * The answer's data when it is a 200 carrying an array.
	 *
	 * @param DataResponse|JSONResponse $response The endpoint's answer.
	 *
	 * @return array<string, mixed>|null The data, or null.
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function plainData(DataResponse|JSONResponse $response): ?array {
		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end plainData()
}//end trait
