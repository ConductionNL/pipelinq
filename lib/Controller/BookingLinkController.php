<?php

/**
 * Pipelinq BookingLinkController.
 *
 * The signed-in user's own personal booking link: read it (made on first
 * read) or switch it off. The uid comes from the session, never from the
 * request, so a user only ever sees and withdraws their own link.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCA\Pipelinq\Service\BookingLink\BookingLinkTokens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;

/**
 * Read or withdraw the signed-in user's booking link.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The HTTP request.
	 * @param BookingLinkTokens  $tokens  The link tokens.
	 * @param IUserSession       $session The signed-in user.
	 * @param IURLGenerator      $urls    Builds the link's slots address.
	 * @param BookingLinkChoices $choices What the user lets the other person choose.
	 */
	public function __construct(
		IRequest $request,
		private readonly BookingLinkTokens $tokens,
		private readonly IUserSession $session,
		private readonly IURLGenerator $urls,
		private readonly BookingLinkChoices $choices,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The signed-in user's booking link, made on first read.
	 *
	 * @return JSONResponse `token`, `pageUrl` (the page the recipient opens), `slotsUrl` (the JSON list of free slots)
	 *                      and `choices` (`duration`, `window` and `how`, see `BookingLinkChoices`).
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function show(): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$token = $this->tokens->tokenFor(userId: $uid);
		return new JSONResponse(
			[
				'token' => $token,
				'pageUrl' => $this->urls->linkToRouteAbsolute('pipelinq.bookingLinkPage.show', ['token' => $token]),
				'slotsUrl' => $this->urls->linkToRouteAbsolute('pipelinq.publicBookingLink.slots', ['token' => $token]),
				'choices' => self::publicChoices(choices: $this->choices->for(userId: $uid)),
			]
		);
	}//end show()

	/**
	 * Save what the signed-in user lets the other person choose.
	 *
	 * The body may carry `duration` (15, 30 or 60), `window` and `how`; a
	 * choice left out is kept. A value that is not one of the options answers
	 * 400 and saves nothing.
	 *
	 * @return JSONResponse `choices` after saving.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function updateChoices(): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$sent = [];
		foreach (['duration', 'window', 'how'] as $choice) {
			$value = $this->request->getParam($choice);
			if ($value !== null) {
				$sent[$choice] = $value;
			}
		}

		$saved = null;
		if ($sent !== [] && self::scalars(values: $sent) === true) {
			$saved = $this->choices->save(userId: $uid, choices: $sent);
		}

		if ($saved === null) {
			return new JSONResponse(['message' => 'Not one of the options'], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['choices' => self::publicChoices(choices: $saved)]);
	}//end updateChoices()

	/**
	 * The choices as the API names them.
	 *
	 * @param array<string, mixed> $choices The choices from `BookingLinkChoices::for()`.
	 *
	 * @return array{duration: int, window: string, how: string} The three choices.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	private static function publicChoices(array $choices): array {
		return [
			'duration' => (int)$choices['duration'],
			'window' => (string)$choices['window'],
			'how' => (string)$choices['how'],
		];
	}//end publicChoices()

	/**
	 * Whether every value sent is a plain string or number.
	 *
	 * @param array<string, mixed> $values The values.
	 *
	 * @return bool True when none is a list or an object.
	 */
	private static function scalars(array $values): bool {
		foreach ($values as $value) {
			if (is_string($value) === false && is_int($value) === false) {
				return false;
			}
		}

		return true;
	}//end scalars()

	/**
	 * Switch the signed-in user's booking link off; the old link stops working.
	 *
	 * @return JSONResponse `revoked: true`.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function revoke(): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$this->tokens->revoke(userId: $uid);
		return new JSONResponse(['revoked' => true]);
	}//end revoke()
}//end class
