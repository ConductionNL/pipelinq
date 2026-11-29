<?php

/**
 * Unit tests for BookingLinkPageController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\BookingLinkPageController;
use OCA\Pipelinq\Controller\PublicBookingLinkController;
use OCA\Pipelinq\Service\BookingLink\BookingLinkAppointments;
use OCA\Pipelinq\Service\BookingLink\BookingLinkService;
use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The recipient's page behind a booking link: the week, the form, the confirmation.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkPageController::class)]
#[CoversClass(BookingLinkText::class)]
class BookingLinkPageControllerTest extends TestCase {

	/**
	 * The slot Tuesday 10:30.
	 *
	 * @var array{start: string, end: string}
	 */
	private const SLOT = ['start' => '2026-11-17T10:30:00+01:00', 'end' => '2026-11-17T11:00:00+01:00'];

	/**
	 * The service behind the page.
	 *
	 * @var BookingLinkService&MockObject
	 */
	private BookingLinkService&MockObject $bookings;

	/**
	 * The appointments booked through the link.
	 *
	 * @var BookingLinkAppointments&MockObject
	 */
	private BookingLinkAppointments&MockObject $appointments;

	/**
	 * Sanne's reference.
	 *
	 * @var string
	 */
	private const REF = 'abababababababababababababababab';

	/**
	 * Sanne's appointment as `BookingLinkAppointments::find()` answers it.
	 *
	 * @param string $state The state.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private static function found(string $state): array {
		return [
			'state' => $state,
			'owner' => 'Pieter Jansen',
			'zone' => 'Europe/Amsterdam',
			'appointment' => ['name' => 'Sanne Visser', 'channel' => 'phone', 'subject' => 'Quote'] + self::SLOT,
		];
	}//end found()

	/**
	 * Pieter's week of 16 November: two slots on Tuesday, none on Wednesday.
	 *
	 * @return array<string, mixed> The week.
	 */
	private static function week(): array {
		$days = [];
		foreach (['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-20'] as $date) {
			$days[] = ['date' => $date, 'slots' => []];
		}

		$days[1]['slots'] = [self::SLOT, ['start' => '2026-11-17T14:00:00+01:00', 'end' => '2026-11-17T14:30:00+01:00']];

		return [
			'owner' => 'Pieter Jansen',
			'zone' => 'Europe/Amsterdam',
			'slotMinutes' => 30,
			'how' => 'desk',
			'monday' => '2026-11-16',
			'previous' => null,
			'next' => '2026-11-23',
			'days' => $days,
		];
	}//end week()

	/**
	 * The form fields the next request posts.
	 *
	 * @var array<string, string>
	 */
	private array $posted = [];

	/**
	 * The controller over a mocked service.
	 *
	 * @return BookingLinkPageController The controller.
	 */
	private function controller(): BookingLinkPageController {
		$this->bookings = $this->createMock(originalClassName: BookingLinkService::class);
		$this->bookings->method('week')->willReturnMap(
			[['good', '', self::week()], ['good', '2026-11-16', self::week()], ['good', '2026-11-17', self::week()]]
		);
		$this->bookings->method('offered')->willReturnMap([['good', self::SLOT['start'], self::SLOT]]);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, \DateTime $date, array $options): string => $date->format(['full' => 'l j F Y', 'long' => 'j F Y'][$options['width']])
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $parameters): string => '/apps/pipelinq/' . $route . '/' . $parameters['token']
		);

		$this->appointments = $this->createMock(originalClassName: BookingLinkAppointments::class);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->posted[$key] ?? $default)
		);

		return new BookingLinkPageController(
			request: $request,
			bookings: $this->bookings,
			text: new BookingLinkText(l10n: $l10n),
			urls: $urls,
			appointments: $this->appointments
		);
	}//end controller()

	/**
	 * The link opens on the week: each working day with only its free slots, each slot a link to the form.
	 *
	 * @return void
	 */
	public function testTheLinkOpensOnTheWeekOfFreeSlots(): void {
		$response = $this->controller()->show(token: 'good');
		$view = $response->getParams();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'booking-link', actual: $response->getTemplateName());
		$this->assertSame(expected: TemplateResponse::RENDER_AS_GUEST, actual: $response->getRenderAs());
		$this->assertSame(expected: 'week', actual: $view['state']);
		$this->assertSame(expected: 'Pieter Jansen', actual: $view['owner']);
		$this->assertSame(expected: 'desk', actual: $view['how']);
		$this->assertSame(expected: 30, actual: $view['minutes']);
		$this->assertSame(expected: '16 November 2026', actual: $view['weekLabel']);
		$this->assertNull(actual: $view['previousUrl']);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkPage.show/good?week=2026-11-23', actual: $view['nextUrl']);
		$this->assertSame(expected: ['Mon 16', 'Tue 17', 'Wed 18', 'Thu 19', 'Fri 20'], actual: array_column($view['days'], 'label'));
		$this->assertSame(expected: ['10:30', '14:00'], actual: array_column($view['days'][1]['slots'], 'time'));
		$this->assertSame(expected: [], actual: $view['days'][2]['slots']);
		$this->assertSame(
			expected: '/apps/pipelinq/pipelinq.bookingLinkPage.show/good?' . http_build_query(['week' => '2026-11-16', 'slot' => self::SLOT['start']]),
			actual: $view['days'][1]['slots'][0]['url']
		);
	}//end testTheLinkOpensOnTheWeekOfFreeSlots()

	/**
	 * A chosen free slot opens the form; a slot taken since falls back to the week with a notice.
	 *
	 * @return void
	 */
	public function testAChosenSlotOpensTheFormOrFallsBackToTheWeek(): void {
		$controller = $this->controller();

		$form = $controller->show(token: 'good', week: '2026-11-16', slot: self::SLOT['start'])->getParams();
		$taken = $controller->show(token: 'good', week: '2026-11-16', slot: '2026-11-17T09:00:00+01:00')->getParams();

		$this->assertSame(expected: 'form', actual: $form['state']);
		$this->assertSame(expected: self::SLOT['start'], actual: $form['slot']['start']);
		$this->assertSame(expected: 'Tuesday 17 November 2026, 10:30 to 11:00', actual: $form['slot']['label']);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkPage.book/good', actual: $form['action']);
		$this->assertSame(expected: 'week', actual: $taken['state']);
		$this->assertSame(expected: 'That moment is no longer free. Pick another one.', actual: $taken['notice']);
	}//end testAChosenSlotOpensTheFormOrFallsBackToTheWeek()

	/**
	 * Booking a free slot passes everything the booker gave and shows the confirmation.
	 *
	 * @return void
	 */
	public function testBookingShowsTheConfirmation(): void {
		$controller = $this->controller();
		$booker = ['name' => 'Sanne Visser', 'email' => 'sanne@example.org', 'subject' => 'Quote', 'channel' => 'phone'];
		$this->bookings->expects($this->once())->method('book')
			->with('good', self::SLOT['start'], $booker)
			->willReturn(BookingLinkService::BOOKED);

		$this->posted = ['start' => self::SLOT['start']] + $booker;
		$response = $controller->book(token: 'good');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: 'done', actual: $response->getParams()['state']);
		$this->assertSame(expected: 'Tuesday 17 November 2026, 10:30 to 11:00', actual: $response->getParams()['slot']['label']);
	}//end testBookingShowsTheConfirmation()

	/**
	 * An incomplete form comes back with what was entered; a slot taken meanwhile or no calendar goes back to the week.
	 *
	 * @return void
	 */
	public function testARefusedBookingSaysWhy(): void {
		$controller = $this->controller();
		$this->bookings->method('book')->willReturnOnConsecutiveCalls(
			BookingLinkService::INVALID,
			BookingLinkService::NOT_FREE,
			BookingLinkService::NO_CALENDAR
		);

		$this->posted = ['start' => self::SLOT['start'], 'name' => 'Sanne', 'email' => 'nope', 'subject' => 'Quote', 'channel' => 'video'];
		$invalid = $controller->book(token: 'good');
		$this->posted = ['start' => self::SLOT['start'], 'name' => 'Sanne', 'email' => 'sanne@example.org'];
		$taken = $controller->book(token: 'good');
		$closed = $controller->book(token: 'good');

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $invalid->getStatus());
		$this->assertSame(expected: 'form', actual: $invalid->getParams()['state']);
		$entered = ['name' => 'Sanne', 'email' => 'nope', 'subject' => 'Quote', 'channel' => 'video'];
		$this->assertSame(expected: $entered, actual: array_intersect_key($invalid->getParams()['entered'], $entered));
		$this->assertSame(expected: 'Fill in your name and a valid email address.', actual: $invalid->getParams()['notice']);
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $taken->getStatus());
		$this->assertSame(expected: 'week', actual: $taken->getParams()['state']);
		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $closed->getStatus());
		$this->assertSame(
			expected: 'The appointment could not be booked right now. Try again later.',
			actual: $closed->getParams()['notice']
		);
	}//end testARefusedBookingSaysWhy()

	/**
	 * A link nobody holds shows that it does not work, answers 404 and is throttled.
	 *
	 * @return void
	 */
	public function testAnUnknownLinkIsNotFoundAndThrottled(): void {
		$controller = $this->controller();
		$this->bookings->method('book')->willReturn(BookingLinkService::UNKNOWN_LINK);

		$this->posted = ['start' => self::SLOT['start']];
		foreach ([$controller->show(token: 'bad'), $controller->book(token: 'bad')] as $response) {
			$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
			$this->assertSame(expected: 'invalid', actual: $response->getParams()['state']);
			$this->assertTrue(condition: $response->isThrottled());
			$this->assertSame(expected: ['action' => PublicBookingLinkController::THROTTLE_ACTION], actual: $response->getThrottleMetadata());
		}
	}//end testAnUnknownLinkIsNotFoundAndThrottled()

	/**
	 * Both steps are public, rate limited and brute-force protected.
	 *
	 * @return void
	 */
	public function testTheRoutesArePublicAndLimited(): void {
		foreach (['show', 'book', 'appointment', 'change'] as $method) {
			$reflection = new ReflectionMethod(BookingLinkPageController::class, $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(PublicPage::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(AnonRateLimit::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(BruteForceProtection::class), message: $method);
		}
	}//end testTheRoutesArePublicAndLimited()

	/**
	 * The address in the confirmation opens the appointment with Move and Cancel; one that is over or cancelled offers neither.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheAppointmentOpensWithMoveAndCancel(): void {
		$controller = $this->controller();
		$this->appointments->method('find')->willReturnOnConsecutiveCalls(
			self::found(state: BookingLinkAppointments::OPEN),
			self::found(state: BookingLinkAppointments::PAST),
			self::found(state: BookingLinkAppointments::CANCELLED)
		);

		$open = $controller->appointment(token: 'good', ref: self::REF);
		$past = $controller->appointment(token: 'good', ref: self::REF);
		$cancelled = $controller->appointment(token: 'good', ref: self::REF);

		$params = $open->getParams();
		$this->assertSame(expected: Http::STATUS_OK, actual: $open->getStatus());
		$this->assertSame(expected: 'appointment', actual: $params['state']);
		$this->assertSame(expected: 'Tuesday 17 November 2026, 10:30 to 11:00', actual: $params['slot']['label']);
		$this->assertSame(expected: ['Pieter Jansen', 'How: phone call', 'Quote'], actual: [$params['owner'], $params['howLine'], $params['subject']]);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkPage.change/good', actual: $params['changeAction']);
		$this->assertSame(expected: ['closed', false], actual: [$past->getParams()['state'], $past->getParams()['wasCancelled']]);
		$this->assertSame(expected: ['closed', true], actual: [$cancelled->getParams()['state'], $cancelled->getParams()['wasCancelled']]);
	}//end testTheAppointmentOpensWithMoveAndCancel()

	/**
	 * Cancel says it is cancelled; Move cancels and opens this week with a notice to pick a new moment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testCancelAndMove(): void {
		$controller = $this->controller();
		$this->appointments->expects($this->exactly(count: 2))->method('cancel')->with('good', self::REF)
			->willReturn(BookingLinkAppointments::CANCELLED_NOW);
		$this->appointments->method('find')->willReturn(self::found(state: BookingLinkAppointments::CANCELLED));

		$this->posted = ['do' => 'cancel'];
		$cancelled = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'move'];
		$moved = $controller->change(token: 'good', ref: self::REF);

		$this->assertSame(expected: [Http::STATUS_OK, 'cancelled'], actual: [$cancelled->getStatus(), $cancelled->getParams()['state']]);
		$this->assertSame(expected: [Http::STATUS_OK, 'week'], actual: [$moved->getStatus(), $moved->getParams()['state']]);
		$this->assertSame(expected: 'Your earlier appointment is cancelled. Pick a new moment.', actual: $moved->getParams()['notice']);
		$this->assertSame(expected: '2026-11-16', actual: substr((string)$moved->getParams()['weekUrl'], -10));
	}//end testCancelAndMove()

	/**
	 * An appointment that cannot be changed answers 409, an unknown action 400 without cancelling, an unknown reference 404.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testARefusedChangeSaysWhy(): void {
		$controller = $this->controller();
		$this->appointments->method('cancel')->willReturnOnConsecutiveCalls(
			BookingLinkAppointments::PAST,
			BookingLinkAppointments::UNKNOWN_APPOINTMENT
		);
		$this->appointments->method('find')->willReturnOnConsecutiveCalls(
			self::found(state: BookingLinkAppointments::PAST),
			self::found(state: BookingLinkAppointments::OPEN),
			['state' => BookingLinkAppointments::UNKNOWN_APPOINTMENT]
		);

		$this->posted = ['do' => 'cancel'];
		$past = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'delete-everything'];
		$odd = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'cancel'];
		$unknown = $controller->change(token: 'good', ref: self::REF);
		$unknownOpen = $controller->appointment(token: 'good', ref: self::REF);

		$this->assertSame(expected: [Http::STATUS_CONFLICT, 'closed'], actual: [$past->getStatus(), $past->getParams()['state']]);
		$this->assertSame(expected: [Http::STATUS_BAD_REQUEST, 'appointment'], actual: [$odd->getStatus(), $odd->getParams()['state']]);
		foreach ([$unknown, $unknownOpen] as $response) {
			$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
			$this->assertTrue(condition: $response->isThrottled());
		}
	}//end testARefusedChangeSaysWhy()
}//end class
