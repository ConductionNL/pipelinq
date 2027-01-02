<?php

/**
 * Pipelinq BookingLinkAppointmentPageController.
 *
 * The page the booker of an appointment made through a booking link opens
 * from the address in their confirmation mail (board PqBookingLink look):
 * the appointment with Pick another moment and Cancel appointment. Cancel
 * cancels it; Pick another moment cancels it and sends the booker to the week
 * of the same link to book a new moment. Both are a form post, so a mail
 * scanner that opens the address cancels nothing. The link's token and the
 * booking's reference are the whole authorisation; an unknown pair answers
 * 404 and counts towards brute-force throttling.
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
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\BookingLink\BookingLinkAppointments;
use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use Throwable;

/**
 * Show, cancel or move an appointment booked through a booking link.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */
class BookingLinkAppointmentPageController extends Controller {

	/**
	 * The template the booking link's pages share (`BookingLinkPageController::TEMPLATE`).
	 *
	 * @var string
	 */
	private const TEMPLATE = 'booking-link';

	/**
	 * The brute-force bucket the booking link's public pages share (`PublicBookingLinkController::THROTTLE_ACTION`).
	 *
	 * @var string
	 */
	private const THROTTLE = 'pipelinq_booking_link';

	/**
	 * The states that name no appointment.
	 *
	 * @var array<int, string>
	 */
	private const UNKNOWN = [BookingLinkAppointments::UNKNOWN_LINK, BookingLinkAppointments::UNKNOWN_APPOINTMENT];

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request      The HTTP request.
	 * @param IURLGenerator           $urls         Builds the page's own links and the week's address.
	 * @param BookingLinkAppointments $appointments The appointments booked through the link.
	 * @param BookingLinkText         $text         Days and times in the visitor's language.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function __construct(
		IRequest $request,
		private readonly IURLGenerator $urls,
		private readonly BookingLinkAppointments $appointments,
		private readonly BookingLinkText $text,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The appointment behind the address in the confirmation, with Move and Cancel while it is open.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference.
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function show(string $token, string $ref): TemplateResponse {
		try {
			$found = $this->appointments->lookup(token: $token, ref: $ref);
			if (in_array($found['state'], self::UNKNOWN, true) === true) {
				return $this->invalid();
			}

			return $this->page(link: ['token' => $token, 'ref' => $ref], found: $found);
		} catch (Throwable) {
			return $this->failed();
		}
	}//end show()

	/**
	 * Cancel the appointment, or cancel it and go to the week to pick a new moment.
	 *
	 * The form posts `do`: `cancel` or `move`. Anything else changes nothing.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference.
	 *
	 * @return TemplateResponse|RedirectResponse The page, or the week of the link after a move.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	#[BruteForceProtection(action: self::THROTTLE)]
	#[AnonRateLimit(limit: 10, period: 300)]
	#[NoCSRFRequired]
	#[PublicPage]
	public function change(string $token, string $ref): TemplateResponse|RedirectResponse {
		try {
			return $this->handleChange(token: $token, ref: $ref);
		} catch (Throwable) {
			return $this->failed();
		}
	}//end change()

	/**
	 * Do the work of `change()`.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference.
	 *
	 * @return TemplateResponse|RedirectResponse The page, or the week of the link after a move.
	 */
	private function handleChange(string $token, string $ref): TemplateResponse|RedirectResponse {
		$action = (string)$this->request->getParam('do', '');
		if (in_array($action, ['cancel', 'move'], true) === false) {
			return $this->unchanged(token: $token, ref: $ref);
		}

		$outcome = $this->appointments->cancel(token: $token, ref: $ref);
		if (in_array($outcome, self::UNKNOWN, true) === true) {
			return $this->invalid();
		}

		if ($outcome === BookingLinkAppointments::CANCELLED_NOW && $action === 'move') {
			$week = $this->urls->linkToRoute('pipelinq.bookingLinkPage.show', ['token' => $token]);
			return new RedirectResponse($week . '?' . http_build_query(['moved' => '1']));
		}

		return $this->afterCancel(link: ['token' => $token, 'ref' => $ref], outcome: $outcome);
	}//end handleChange()

	/**
	 * The page for a post that names no known action: nothing changes, status 400.
	 *
	 * @param string $token The token from the link.
	 * @param string $ref   The booking's reference.
	 *
	 * @return TemplateResponse The page.
	 */
	private function unchanged(string $token, string $ref): TemplateResponse {
		$found = $this->appointments->lookup(token: $token, ref: $ref);
		if (in_array($found['state'], self::UNKNOWN, true) === true) {
			return $this->invalid();
		}

		return $this->page(link: ['token' => $token, 'ref' => $ref, 'status' => Http::STATUS_BAD_REQUEST], found: $found);
	}//end unchanged()

	/**
	 * The page after a cancel: the cancelled appointment, or a conflict when it was not open.
	 *
	 * @param array{token: string, ref: string} $link    The link's token and the booking's reference.
	 * @param string                            $outcome What `BookingLinkAppointments::cancel()` answered.
	 *
	 * @return TemplateResponse The page.
	 */
	private function afterCancel(array $link, string $outcome): TemplateResponse {
		$token = $link['token'];
		$ref = $link['ref'];
		$found = $this->appointments->lookup(token: $token, ref: $ref);
		if ($outcome === BookingLinkAppointments::CANCELLED_NOW) {
			return $this->page(link: ['token' => $token, 'ref' => $ref], found: ['state' => BookingLinkAppointments::CANCELLED_NOW] + $found);
		}

		return $this->page(link: ['token' => $token, 'ref' => $ref, 'status' => Http::STATUS_CONFLICT], found: $found);
	}//end afterCancel()

	/**
	 * Render the appointment page.
	 *
	 * @param array{token: string, ref: string, status?: int} $link  The `token` from the link, the booking's `ref`erence
	 *                                     and the HTTP `status` (200 when absent).
	 * @param array<string, mixed> $found  The appointment as `BookingLinkAppointments::lookup()` gave it; its
	 *                                     `state` picks what the page offers.
	 *
	 * @return TemplateResponse The page.
	 */
	private function page(array $link, array $found): TemplateResponse {
		$state = match ((string)$found['state']) {
			BookingLinkAppointments::OPEN => 'appointment',
			BookingLinkAppointments::CANCELLED_NOW => 'cancelled',
			default => 'closed',
		};
		$parameters = $this->parameters(link: ($link + ['state' => $state]), found: $found);

		$response = new TemplateResponse(AppIdentity::APP_ID, self::TEMPLATE, $parameters, TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus(($link['status'] ?? Http::STATUS_OK));
		return $response;
	}//end page()

	/**
	 * The template parameters of the appointment page.
	 *
	 * @param array{token: string, ref: string, state: string} $link  The `token` from the link, the appointment `ref`erence
	 *                                    and the page `state`.
	 * @param array<string, mixed> $found The appointment lookup result.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private function parameters(array $link, array $found): array {
		['token' => $token, 'ref' => $ref, 'state' => $state] = $link;
		$appointment = (array)$found['appointment'];
		$zone = (string)$found['zone'];
		$slot = ['start' => (string)$appointment['start'], 'end' => (string)$appointment['end']];

		return [
			'state' => $state,
			'owner' => (string)$found['owner'],
			'zone' => $zone,
			'slot' => $this->text->slot(slot: $slot, zone: $zone),
			'howLine' => $this->text->how(channel: (string)$appointment['channel']),
			'subject' => (string)$appointment['subject'],
			'wasCancelled' => ((string)$found['state'] === BookingLinkAppointments::CANCELLED),
			'changeAction' => $this->urls->linkToRoute('pipelinq.bookingLinkAppointmentPage.change', ['token' => $token, 'ref' => $ref]),
			'weekUrl' => $this->urls->linkToRoute('pipelinq.bookingLinkPage.show', ['token' => $token]),
		];
	}//end parameters()

	/**
	 * The page for a link or reference nobody holds; counts towards brute-force throttling.
	 *
	 * @return TemplateResponse The page.
	 */
	private function invalid(): TemplateResponse {
		$response = new TemplateResponse(
			AppIdentity::APP_ID,
			self::TEMPLATE,
			['state' => 'invalid'],
			TemplateResponse::RENDER_AS_GUEST
		);
		$response->setStatus(Http::STATUS_NOT_FOUND);
		$response->throttle(['action' => self::THROTTLE]);
		return $response;
	}//end invalid()

	/**
	 * The page for a request that failed unexpectedly.
	 *
	 * @return TemplateResponse The page, status 500.
	 */
	private function failed(): TemplateResponse {
		$response = new TemplateResponse(
			AppIdentity::APP_ID,
			self::TEMPLATE,
			['state' => 'error'],
			TemplateResponse::RENDER_AS_GUEST
		);
		$response->setStatus(Http::STATUS_INTERNAL_SERVER_ERROR);
		return $response;
	}//end failed()
}//end class
