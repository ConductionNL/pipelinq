<?php

/**
 * Pipelinq WebFormCheckController.
 *
 * Checks a website form as publishing would, without saving it (board
 * PqIntakeFormulier, "Publiceren controleert de sleutel en de verplichte
 * velden en weigert bij een fout"). The admin screen asks this before it
 * offers Publish, so the findings (a required field no question fills, a key
 * another published form uses, an unknown question) show next to the form.
 * Saving stays where it is: OpenRegister's save, with the same check on every
 * save path (WebFormBindingListener).
 *
 * This class names no class of another app: the check reaches OpenRegister
 * through pipelinq's own contract.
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
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\WebFormBindingCheckInterface;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCP\AppFramework\Controller;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the findings a website form would get on publishing.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */
class WebFormCheckController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request The HTTP request.
	 * @param WebFormBindingCheckInterface $check   The check publishing runs.
	 */
	public function __construct(
		IRequest $request,
		private readonly WebFormBindingCheckInterface $check,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * POST /api/web-forms/check: the findings of `form` as if it were published; nothing is stored.
	 *
	 * Admins, and users delegated pipelinq's admin settings: a form's binding is set-up. A form
	 * with its `id` is checked as that stored form, so its own key is not
	 * "already in use".
	 *
	 * @return JSONResponse 200 `{ publishable, findings }`, 400 when `form` is not an object.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/tasks.md#task-3.5
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function check(): JSONResponse {
		$form = $this->request->getParam('form');
		if (is_array($form) === false || array_is_list($form) === true) {
			return new JSONResponse(['message' => 'Send the form as an object in "form"'], Http::STATUS_BAD_REQUEST);
		}

		$findings = $this->check->findings(form: ['status' => WebFormFinder::PUBLISHED] + $form);
		return new JSONResponse(['publishable' => ($findings === []), 'findings' => array_values($findings)]);
	}//end check()
}//end class
