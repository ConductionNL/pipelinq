<?php

/**
 * Pipelinq RefusesInvalidWebhookSignature.
 *
 * The 422 answer of a webhook whose signature does not verify.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Logs a webhook whose signature failed and answers 422.
 *
 * The host class provides `IRequest $request` and `LoggerInterface $logger`.
 * 422 rather than 401 signals the signature failure without surfacing
 * session-auth status.
 *
 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
 */
trait RefusesInvalidWebhookSignature {

	/**
	 * Log the failed signature and answer 422.
	 *
	 * @param string $logMessage The warning to log, with the caller's address as context.
	 *
	 * @return JSONResponse The 422 refusal.
	 *
	 * @spec exclude shared plumbing of the controllers that use it, no spec surface of its own.
	 */
	private function invalidSignatureRefusal(string $logMessage): JSONResponse {
		$this->logger->warning($logMessage, ['ip' => $this->request->getRemoteAddress()]);

		return new JSONResponse(['error' => 'Invalid webhook signature'], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end invalidSignatureRefusal()
}//end trait
