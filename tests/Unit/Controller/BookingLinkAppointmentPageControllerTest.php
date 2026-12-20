<?php

/**
 * Unit tests for BookingLinkAppointmentPageController.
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
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\BookingLinkAppointmentPageController;
use OCA\Pipelinq\Controller\PublicBookingLinkController;
use OCA\Pipelinq\Service\BookingLink\BookingLinkAppointments;
use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use PHPUnit\Framework\Attributes\UsesClass;
/**
 * The booker's own appointment page: show, cancel and move.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-the-booker-moves-or-cancels-an-appointment-booked-through-a-link
 */
#[CoversClass(BookingLinkAppointmentPageController::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkText::class)]
class BookingLinkAppointmentPageControllerTest extends TestCase {

	/**
	 * Sanne's reference.
	 *
	 * @var string
	 */
	private const REF = 'abababababababababababababababab';

	/**
	 * The appointments booked through the link.
	 *
	 * @var BookingLinkAppointments&MockObject
	 */
	private BookingLinkAppointments&MockObject $appointments;

	/**
	 * The form fields the next request posts.
	 *
	 * @var array<string, string>
	 */
	private array $posted = [];

	/**
	 * Sanne's appointment as `BookingLinkAppointments::lookup()` answers it.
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
			'appointment' => [
				'start' => '2026-11-17T10:30:00+01:00',
				'end' => '2026-11-17T11:00:00+01:00',
				'name' => 'Sanne Visser',
				'channel' => 'phone',
				'subject' => 'Quote',
			],
		];
	}//end found()

	/**
	 * The controller over mocked appointments.
	 *
	 * @return BookingLinkAppointmentPageController The controller.
	 */
	private function controller(): BookingLinkAppointmentPageController {
		$this->appointments = $this->createMock(originalClassName: BookingLinkAppointments::class);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, \DateTime $date, array $options): string => $date->format(['full' => 'l j F Y', 'long' => 'j F Y'][$options['width']])
		);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $parameters): string => '/apps/pipelinq/' . $route . '/' . implode('/', $parameters)
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->posted[$key] ?? $default)
		);

		return new BookingLinkAppointmentPageController(
			request: $request,
			appointments: $this->appointments,
			text: new BookingLinkText(l10n: $l10n),
			urls: $urls
		);
	}//end controller()

	/**
	 * The address opens the appointment with Move and Cancel; one that is over or cancelled offers neither.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheAppointmentOpensWithMoveAndCancel(): void {
		$controller = $this->controller();
		$this->appointments->method('lookup')->willReturnOnConsecutiveCalls(
			self::found(state: BookingLinkAppointments::OPEN),
			self::found(state: BookingLinkAppointments::PAST),
			self::found(state: BookingLinkAppointments::CANCELLED)
		);

		$open = $controller->show(token: 'good', ref: self::REF);
		$past = $controller->show(token: 'good', ref: self::REF)->getParams();
		$cancelled = $controller->show(token: 'good', ref: self::REF)->getParams();

		$params = $open->getParams();
		$this->assertSame(expected: Http::STATUS_OK, actual: $open->getStatus());
		$this->assertSame(expected: 'booking-link', actual: $open->getTemplateName());
		$this->assertSame(expected: 'appointment', actual: $params['state']);
		$this->assertSame(expected: 'Tuesday 17 November 2026, 10:30 to 11:00', actual: $params['slot']['label']);
		$this->assertSame(expected: ['Pieter Jansen', 'How: phone call', 'Quote'], actual: [$params['owner'], $params['howLine'], $params['subject']]);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkAppointmentPage.change/good/' . self::REF, actual: $params['changeAction']);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkPage.show/good', actual: $params['weekUrl']);
		$this->assertSame(expected: ['closed', false], actual: [$past['state'], $past['wasCancelled']]);
		$this->assertSame(expected: ['closed', true], actual: [$cancelled['state'], $cancelled['wasCancelled']]);
	}//end testTheAppointmentOpensWithMoveAndCancel()

	/**
	 * Cancel says it is cancelled; Move cancels and sends the booker to the link's week, which says so.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testCancelAndMove(): void {
		$controller = $this->controller();
		$this->appointments->expects($this->exactly(count: 2))->method('cancel')->with('good', self::REF)
			->willReturn(BookingLinkAppointments::CANCELLED_NOW);
		$this->appointments->method('lookup')->willReturn(self::found(state: BookingLinkAppointments::CANCELLED));

		$this->posted = ['do' => 'cancel'];
		$cancelled = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'move'];
		$moved = $controller->change(token: 'good', ref: self::REF);

		$this->assertInstanceOf(expected: TemplateResponse::class, actual: $cancelled);
		$this->assertSame(expected: [Http::STATUS_OK, 'cancelled'], actual: [$cancelled->getStatus(), $cancelled->getParams()['state']]);
		$this->assertInstanceOf(expected: RedirectResponse::class, actual: $moved);
		$this->assertSame(expected: '/apps/pipelinq/pipelinq.bookingLinkPage.show/good?moved=1', actual: $moved->getRedirectURL());
	}//end testCancelAndMove()

	/**
	 * A started appointment answers 409, an unknown action 400 without cancelling, an unknown reference 404.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testARefusedChangeSaysWhy(): void {
		$controller = $this->controller();
		$this->appointments->expects($this->exactly(count: 3))->method('cancel')->willReturnOnConsecutiveCalls(
			BookingLinkAppointments::PAST,
			BookingLinkAppointments::UNKNOWN_APPOINTMENT,
			BookingLinkAppointments::PAST
		);
		$this->appointments->method('lookup')->willReturnOnConsecutiveCalls(
			self::found(state: BookingLinkAppointments::PAST),
			self::found(state: BookingLinkAppointments::OPEN),
			['state' => BookingLinkAppointments::UNKNOWN_APPOINTMENT],
			self::found(state: BookingLinkAppointments::PAST)
		);

		$this->posted = ['do' => 'cancel'];
		$past = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'delete-everything'];
		$odd = $controller->change(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'cancel'];
		$unknown = $controller->change(token: 'good', ref: self::REF);
		$unknownOpened = $controller->show(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'move'];
		$pastMove = $controller->change(token: 'good', ref: self::REF);

		$this->assertSame(expected: [Http::STATUS_CONFLICT, 'closed'], actual: [$past->getStatus(), $past->getParams()['state']]);
		$this->assertSame(expected: [Http::STATUS_BAD_REQUEST, 'appointment'], actual: [$odd->getStatus(), $odd->getParams()['state']]);
		$this->assertSame(expected: [Http::STATUS_CONFLICT, 'closed'], actual: [$pastMove->getStatus(), $pastMove->getParams()['state']]);
		foreach ([$unknown, $unknownOpened] as $response) {
			$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
			$this->assertSame(expected: 'invalid', actual: $response->getParams()['state']);
			$this->assertTrue(condition: $response->isThrottled());
			$this->assertSame(expected: ['action' => PublicBookingLinkController::THROTTLE_ACTION], actual: $response->getThrottleMetadata());
		}
	}//end testARefusedChangeSaysWhy()

	/**
	 * An unknown action on an unknown appointment answers the invalid page, and nothing is cancelled.
	 *
	 * @return void
	 */
	public function testAnUnknownActionOnAnUnknownAppointmentIsInvalid(): void {
		$controller = $this->controller();
		$this->appointments->expects($this->never())->method('cancel');
		$this->appointments->method('lookup')->willReturn(['state' => BookingLinkAppointments::UNKNOWN_LINK]);

		$this->posted = ['do' => 'delete-everything'];
		$response = $controller->change(token: 'bad', ref: self::REF);

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: 'invalid', actual: $response->getParams()['state']);
	}//end testAnUnknownActionOnAnUnknownAppointmentIsInvalid()

	/**
	 * A lookup or cancel that fails answers the error page (500), on the page and on a change.
	 *
	 * @return void
	 */
	public function testAFailureShowsTheErrorPage(): void {
		$controller = $this->controller();
		$this->appointments->method('lookup')->willThrowException(new \RuntimeException('storage down'));
		$this->appointments->method('cancel')->willThrowException(new \RuntimeException('storage down'));

		$opened = $controller->show(token: 'good', ref: self::REF);
		$this->posted = ['do' => 'cancel'];
		$changed = $controller->change(token: 'good', ref: self::REF);

		foreach ([$opened, $changed] as $response) {
			$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
			$this->assertSame(expected: 'error', actual: $response->getParams()['state']);
		}
	}//end testAFailureShowsTheErrorPage()

	/**
	 * Both steps are public, rate limited and brute-force protected.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheRoutesArePublicAndLimited(): void {
		foreach (['show', 'change'] as $method) {
			$reflection = new ReflectionMethod(BookingLinkAppointmentPageController::class, $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(PublicPage::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(AnonRateLimit::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(BruteForceProtection::class), message: $method);
		}

		$routes = (string)file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		$this->assertStringContainsString(needle: "'name' => 'bookingLinkAppointmentPage#show'", haystack: $routes);
		$this->assertStringContainsString(needle: "'name' => 'bookingLinkAppointmentPage#change'", haystack: $routes);
	}//end testTheRoutesArePublicAndLimited()
}//end class
