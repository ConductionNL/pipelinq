<?php

/**
 * Pipelinq CallReviewStore.
 *
 * Reads and saves the call review behind a coaching-point agreement. The host class provides objectService and logger.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Reads and saves the call review behind a coaching-point agreement. The host class provides objectService and logger.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait CallReviewStore {

	/**
	 * The review's data, or null when it cannot be read by the caller.
	 *
	 * @param string                                  $id    The review's id.
	 * @param array{register: string, schema: string} $where The register id and the call review schema id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function loadReview(string $id, array $where): ?array {
		if ($where['register'] === '' || $where['schema'] === '') {
			return null;
		}

		try {
			$found = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: $where['register'], schema: $where['schema']));
		} catch (Throwable $e) {
			$found = null;
		}

		if ($found === null) {
			return null;
		}

		return (array)$found->getObject();
	}//end loadReview()

	/**
	 * Save the review, or null when OpenRegister refuses it.
	 *
	 * @param array<string, mixed>                    $review The review's data.
	 * @param string                                  $id     The review's id.
	 * @param array{register: string, schema: string} $where  The register id and the call review schema id.
	 *
	 * @return object|null The saved object.
	 */
	private function saveReview(array $review, string $id, array $where): ?object {
		try {
			return $this->objectService->saveObject(
				object: $review,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $where['register'], schema: $where['schema']), uuid: $id)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: a coaching point could not be agreed', ['reviewId' => $id, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end saveReview()
}//end trait
