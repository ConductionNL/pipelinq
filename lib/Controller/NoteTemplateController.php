<?php

/**
 * Pipelinq NoteTemplateController.
 *
 * The note templates a notes card offers under "Start from a template".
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
 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\Note\NoteTemplates;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Lists the note templates for a record kind; the admin page writes them through the settings endpoint.
 *
 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
 */
class NoteTemplateController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest      $request   The request.
	 * @param NoteTemplates $templates The note templates.
	 * @param CrmUserGuard  $guard     Lets CRM users through.
	 */
	public function __construct(
		IRequest $request,
		private readonly NoteTemplates $templates,
		private readonly CrmUserGuard $guard,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The templates for one record kind (`for`): those for every record and those for that kind.
	 *
	 * @param string $for The record kind (`client`, `lead`); empty lists every template.
	 *
	 * @return JSONResponse `results`: id, name, for, kind and body per template; 403 for a non-CRM user.
	 *
	 * @spec openspec/changes/note-templates-admin/specs/entity-notes/spec.md#requirement-note-templates-enterprise
	 */
	#[NoAdminRequired]
	public function index(string $for=''): JSONResponse {
		return $this->guard->respond(
			action: fn (): JSONResponse => new JSONResponse(data: ['results' => $this->templates->forScope(scope: $for)])
		);
	}//end index()
}//end class
