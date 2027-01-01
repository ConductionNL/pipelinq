<?php

/**
 * Pipelinq BulkChangesController.
 *
 * Lists the caller's bulk changes to clients and contacts, as the Bulk changes page shows them.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use DateTimeImmutable;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Exception\BulkJobRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\BulkJob\BulkJobReversalInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;
use OCA\OpenRegister\Service\BulkJob\ReversalRequest;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\BulkJob\BulkJobRows;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Lists the caller's own bulk changes to clients and contacts.
 *
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
class BulkChangesController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request   The request.
	 * @param BulkJobMapperInterface   $jobs      OpenRegister's bulk jobs.
	 * @param BulkJobRows              $rows      Turns jobs into page rows.
	 * @param BulkJobReversalInterface $reversal  Starts the reversal of a job.
	 * @param BulkJobServiceInterface  $service   Commits a previewed job.
	 * @param CrmPrivilegeCheck        $privilege The session user and the CRM privilege check.
	 * @param IAppConfig               $appConfig The app config holding the register and schema ids.
	 * @param IL10N                    $l10n      The localization service.
	 */
	public function __construct(
		IRequest $request,
		private BulkJobMapperInterface $jobs,
		private BulkJobRows $rows,
		private BulkJobReversalInterface $reversal,
		private BulkJobServiceInterface $service,
		private CrmPrivilegeCheck $privilege,
		private IAppConfig $appConfig,
		private IL10N $l10n,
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

		$jobs = $this->jobs->findJobsOf(startedBy: $this->privilege->actingUserId(), query: new ListQuery(limit: ListQuery::UNBOUNDED));
		$rows = $this->rows->rows(
			jobs: array_map(static fn (BulkJob $job): array => $job->jsonSerialize(), $jobs),
			register: $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', ''),
			schemas: [
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', ''),
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', ''),
			],
			now: new DateTimeImmutable()
		);

		return new JSONResponse(['results' => $rows]);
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

		$row = $this->undoableRow(id: $id);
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

		$row = $this->undoableRow(id: $id);
		if ($row === null) {
			return new JSONResponse(['error' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		if ($row['canUndo'] !== true) {
			return new JSONResponse(['error' => 'not_undoable', 'until' => $row['until']], Http::STATUS_CONFLICT);
		}

		$justification = $this->request->getParam('reason');
		if (is_string($justification) === false || trim($justification) === '') {
			$justification = 'Undo of bulk change '.$id;
		}

		try {
			$reversal = $this->reversal->reverse(
				request: new ReversalRequest(original: $this->jobs->find($id), actorUid: $this->privilege->actingUserId(), justification: $justification)
			);
			$committed = $this->service->commit(job: $reversal, justification: $justification);
		} catch (BulkJobRefusedException) {
			return new JSONResponse(['error' => 'refused'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($committed->jsonSerialize(), Http::STATUS_ACCEPTED);
	}//end undo()

	/**
	 * The page row of one of the caller's own client or contact jobs.
	 *
	 * @param int $id The bulk job id.
	 *
	 * @return array<string, mixed>|null The row, or null when it is not the caller's or not a client or contact job.
	 */
	private function undoableRow(int $id): ?array {
		try {
			$job = $this->jobs->find($id);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($job->getStartedBy() !== $this->privilege->actingUserId()) {
			return null;
		}

		$rows = $this->rows->rows(
			jobs: [$job->jsonSerialize()],
			register: $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', ''),
			schemas: [
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', ''),
				$this->appConfig->getValueString(AppIdentity::APP_ID, 'contact_schema', ''),
			],
			now: new DateTimeImmutable()
		);

		return $rows[0] ?? null;
	}//end undoableRow()
}//end class
