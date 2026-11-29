<?php

/**
 * Pipelinq BookingLinkChoicesController.
 *
 * What the signed-in user lets the other person choose behind their booking
 * link (board PqBoekingslink, "What the other person can choose"): read the
 * choices or save one or more of them. The uid comes from the session, never
 * from the request, so a user only ever reads and changes their own.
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
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use Closure;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Read or save the signed-in user's booking link choices.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkChoicesController extends Controller {

	/**
	 * The choices the API reads and saves.
	 *
	 * @var array<int, string>
	 */
	private const NAMES = ['duration', 'window', 'how'];

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The HTTP request.
	 * @param BookingLinkChoices $choices The choices.
	 * @param IUserSession       $session The signed-in user.
	 */
	public function __construct(
		IRequest $request,
		private readonly BookingLinkChoices $choices,
		private readonly IUserSession $session,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The signed-in user's choices.
	 *
	 * @return JSONResponse `duration` (15, 30 or 60), `window` and `how`, see `BookingLinkChoices`.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		return $this->forSignedInUser(
			answer: fn (string $uid): JSONResponse => new JSONResponse(self::named(choices: $this->choices->for(userId: $uid)))
		);
	}//end show()

	/**
	 * Save what the signed-in user sent; a choice left out is kept.
	 *
	 * A value that is not one of the options, or a body without any of the
	 * three, answers 400 and saves nothing.
	 *
	 * @return JSONResponse The choices after saving.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function update(): JSONResponse {
		return $this->forSignedInUser(answer: fn (string $uid): JSONResponse => $this->saveSent(uid: $uid));
	}//end update()

	/**
	 * Answer for the signed-in user, or 401 when nobody is signed in.
	 *
	 * @param Closure $answer Makes the answer from the user's uid.
	 *
	 * @return JSONResponse The answer.
	 */
	private function forSignedInUser(Closure $answer): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		return $answer($uid);
	}//end forSignedInUser()

	/**
	 * Save the choices the request carries for a user.
	 *
	 * @param string $uid The signed-in user.
	 *
	 * @return JSONResponse The choices after saving, or 400.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	private function saveSent(string $uid): JSONResponse {
		$sent = [];
		foreach (self::NAMES as $name) {
			$value = $this->request->getParam($name);
			if (is_string($value) === true || is_int($value) === true) {
				$sent[$name] = $value;
			} elseif ($value !== null) {
				$sent = [];
				break;
			}
		}

		$saved = null;
		if ($sent !== []) {
			$saved = $this->choices->save(userId: $uid, choices: $sent);
		}

		if ($saved === null) {
			return new JSONResponse(['message' => 'Not one of the options'], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(self::named(choices: $saved));
	}//end saveSent()

	/**
	 * The three choices the API names, without the window's minutes.
	 *
	 * @param array<string, mixed> $choices The choices from `BookingLinkChoices`.
	 *
	 * @return array{duration: int, window: string, how: string} The choices.
	 */
	private static function named(array $choices): array {
		return [
			'duration' => (int)$choices['duration'],
			'window' => (string)$choices['window'],
			'how' => (string)$choices['how'],
		];
	}//end named()
}//end class
