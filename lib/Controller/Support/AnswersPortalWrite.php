<?php

/**
 * Pipelinq AnswersPortalWrite.
 *
 * Reads a portal endpoint action's parameters and answers its write.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The answer of a portal endpoint action that writes for the client: a
 * refusal to its HTTP status (a foreign record counted by the brute-force
 * throttler), a failed write to 503. The using class provides `$request`,
 * `$throttler`, `$logger` and `THROTTLE_ACTION`.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
trait AnswersPortalWrite {

	/**
	 * The HTTP status of each refusal a portal write returns.
	 *
	 * @var array<string, int>
	 */
	private const PORTAL_REFUSALS = [
		'not_found' => Http::STATUS_NOT_FOUND,
		'not_open' => Http::STATUS_CONFLICT,
		'incomplete' => Http::STATUS_UNPROCESSABLE_ENTITY,
	];

	/**
	 * Run the write and answer it; a write that throws is logged with the failure line and answers 503.
	 *
	 * @param callable(): array<string, mixed> $write   The write.
	 * @param string                           $failure The log line when the write throws.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function answer(callable $write, string $failure): JSONResponse {
		try {
			$result = $write();
		} catch (Throwable $e) {
			$this->logger->warning($failure, ['reason' => $e->getMessage()]);
			return new JSONResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return $this->answerOf(result: $result);
	}//end answer()

	/**
	 * The write's result as a response: a refusal to its HTTP status, `not_found` counted by the throttler.
	 *
	 * @param array<string, mixed> $result The write's result with its `status`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
	 */
	private function answerOf(array $result): JSONResponse {
		$status = (string)($result['status'] ?? '');
		if (isset(self::PORTAL_REFUSALS[$status]) === false) {
			return new JSONResponse($result, Http::STATUS_OK);
		}

		if ($status === 'not_found') {
			$this->registerRejected();
		}

		return new JSONResponse(['error' => $status], self::PORTAL_REFUSALS[$status]);
	}//end answerOf()

	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 */
	private function text(string $name): string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * Count a rejected call for brute-force protection.
	 *
	 * @return void
	 */
	private function registerRejected(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: (string)$this->request->getRemoteAddress());
		} catch (Throwable) {
			// Throttling is best effort.
		}
	}//end registerRejected()
}//end trait
