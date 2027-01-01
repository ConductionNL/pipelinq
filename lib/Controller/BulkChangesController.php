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
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\BulkJob\BulkJobRows;
use OCP\AppFramework\Controller;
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
	 * @param CrmPrivilegeCheck        $privilege The session user and the CRM privilege check.
	 * @param IAppConfig               $appConfig The app config holding the register and schema ids.
	 * @param IL10N                    $l10n      The localization service.
	 */
	public function __construct(
		IRequest $request,
		private BulkJobMapperInterface $jobs,
		private BulkJobRows $rows,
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
}//end class
