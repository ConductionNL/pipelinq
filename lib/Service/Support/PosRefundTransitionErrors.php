<?php

/**
 * Pipelinq PosRefundTransitionErrors.
 *
 * Maps a refund transition failure to the OCS exception the controller answers with.
 *
 * @category Service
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
 *
 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use ReflectionClass;

/**
 * Authorization denials answer 403; invalid-state, cap and guard denials 422;
 * a missing object 404; anything else is handed back unchanged.
 *
 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
 */
class PosRefundTransitionErrors {

	/**
	 * Map a TransitionEngine throwable to the correct OCS exception.
	 *
	 * Authorization denials → 403; invalid-state / cap / guard denials → 422;
	 * missing object → 404; otherwise the original is rethrown for the
	 * controller's generic 500 handler.
	 *
	 * @param \Throwable $e The engine throwable.
	 *
	 * @return \Throwable The mapped OCS exception (or the original on no match).
	 *
	 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
	 */
	public function map(\Throwable $e): \Throwable {
		$short = (new ReflectionClass($e))->getShortName();
		$message = $e->getMessage();

		// Per-object RBAC denial → 403.
		if ($short === 'NotAuthorizedException' || stripos($message, 'permission') !== false) {
			return $this->forbiddenFor(message: $message);
		}

		// Manager-authorization denial from PosRefundManagerGuard → 403.
		if (stripos($message, 'beheerder mag een retour') !== false) {
			return new OCSForbiddenException($message);
		}

		return $this->mapByMessage(e: $e, message: $message);
	}//end map()

	/**
	 * The 403 for an RBAC denial, carrying the engine's message when it has one.
	 *
	 * @param string $message The engine's message.
	 *
	 * @return OCSForbiddenException
	 *
	 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
	 */
	private function forbiddenFor(string $message): OCSForbiddenException {
		$forbidden = 'Geen toegang tot deze retour.';
		if ($message !== '') {
			$forbidden = $message;
		}

		return new OCSForbiddenException($forbidden);
	}//end forbiddenFor()

	/**
	 * Map a non-authorization transition failure by its message: 422, 404, or the original.
	 *
	 * @param \Throwable $e The original failure.
	 * @param string $message Its message.
	 *
	 * @return \Throwable
	 *
	 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
	 */
	private function mapByMessage(\Throwable $e, string $message): \Throwable {
		// Over-refund cap, invalid-state, or other precondition → 422.
		if ($this->isPreconditionFailure(message: $message) === true) {
			return new OCSBadRequestException($message);
		}

		if (stripos($message, 'not found') !== false) {
			return new OCSNotFoundException($message);
		}

		return $e;
	}//end mapByMessage()

	/**
	 * Whether a message reports an over-refund, an invalid-state transition or another precondition.
	 *
	 * @param string $message The engine's message.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-01-pos-lifecycle-guard-adoption/tasks.md#3.3
	 */
	private function isPreconditionFailure(string $message): bool {
		return stripos($message, 'overschrijdt') !== false
			|| stripos($message, 'not allowed from') !== false
			|| stripos($message, 'not declared') !== false
			|| stripos($message, 'ontbreekt') !== false
			|| stripos($message, 'Originele kassabon niet gevonden') !== false;
	}//end isPreconditionFailure()
}//end class
