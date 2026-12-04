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
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\AgentPanelReaderInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The agent panel's data endpoint.
 *
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */
class KccAgentPanelController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The HTTP request.
	 * @param CrmPrivilegeCheck $privilege The session user and the CRM privilege check.
	 * @param AgentPanelReaderInterface $panel Reads the agent's open calls and the focused caller.
	 */
	public function __construct(
		IRequest $request,
		private CrmPrivilegeCheck $privilege,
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
	 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	#[NoAdminRequired]
	public function show(?string $callId = null): JSONResponse {
		// A caller's number and their open items are CRM data.
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		return new JSONResponse(
			$this->panel->forAgent(userId: $this->privilege->actingUserId(), callId: $callId)
		);
	}//end show()
}//end class
