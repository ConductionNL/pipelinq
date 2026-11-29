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
use OCA\Pipelinq\Service\WebForm\WebFormBindingOptions;
use OCA\Pipelinq\Service\WebForm\WebFormFinder;
use OCA\Pipelinq\Service\WebForm\WebFormOverview;
use OCP\AppFramework\Controller;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;
use stdClass;

/**
 * Answers the findings a website form would get on publishing.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
 */
class WebFormCheckController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request  The HTTP request.
	 * @param WebFormBindingCheckInterface $check    The check publishing runs.
	 * @param WebFormOverview              $overview What the Intake forms list shows per published form.
	 * @param WebFormBindingOptions        $options  What the binding screen offers: questions and properties.
	 */
	public function __construct(
		IRequest $request,
		private readonly WebFormBindingCheckInterface $check,
		private readonly WebFormOverview $overview,
		private readonly WebFormBindingOptions $options,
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

	/**
	 * GET /api/web-forms/overview: per published form, its submits this month and whether it needs a check.
	 *
	 * The same audience as the check: the list it feeds sits in pipelinq's admin settings.
	 *
	 * @return JSONResponse 200 `{ forms: { <id>: { submissionsThisMonth, needsCheck, findings } } }`,
	 *                      503 when the webForm schema is not configured.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function overview(): JSONResponse {
		try {
			$forms = $this->overview->forms();
		} catch (RuntimeException) {
			return new JSONResponse(['message' => 'Website forms are not configured yet'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		// An empty overview is still an object, so a client reads it by id either way.
		if ($forms === []) {
			return new JSONResponse(['forms' => new stdClass()]);
		}

		return new JSONResponse(['forms' => $forms]);
	}//end overview()

	/**
	 * GET /api/web-forms/binding-options: the questions of a Forms form and the properties of a destination.
	 *
	 * Query `formsFormId` (the Nextcloud Forms form) and `schema` (the destination). The same
	 * audience as the check: the binding screen sits in pipelinq's admin settings.
	 *
	 * @return JSONResponse 200 `{ formsAvailable, questions, properties }`; `properties` is null
	 *                      for a destination that does not exist.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-an-admin-links-each-question-of-a-nextcloud-forms-form-to-a-field-of-the-destination
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function bindingOptions(): JSONResponse {
		$formsFormId = (int)$this->request->getParam('formsFormId', 0);
		$schema = (string)$this->request->getParam('schema', '');

		return new JSONResponse(
			[
				'formsAvailable' => $this->options->formsAvailable(),
				'questions' => $this->options->questions(formsFormId: $formsFormId),
				'properties' => $this->options->properties(schemaRef: $schema),
			]
		);
	}//end bindingOptions()
}//end class
