<?php

/**
 * Pipelinq BookingLinkPageController.
 *
 * The page a recipient opens from a user's personal booking link (board
 * PqBoekingslink, right half): a working week with only the free slots in
 * that user's calendar, the chosen slot with name, email, subject and how to
 * meet, and the confirmation. It is a plain server-rendered guest page: every
 * step is a link or a form post, so it works without JavaScript. The token in
 * the link is the whole authorisation; a token nobody holds answers 404 and
 * counts towards brute-force throttling.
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
use OCA\Pipelinq\Service\BookingLink\BookingLinkService;
use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Show the free slots behind a booking link, and book one.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkPageController extends Controller {

	/**
	 * The template every state renders with.
	 *
	 * @var string
	 */
	public const TEMPLATE = 'booking-link';

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request  The HTTP request.
	 * @param BookingLinkService $bookings The slots and bookings.
	 * @param IL10N              $l10n     The visitor's translations.
	 * @param BookingLinkText    $text     Days and times in the visitor's language.
	 * @param IURLGenerator      $urls     Builds the page's own links.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function __construct(
		IRequest $request,
		private readonly BookingLinkService $bookings,
		private readonly IL10N $l10n,
		private readonly BookingLinkText $text,
		private readonly IURLGenerator $urls,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The week of free slots, or the form for one chosen slot.
	 *
	 * @param string $token The token from the link.
	 * @param string $week  Any day of the week to show, `YYYY-MM-DD`; empty for this week.
	 * @param string $slot  The chosen slot's start, ISO-8601; empty to show the week.
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: PublicBookingLinkController::THROTTLE_ACTION)]
	public function show(string $token, string $week = '', string $slot = ''): TemplateResponse {
		$calendar = $this->bookings->week(token: $token, date: $week);
		if ($calendar === null) {
			return $this->invalid();
		}

		if ($slot !== '') {
			$chosen = $this->bookings->offered(token: $token, start: $slot);
			if ($chosen !== null) {
				$view = ['slot' => $this->text->slot(slot: $chosen, zone: $calendar['zone'])];
				return $this->page(state: 'form', token: $token, calendar: $calendar, extra: $view);
			}

			$notice = $this->l10n->t('That moment is no longer free. Pick another one.');
			return $this->page(state: 'week', token: $token, calendar: $calendar, extra: ['notice' => $notice]);
		}

		return $this->page(state: 'week', token: $token, calendar: $calendar);
	}//end show()

	/**
	 * Book the chosen slot, then show the confirmation.
	 *
	 * @param string $token   The token from the link.
	 * @param string $start   The chosen slot's start, ISO-8601.
	 * @param string $name    The booker's name.
	 * @param string $email   The booker's email address.
	 * @param string $subject What the meeting is about.
	 * @param string $channel `phone` or `video`.
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 300)]
	#[BruteForceProtection(action: PublicBookingLinkController::THROTTLE_ACTION)]
	public function book(
		string $token,
		string $start = '',
		string $name = '',
		string $email = '',
		string $subject = '',
		string $channel = ''
	): TemplateResponse {
		$chosen = $this->bookings->offered(token: $token, start: $start);
		$outcome = $this->bookings->book(token: $token, start: $start, name: $name, email: $email, subject: $subject, channel: $channel);
		if ($outcome === BookingLinkService::UNKNOWN_LINK) {
			return $this->invalid();
		}

		$calendar = $this->bookings->week(token: $token, date: substr($start, 0, 10));
		if ($calendar === null) {
			return $this->invalid();
		}

		if ($outcome === BookingLinkService::BOOKED && $chosen !== null) {
			$view = ['slot' => $this->text->slot(slot: $chosen, zone: $calendar['zone'])];
			return $this->page(state: 'done', token: $token, calendar: $calendar, extra: $view);
		}

		if ($outcome === BookingLinkService::INVALID && $chosen !== null) {
			return $this->page(
				state: 'form',
				token: $token,
				calendar: $calendar,
				extra: [
					'slot' => $this->text->slot(slot: $chosen, zone: $calendar['zone']),
					'notice' => $this->l10n->t('Fill in your name and a valid email address.'),
					'entered' => ['name' => $name, 'email' => $email, 'subject' => $subject, 'channel' => $channel],
				],
				status: Http::STATUS_BAD_REQUEST
			);
		}

		$notice = $this->l10n->t('That moment is no longer free. Pick another one.');
		$status = Http::STATUS_CONFLICT;
		if ($outcome === BookingLinkService::NO_CALENDAR) {
			$notice = $this->l10n->t('The appointment could not be booked right now. Try again later.');
			$status = Http::STATUS_SERVICE_UNAVAILABLE;
		}

		return $this->page(state: 'week', token: $token, calendar: $calendar, extra: ['notice' => $notice], status: $status);
	}//end book()

	/**
	 * The page for a link nobody holds; counts towards brute-force throttling.
	 *
	 * @return TemplateResponse The page.
	 */
	private function invalid(): TemplateResponse {
		$response = $this->render(parameters: ['state' => 'invalid'], status: Http::STATUS_NOT_FOUND);
		$response->throttle(['action' => PublicBookingLinkController::THROTTLE_ACTION]);
		return $response;
	}//end invalid()

	/**
	 * Render one state of the page over a week.
	 *
	 * @param string               $state    `week`, `form` or `done`.
	 * @param string               $token    The token from the link.
	 * @param array<string, mixed> $calendar The week, as `BookingLinkService::week()` gave it.
	 * @param array<string, mixed> $extra    The chosen `slot`, a `notice` and what the booker `entered`.
	 * @param int                  $status   The HTTP status.
	 *
	 * @return TemplateResponse The page.
	 */
	private function page(string $state, string $token, array $calendar, array $extra = [], int $status = Http::STATUS_OK): TemplateResponse {
		$zone = (string)$calendar['zone'];
		$pageUrl = $this->urls->linkToRoute('pipelinq.bookingLinkPage.show', ['token' => $token]);
		$days = [];
		foreach ($calendar['days'] as $day) {
			$days[] = [
				'label' => $this->text->dayLabel(date: (string)$day['date'], zone: $zone),
				'slots' => array_map(
					fn (array $slot): array => [
						'time' => $this->text->localTime(moment: $slot['start'], zone: $zone),
						'url' => $pageUrl . '?' . http_build_query(['week' => $calendar['monday'], 'slot' => $slot['start']]),
					],
					$day['slots']
				),
			];
		}

		return $this->render(
			parameters: [
				'state' => $state,
				'token' => $token,
				'owner' => (string)$calendar['owner'],
				'zone' => $zone,
				'minutes' => (int)$calendar['slotMinutes'],
				'weekLabel' => $this->text->dateLabel(date: (string)$calendar['monday'], zone: $zone, width: 'long'),
				'previousUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['previous']),
				'nextUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['next']),
				'weekUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['monday']),
				'days' => $days,
				'action' => $this->urls->linkToRoute('pipelinq.bookingLinkPage.book', ['token' => $token]),
				'slot' => ($extra['slot'] ?? null),
				'notice' => (string)($extra['notice'] ?? ''),
				'entered' => (($extra['entered'] ?? []) + ['name' => '', 'email' => '', 'subject' => '', 'channel' => 'phone']),
			],
			status: $status
		);
	}//end page()

	/**
	 * The page's address for a week, or null when there is no such week.
	 *
	 * @param string      $pageUrl The page's own address.
	 * @param string|null $monday  The week's Monday, `YYYY-MM-DD`.
	 *
	 * @return string|null The address.
	 */
	private static function weekUrl(string $pageUrl, ?string $monday): ?string {
		if ($monday === null) {
			return null;
		}

		return $pageUrl . '?' . http_build_query(['week' => $monday]);
	}//end weekUrl()

	/**
	 * The guest template response.
	 *
	 * @param array<string, mixed> $parameters The template parameters.
	 * @param int                  $status     The HTTP status.
	 *
	 * @return TemplateResponse The response.
	 */
	private function render(array $parameters, int $status): TemplateResponse {
		$response = new TemplateResponse(AppIdentity::APP_ID, self::TEMPLATE, $parameters, TemplateResponse::RENDER_AS_GUEST);
		$response->setStatus($status);
		return $response;
	}//end render()
}//end class
