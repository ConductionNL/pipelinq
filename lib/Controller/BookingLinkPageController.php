<?php

/**
 * Pipelinq BookingLinkPageController.
 *
 * The page a recipient opens from a user's personal booking link (board
 * PqBookingLink, right half): a working week with only the free slots in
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
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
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
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Show the free slots behind a booking link, and book one.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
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
	 * @param BookingLinkText    $text     Days, times and notices in the visitor's language.
	 * @param IURLGenerator      $urls     Builds the page's own links.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function __construct(
		IRequest $request,
		private readonly BookingLinkService $bookings,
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
	 * @param string $moved `1` when the booker just cancelled an appointment to pick a new moment.
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: PublicBookingLinkController::THROTTLE_ACTION)]
	public function show(string $token, string $week = '', string $slot = '', string $moved = ''): TemplateResponse {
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

			$notice = $this->text->notice(key: BookingLinkText::TAKEN);
			return $this->page(state: 'week', token: $token, calendar: $calendar, extra: ['notice' => $notice]);
		}

		$extra = [];
		if ($moved === '1') {
			$extra['notice'] = $this->text->notice(key: BookingLinkText::MOVING);
		}

		return $this->page(state: 'week', token: $token, calendar: $calendar, extra: $extra);
	}//end show()

	/**
	 * Book the chosen slot, then show the confirmation.
	 *
	 * The form posts `start` (the chosen slot, ISO-8601), `name`, `email`,
	 * `subject` and, when the owner lets the booker choose, `channel`
	 * (`phone` or `video`).
	 *
	 * @param string $token The token from the link.
	 *
	 * @return TemplateResponse The page.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 10, period: 300)]
	#[BruteForceProtection(action: PublicBookingLinkController::THROTTLE_ACTION)]
	public function book(string $token): TemplateResponse {
		$start = (string)$this->request->getParam('start', '');
		$booker = $this->bookerFields();

		$chosen = $this->bookings->offered(token: $token, start: $start);
		$outcome = $this->bookings->book(token: $token, start: $start, booker: $booker);
		if ($outcome === BookingLinkService::UNKNOWN_LINK) {
			return $this->invalid();
		}

		$calendar = $this->bookings->week(token: $token, date: substr($start, 0, 10));
		if ($calendar === null) {
			return $this->invalid();
		}

		[$state, $extra] = $this->outcomeView(outcome: $outcome, chosen: $chosen, zone: $calendar['zone'], booker: $booker);
		return $this->page(state: $state, token: $token, calendar: $calendar, extra: $extra);
	}//end book()

	/**
	 * What the booker filled in on the form: `name`, `email`, `subject` and `channel`.
	 *
	 * @return array<string, string> The fields, '' for one left empty.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function bookerFields(): array {
		$booker = [];
		foreach (['name', 'email', 'subject', 'channel'] as $field) {
			$booker[$field] = (string)$this->request->getParam($field, '');
		}

		return $booker;
	}//end bookerFields()

	/**
	 * The page state and extras a booking outcome shows: done, the form again, or the week with a notice.
	 *
	 * @param string                    $outcome The BookingLinkService outcome.
	 * @param array<string, mixed>|null $chosen  The offered slot that was chosen, or null.
	 * @param string                    $zone    The week's time zone.
	 * @param array<string, string>     $booker  What the booker entered.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The state and the extras for page().
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function outcomeView(string $outcome, ?array $chosen, string $zone, array $booker): array {
		if ($outcome === BookingLinkService::BOOKED && $chosen !== null) {
			return ['done', ['slot' => $this->text->slot(slot: $chosen, zone: $zone)]];
		}

		if ($outcome === BookingLinkService::INVALID && $chosen !== null) {
			return [
				'form',
				[
					'slot' => $this->text->slot(slot: $chosen, zone: $zone),
					'notice' => $this->text->notice(key: BookingLinkText::INCOMPLETE),
					'entered' => $booker,
					'status' => Http::STATUS_BAD_REQUEST,
				],
			];
		}

		if ($outcome === BookingLinkService::NO_CALENDAR) {
			return ['week', ['notice' => $this->text->notice(key: BookingLinkText::UNAVAILABLE), 'status' => Http::STATUS_SERVICE_UNAVAILABLE]];
		}

		return ['week', ['notice' => $this->text->notice(key: BookingLinkText::TAKEN), 'status' => Http::STATUS_CONFLICT]];
	}//end outcomeView()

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
	 * @param array<string, mixed> $extra    The chosen `slot`, a `notice`, what the booker `entered` and the HTTP
	 *                                       `status` (200 when absent).
	 *
	 * @return TemplateResponse The page.
	 */
	private function page(string $state, string $token, array $calendar, array $extra = []): TemplateResponse {
		$pageUrl = $this->urls->linkToRoute('pipelinq.bookingLinkPage.show', ['token' => $token]);
		$parameters = $this->pageParameters(state: $state, token: $token, calendar: $calendar, extra: $extra);
		$parameters += ['days' => $this->dayList(calendar: $calendar, pageUrl: $pageUrl)];
		$parameters += $this->weekLinks(calendar: $calendar, pageUrl: $pageUrl);

		return $this->render(parameters: $parameters, status: (int)($extra['status'] ?? Http::STATUS_OK));
	}//end page()

	/**
	 * The template parameters of the page apart from its days and week links.
	 *
	 * @param string               $state    The page state.
	 * @param string               $token    The token from the link.
	 * @param array<string, mixed> $calendar The week from BookingLinkService.
	 * @param array<string, mixed> $extra    The slot, notice, entered fields and status of the state.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private function pageParameters(string $state, string $token, array $calendar, array $extra): array {
		$zone = (string)$calendar['zone'];
		return [
			'state' => $state,
			'token' => $token,
			'owner' => (string)$calendar['owner'],
			'zone' => $zone,
			'minutes' => (int)$calendar['slotMinutes'],
			'how' => (string)($calendar['how'] ?? 'phone-or-video'),
			'weekLabel' => $this->text->dateLabel(date: (string)$calendar['monday'], zone: $zone, width: 'long'),
			'action' => $this->urls->linkToRoute('pipelinq.bookingLinkPage.book', ['token' => $token]),
			'slot' => ($extra['slot'] ?? null),
			'notice' => (string)($extra['notice'] ?? ''),
			'entered' => (($extra['entered'] ?? []) + ['name' => '', 'email' => '', 'subject' => '', 'channel' => 'phone']),
		];
	}//end page()

	/**
	 * The previous, next and current week links of the page.
	 *
	 * @param array<string, mixed> $calendar The week from BookingLinkService.
	 * @param string               $pageUrl  The page's own URL.
	 *
	 * @return array<string, string> `previousUrl`, `nextUrl` and `weekUrl`.
	 */
	private function weekLinks(array $calendar, string $pageUrl): array {
		return [
			'previousUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['previous']),
			'nextUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['next']),
			'weekUrl' => self::weekUrl(pageUrl: $pageUrl, monday: $calendar['monday']),
		];
	}//end weekLinks()

	/**
	 * The days of the week with their free slots, each slot a link that picks it.
	 *
	 * @param array<string, mixed> $calendar The week from BookingLinkService.
	 * @param string               $pageUrl  The page's own URL.
	 *
	 * @return array<int, array{label: string, slots: array<int, array{time: string, url: string}>}> The days.
	 */
	private function dayList(array $calendar, string $pageUrl): array {
		$zone = (string)$calendar['zone'];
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

		return $days;
	}//end dayList()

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
