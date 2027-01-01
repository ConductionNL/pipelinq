<?php

/**
 * Pipelinq BulkChanges.
 *
 * The caller's bulk changes to clients and contacts, and undoing one of them.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/clients-bulk-edit-and-undo/specs/client-bulk-changes/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\BulkJob\BulkChanges;
use OCA\Pipelinq\Service\BulkJob\UndoRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Lists the caller's own bulk changes to clients and contacts, and undoes them.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
class BulkChangesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param BulkChanges       $changes   The caller's bulk changes.
	 * @param IL10N             $l10n      The localization service.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param IRequest          $request   The request.
	 */
	public function __construct(
		private BulkChanges $changes,
		private IL10N $l10n,
		private CrmPrivilegeCheck $privilege,
		IRequest $request,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The caller's bulk changes to clients and contacts, newest first.
	 *
	 * @return JSONResponse The rows under `results`.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(['results' => $this->changes->list(uid: $this->privilege->actingUserId())]);
	}//end index()

	/**
	 * What undoing one of the caller's bulk changes would do, without doing it.
	 *
	 * @param int $id The bulk job id.
	 *
	 * @return JSONResponse The fields and record count, or 404 for a job the caller did not start, or 409 when it can no longer be undone.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	#[NoAdminRequired]
	public function undoPreview(int $id): JSONResponse {
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		$row = $this->changes->row(uid: $this->privilege->actingUserId(), id: $id);
		if ($row === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		if ($row['canUndo'] !== true) {
			return new JSONResponse(['error' => 'not_undoable', 'until' => $row['until']], Http::STATUS_CONFLICT);
		}

		return new JSONResponse(['records' => $row['records'], 'fields' => $row['fields'], 'until' => $row['until']]);
	}//end undoPreview()

	/**
	 * Undo one of the caller's bulk changes: reverse it, then commit the reversal with the reason.
	 *
	 * @param int $id The bulk job id.
	 *
	 * @return JSONResponse 202 with the reversal job, 404, 409 or 422.
	 *
	 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
	 */
	#[NoAdminRequired]
	public function undo(int $id): JSONResponse {
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$result = $this->changes->undo(request: new UndoRequest(uid: $this->privilege->actingUserId(), id: $id, reason: $this->reasonFor(id: $id)));
		} catch (BulkJobRefusedException) {
			return new JSONResponse(['error' => 'refused'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($result, $this->statusOf(result: $result));
	}//end undo()

	/**
	 * The reason the caller typed, or a default naming the job.
	 *
	 * @param int $id The bulk job id.
	 *
	 * @return string The reason.
	 */
	private function reasonFor(int $id): string {
		$reason = $this->request->getParam('reason');
		if (is_string($reason) === true && trim($reason) !== '') {
			return $reason;
		}

		return 'Undo of bulk change '.$id;
	}//end reasonFor()

	/**
	 * The HTTP status of an undo result.
	 *
	 * @param array<string, mixed> $result The service's answer.
	 *
	 * @return int The status.
	 */
	private function statusOf(array $result): int {
		return match ($result['error'] ?? null) {
			'not_found' => Http::STATUS_NOT_FOUND,
			'not_undoable' => Http::STATUS_CONFLICT,
			default => Http::STATUS_ACCEPTED,
		};
	}//end statusOf()
}//end class
