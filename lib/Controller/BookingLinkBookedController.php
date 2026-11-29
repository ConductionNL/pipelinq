<?php

/**
 * Pipelinq BookingLinkBookedController.
 *
 * The appointments booked through the signed-in user's own booking link, as
 * My booking link lists them under "Booked through the link" (board
 * PqBoekingslink). The uid comes from the session, so a user only reads
 * their own list.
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
use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Read the bookings made through the signed-in user's booking link.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkBookedController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest       $request The HTTP request.
	 * @param IUserSession   $session The signed-in user.
	 * @param BookingLinkLog $log     The bookings made through the link.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $session,
		private readonly BookingLinkLog $log,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The appointments booked through the signed-in user's link, the latest first.
	 *
	 * Switching a link off keeps the list: the appointments stay in the calendar.
	 *
	 * @return JSONResponse `results`: per booking `start`, `end`, `name`, `channel` (`phone`, `video`,
	 *                      `desk` or empty) and `subject`.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$owner = $this->session->getUser()?->getUID();
		if ($owner !== null) {
			return new JSONResponse(['results' => $this->log->recent(owner: $owner)]);
		}

		return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
	}//end index()
}//end class
