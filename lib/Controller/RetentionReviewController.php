<?php

/**
 * Pipelinq RetentionReview.
 *
 * The destruction lists that hold clients and contact persons.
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
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\OpenRegister\Service\Archival\ArchivistRole;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Retention\RetentionLists;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Lists the destruction lists that hold clients or contact persons for the archivist.
 *
 * Approve and reject go straight to OpenRegister's archival routes.
 *
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */
class RetentionReviewController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param RetentionLists    $lists     The destruction lists.
	 * @param IGroupManager     $groups    Answers whether the caller is an archivist.
	 * @param IL10N             $l10n      The localization service.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param IRequest          $request   The request.
	 */
	public function __construct(
		private RetentionLists $lists,
		private IGroupManager $groups,
		private IL10N $l10n,
		private CrmPrivilegeCheck $privilege,
		IRequest $request,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The destruction lists that hold clients or contact persons, newest first.
	 *
	 * @return JSONResponse The rows under `results`, or 403 for a caller who is not an archivist.
	 *
	 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$refusal = $this->privilege->translatedRefusal($this->l10n);
		if ($refusal !== null) {
			return $refusal;
		}

		if ((new ArchivistRole(groupManager: $this->groups))->isArchivistOrAdmin(uid: $this->privilege->actingUserId()) === false) {
			return new JSONResponse(['error' => 'archivist_required'], Http::STATUS_FORBIDDEN);
		}

		if ($this->lists->isConfigured() === false) {
			return new JSONResponse(['results' => [], 'configured' => false]);
		}

		return new JSONResponse(['results' => $this->lists->rows(), 'configured' => true]);
	}//end index()
}//end class
