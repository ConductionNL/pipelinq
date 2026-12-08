<?php

/**
 * Pipelinq LeadScoreCriteriaController.
 *
 * Reads and saves the lead score criteria of Algemeen > Leadbeheer >
 * Scorecriteria (board PqAdmin).
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\LeadScoreCriteriaServiceInterface;
use OCA\Pipelinq\Service\LeadScore\LeadScoreCriteriaException;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The lead score criteria, for administrators of Pipelinq's admin settings.
 *
 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
 */
class LeadScoreCriteriaController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request     The request.
	 * @param LeadScoreCriteriaServiceInterface $criteria    The criteria service.
	 * @param IUserSession                      $userSession The signed-in administrator.
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	public function __construct(
		IRequest $request,
		private readonly LeadScoreCriteriaServiceInterface $criteria,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The criteria in force.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(data: $this->criteria->current());
	}//end index()

	/**
	 * Save the criteria; a refusal answers with its status and reason.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/score-criteria-admin/specs/lead-management/spec.md#requirement-an-admin-sets-the-lead-score-criteria-req-lscore-004
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(): JSONResponse {
		$data = [
			'criteria'       => $this->request->getParam('criteria'),
			'valueThreshold' => $this->request->getParam('valueThreshold'),
			'qualifiedFrom'  => $this->request->getParam('qualifiedFrom'),
		];

		try {
			$saved = $this->criteria->save(data: $data, userId: (string) $this->userSession->getUser()?->getUID());
			return new JSONResponse(data: $saved);
		} catch (LeadScoreCriteriaException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getStatus());
		}
	}//end update()
}//end class
