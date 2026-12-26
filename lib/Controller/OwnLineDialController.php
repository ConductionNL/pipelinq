<?php

/**
 * Pipelinq OwnLineDialController.
 *
 * Places an outbound call from the signed-in agent's own line. The extension
 * is read from the agent's line, never from the request, so a manifest action
 * beside a phone number only has to send the number to dial.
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
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\CtiServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\DialLineReaderInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Click-to-dial from the agent's own line.
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
 */
class OwnLineDialController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request    The HTTP request.
	 * @param CrmPrivilegeCheck       $privilege  The session user and the CRM privilege check.
	 * @param DialLineReaderInterface $dialLines  Says whether a call can be placed from an agent's line.
	 * @param CtiServiceInterface     $ctiService Places the call through the telephony platform.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
	 */
	public function __construct(
		IRequest $request,
		private CrmPrivilegeCheck $privilege,
		private DialLineReaderInterface $dialLines,
		private CtiServiceInterface $ctiService,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Dial `targetNumber` from the signed-in agent's own extension.
	 *
	 * A line that is off answers 409 `no-dial-line`, a line on a call 409
	 * `line-busy`; an undialable number 400; a platform that refuses 502.
	 * Each call rings the agent's phone, so a user may place at most 30 a minute.
	 *
	 * @return JSONResponse The originate outcome, or the refusal.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-36.1
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function call(): JSONResponse {
		$refusal = $this->privilege->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$uid = $this->privilege->actingUserId();
		$line = $this->dialLines->forAgent(userId: $uid);
		$refusal = $this->lineRefusal(line: $line);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->dialFrom(uid: $uid, extension: $line['extension']);
	}//end call()

	/**
	 * The 409 for an agent without a usable line, or a line already on a call; null when it can dial.
	 *
	 * @param array{enabled: bool, extension: string, busy: bool} $line The agent's line.
	 *
	 * @return JSONResponse|null
	 */
	private function lineRefusal(array $line): ?JSONResponse {
		if ($line['enabled'] !== true || $line['extension'] === '') {
			return new JSONResponse(
				['error' => 'no-dial-line', 'message' => 'No telephony line is set up for you.'],
				Http::STATUS_CONFLICT
			);
		}

		if ($line['busy'] === true) {
			return new JSONResponse(['error' => 'line-busy', 'message' => 'Your line is on a call.'], Http::STATUS_CONFLICT);
		}

		return null;
	}//end lineRefusal()

	/**
	 * Dial the requested number from the agent's extension, when the dial rules allow it.
	 *
	 * @param string $uid       The agent.
	 * @param string $extension The agent's extension.
	 *
	 * @return JSONResponse The call result (200, or 502 when the exchange refused), or the dial-rule refusal.
	 */
	private function dialFrom(string $uid, string $extension): JSONResponse {
		$targetNumber = trim((string)$this->request->getParam('targetNumber', ''));
		$refusal = (new CtiDialRules())->refusal(targetNumber: $targetNumber, extension: $extension);
		if ($refusal !== null) {
			return $refusal;
		}

		$result = $this->ctiService->originateCall(userId: $uid, extension: $extension, targetNumber: $targetNumber);
		$status = Http::STATUS_BAD_GATEWAY;
		if ($result->success === true) {
			$status = Http::STATUS_OK;
		}

		return new JSONResponse($result->toArray(), $status);
	}//end dialFrom()
}//end class
