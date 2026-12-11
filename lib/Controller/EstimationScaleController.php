<?php

/**
 * Pipelinq EstimationScaleController.
 *
 * The admin page's Schattingsschalen: list the sets, add one, switch one on
 * or off. Administrators only.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\EstimationScaleAdmin;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Routes for the Schattingsschalen section.
 *
 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
 */
class EstimationScaleController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest             $request The request.
	 * @param EstimationScaleAdmin $scales  Lists, adds and switches scales.
	 */
	public function __construct(
		IRequest $request,
		private readonly EstimationScaleAdmin $scales,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Every estimation scale.
	 *
	 * @return JSONResponse `scales`: id, name, scope, points (label, weight), active.
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(data: ['scales' => $this->scales->list()]);
	}//end index()

	/**
	 * Add a set, switched off.
	 *
	 * @param string $name   What the set is called.
	 * @param string $scope  What the set estimates.
	 * @param string $values The labels, separated by commas.
	 *
	 * @return JSONResponse 201, or the refusal with `error`.
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-admin-shall-keep-the-estimation-scales-on-the-admin-page-req-prj-010
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(string $name='', string $scope='', string $values=''): JSONResponse {
		return $this->answer(result: $this->scales->create(name: $name, scope: $scope, values: $values));
	}//end create()

	/**
	 * Switch a set on or off.
	 *
	 * @param string $id     The scale's id.
	 * @param bool   $active Whether to switch it on.
	 *
	 * @return JSONResponse 200, or the refusal with `error` (409 also names `blocking`).
	 *
	 * @spec openspec/specs/project-portfolio/spec.md#requirement-an-estimation-scale-shall-be-administered-with-one-active-set-per-scope-req-prj-004
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function setActive(string $id, bool $active): JSONResponse {
		return $this->answer(result: $this->scales->setActive(id: $id, active: $active));
	}//end setActive()

	/**
	 * A service result as a response: its status, the rest as the body.
	 *
	 * @param array<string, mixed> $result The result, with `status`.
	 *
	 * @return JSONResponse
	 */
	private function answer(array $result): JSONResponse {
		$status = (int)($result['status'] ?? 500);
		unset($result['status']);

		return new JSONResponse(data: $result, statusCode: $status);
	}//end answer()
}//end class
