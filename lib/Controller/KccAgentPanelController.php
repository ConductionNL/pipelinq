<?php

/**
 * Pipelinq KccAgentPanelController.
 *
 * Answers the contact-centre agent panel: the signed-in agent's open calls and who is on the line.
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
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AgentPanelReaderInterface;
use OCA\Pipelinq\Middleware\CrmPrivileged;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The agent panel's data endpoint.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
class KccAgentPanelController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param IUserSession $userSession The session, for the acting user.
	 * @param AgentPanelReaderInterface $panel Reads the agent's open calls and the focused caller.
	 */
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private AgentPanelReaderInterface $panel,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The signed-in agent's open calls, with the focused one in full.
	 *
	 * The uid comes from the session, never from the request, so an agent can
	 * only ever see the calls that rang for them.
	 *
	 * @param string|null $callId The call to focus (`?callId=`); none focuses the newest.
	 *
	 * @return JSONResponse `{enabled, calls, call}`; `call` is null when no call is open.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	#[NoAdminRequired]
	#[CrmPrivileged]
	public function show(?string $callId = null): JSONResponse {
		return new JSONResponse(
			$this->panel->forAgent(userId: ($this->userSession->getUser()?->getUID() ?? ''), callId: $callId)
		);
	}//end show()
}//end class
