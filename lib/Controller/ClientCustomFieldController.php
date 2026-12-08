<?php

/**
 * Pipelinq ClientCustomFieldController.
 *
 * The custom client fields of Algemeen > Eigen klantvelden (board PqAdmin).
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
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ClientCustomFieldServiceInterface;
use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The custom client fields, for administrators of Pipelinq's admin settings.
 *
 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */
class ClientCustomFieldController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request     The request.
	 * @param ClientCustomFieldServiceInterface $fields      The fields service.
	 * @param IUserSession                      $userSession The signed-in administrator.
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function __construct(
		IRequest $request,
		private readonly ClientCustomFieldServiceInterface $fields,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The fields.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(data: ['fields' => $this->fields->fields()]);
	}//end index()

	/**
	 * Add a field.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(): JSONResponse {
		return $this->answer(step: fn () => $this->fields->add(data: $this->submitted()), status: 201);
	}//end create()

	/**
	 * Edit a field.
	 *
	 * @param string $key The field's key.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(string $key): JSONResponse {
		return $this->answer(step: fn () => $this->fields->update(key: $key, data: $this->submitted()));
	}//end update()

	/**
	 * How many clients have a value in a field.
	 *
	 * @param string $key The field's key.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function usage(string $key): JSONResponse {
		return $this->answer(step: fn () => ['key' => $key, 'count' => $this->fields->usage(key: $key)]);
	}//end usage()

	/**
	 * Delete a field; its values are cleared in the background.
	 *
	 * @param string $key The field's key.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function destroy(string $key): JSONResponse {
		$userId = (string) $this->userSession->getUser()?->getUID();
		return $this->answer(step: fn () => $this->fields->remove(key: $key, userId: $userId));
	}//end destroy()

	/**
	 * The submitted field.
	 *
	 * @return array<string, mixed>
	 */
	private function submitted(): array {
		return [
			'label'     => $this->request->getParam('label'),
			'type'      => $this->request->getParam('type'),
			'maxLength' => $this->request->getParam('maxLength'),
			'options'   => $this->request->getParam('options'),
		];
	}//end submitted()

	/**
	 * Run a step and answer with its result, or with the refusal's status and reason.
	 *
	 * @param callable $step   The step.
	 * @param integer  $status The status of a success.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $step, int $status=200): JSONResponse {
		try {
			return new JSONResponse(data: $step(), statusCode: $status);
		} catch (ClientCustomFieldException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->httpStatus);
		}
	}//end answer()
}//end class
