<?php

/**
 * Pipelinq SystemTagController.
 *
 * The list, create, rename and delete actions of an admin-managed kind of
 * system tag. A subclass names the kind; the actions are written once here.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\SystemTagServiceInterface;
use OCA\Pipelinq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for one kind of admin-managed system tag.
 *
 * @spec openspec/specs/admin-settings/spec.md
 */
abstract class SystemTagController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request          The request.
	 * @param SystemTagServiceInterface $systemTagService The system tag service.
	 * @param IUserSession              $userSession      The user session.
	 * @param LoggerInterface           $logger           The logger.
	 */
	public function __construct(
		IRequest $request,
		private SystemTagServiceInterface $systemTagService,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The kind of tag this controller manages.
	 *
	 * @return SystemTagKind The kind.
	 */
	abstract protected function tagKind(): SystemTagKind;

	/**
	 * List all tags of this kind.
	 *
	 * @return JSONResponse The response containing tags.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		return $this->tagActions()->index(user: $this->userSession->getUser());
	}//end index()

	/**
	 * Create a new tag of this kind.
	 *
	 * @return JSONResponse The response containing the created tag.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(): JSONResponse {
		return $this->tagActions()->create(name: $this->request->getParam('name', ''));
	}//end create()

	/**
	 * Rename a tag of this kind.
	 *
	 * @param string $id The tag ID.
	 *
	 * @return JSONResponse The response containing the renamed tag.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(string $id): JSONResponse {
		return $this->tagActions()->rename(id: $id, name: $this->request->getParam('name', ''));
	}//end update()

	/**
	 * Delete a tag of this kind.
	 *
	 * @param string $id The tag ID.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function destroy(string $id): JSONResponse {
		return $this->tagActions()->delete(id: $id, logger: $this->logger);
	}//end destroy()

	/**
	 * The actions on this controller's kind of tag.
	 *
	 * @return SystemTagActions The actions.
	 */
	private function tagActions(): SystemTagActions {
		return new SystemTagActions(systemTagService: $this->systemTagService, kind: $this->tagKind());
	}//end tagActions()
}//end class
