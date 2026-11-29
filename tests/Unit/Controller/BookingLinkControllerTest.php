<?php

/**
 * Unit tests for BookingLinkController and PublicBookingLinkController.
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

use OCA\Pipelinq\Controller\BookingLinkController;
use OCA\Pipelinq\Controller\PublicBookingLinkController;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCA\Pipelinq\Service\BookingLink\BookingLinkService;
use OCA\Pipelinq\Service\BookingLink\BookingLinkTokens;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The signed-in user's own link, and the public slots and bookings behind it.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkController::class)]
#[CoversClass(PublicBookingLinkController::class)]
class BookingLinkControllerTest extends TestCase {

	/**
	 * The user preferences the choices live in: "uid/key" => value.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * The choices over the in-memory preferences.
	 *
	 * @return BookingLinkChoices The choices.
	 */
	private function choices(): BookingLinkChoices {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = ''): string => ($this->prefs[$uid . '/' . $key] ?? $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value): void {
				$this->assertSame(expected: 'pipelinq', actual: $app);
				$this->prefs[$uid . '/' . $key] = $value;
			}
		);

		return new BookingLinkChoices(config: $config);
	}//end choices()

	/**
	 * The own-link controller for a session user, or for nobody.
	 *
	 * @param string|null          $uid    The signed-in user.
	 * @param BookingLinkTokens    $tokens The tokens.
	 * @param array<string, mixed> $body   The request's parameters.
	 *
	 * @return BookingLinkController The controller.
	 */
	private function own(?string $uid, BookingLinkTokens $tokens, array $body = []): BookingLinkController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $parameters): string => 'https://cloud.example/' . $route . '/' . $parameters['token']
		);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));

		return new BookingLinkController(request: $request, tokens: $tokens, session: $session, urls: $urls, choices: $this->choices());
	}//end own()

	/**
	 * The signed-in user reads their own link, with the page the recipient opens and the public slots address.
	 *
	 * @return void
	 */
	public function testTheUserReadsTheirOwnLink(): void {
		$tokens = $this->createMock(originalClassName: BookingLinkTokens::class);
		$tokens->expects($this->once())->method('tokenFor')->with('daan')->willReturn('T0K3N');

		$response = $this->own(uid: 'daan', tokens: $tokens)->show();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'token' => 'T0K3N',
				'pageUrl' => 'https://cloud.example/pipelinq.bookingLinkPage.show/T0K3N',
				'slotsUrl' => 'https://cloud.example/pipelinq.publicBookingLink.slots/T0K3N',
				'choices' => ['duration' => 30, 'window' => 'working-hours', 'how' => 'phone-or-video'],
			],
			actual: $response->getData()
		);
	}//end testTheUserReadsTheirOwnLink()

	/**
	 * The user saves what the other person can choose (board PqBoekingslink): a choice left out is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheUserSavesTheirChoices(): void {
		$tokens = $this->createMock(originalClassName: BookingLinkTokens::class);

		$first = $this->own(uid: 'daan', tokens: $tokens, body: ['duration' => '60', 'how' => 'desk'])->updateChoices();
		$second = $this->own(uid: 'daan', tokens: $tokens, body: ['window' => 'mornings-to-four-no-friday'])->updateChoices();

		$this->assertSame(expected: Http::STATUS_OK, actual: $first->getStatus());
		$this->assertSame(expected: ['choices' => ['duration' => 60, 'window' => 'working-hours', 'how' => 'desk']], actual: $first->getData());
		$this->assertSame(expected: ['choices' => ['duration' => 60, 'window' => 'mornings-to-four-no-friday', 'how' => 'desk']], actual: $second->getData());
		$this->assertSame(expected: '60', actual: $this->prefs['daan/booking_link_duration']);
	}//end testTheUserSavesTheirChoices()

	/**
	 * A value that is not one of the options, a list, or nothing at all saves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAChoiceThatIsNoOptionIsRefused(): void {
		$tokens = $this->createMock(originalClassName: BookingLinkTokens::class);

		foreach ([['duration' => '45'], ['duration' => '15', 'how' => 'pigeon'], ['window' => ['a']], []] as $body) {
			$response = $this->own(uid: 'daan', tokens: $tokens, body: $body)->updateChoices();
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->prefs);
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->own(uid: null, tokens: $tokens, body: ['duration' => '15'])->updateChoices()->getStatus());
	}//end testAChoiceThatIsNoOptionIsRefused()

	/**
	 * The signed-in user switches their own link off.
	 *
	 * @return void
	 */
	public function testTheUserRevokesTheirOwnLink(): void {
		$tokens = $this->createMock(originalClassName: BookingLinkTokens::class);
		$tokens->expects($this->once())->method('revoke')->with('daan');

		$response = $this->own(uid: 'daan', tokens: $tokens)->revoke();

		$this->assertSame(expected: ['revoked' => true], actual: $response->getData());
	}//end testTheUserRevokesTheirOwnLink()

	/**
	 * Without a session user nothing is read or withdrawn.
	 *
	 * @return void
	 */
	public function testNoSessionIsUnauthorized(): void {
		$tokens = $this->createMock(originalClassName: BookingLinkTokens::class);
		$tokens->expects($this->never())->method('tokenFor');
		$tokens->expects($this->never())->method('revoke');
		$controller = $this->own(uid: null, tokens: $tokens);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->show()->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->revoke()->getStatus());
	}//end testNoSessionIsUnauthorized()

	/**
	 * The own-link routes need a user but no admin; the public ones need no login and are rate limited.
	 *
	 * @return void
	 */
	public function testTheRoutesCarryTheirAccessAttributes(): void {
		foreach (['show', 'revoke', 'updateChoices'] as $method) {
			$attributes = (new ReflectionMethod(BookingLinkController::class, $method))->getAttributes(NoAdminRequired::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $method);
		}

		foreach (['slots', 'book'] as $method) {
			$reflection = new ReflectionMethod(PublicBookingLinkController::class, $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(PublicPage::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(AnonRateLimit::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(BruteForceProtection::class), message: $method);
		}
	}//end testTheRoutesCarryTheirAccessAttributes()

	/**
	 * The slots of a day, and 404 for a link nobody holds.
	 *
	 * @return void
	 */
	public function testSlotsOrNotFound(): void {
		$slot = ['start' => '2026-11-24T10:00:00+01:00', 'end' => '2026-11-24T10:30:00+01:00'];
		$bookings = $this->createMock(originalClassName: BookingLinkService::class);
		$bookings->method('slots')->willReturnMap([['good', '2026-11-24', [$slot]], ['bad', '2026-11-24', null]]);
		$controller = new PublicBookingLinkController(request: $this->createMock(originalClassName: IRequest::class), bookings: $bookings);

		$found = $controller->slots(token: 'good', date: '2026-11-24');
		$missing = $controller->slots(token: 'bad', date: '2026-11-24');

		$this->assertSame(expected: ['date' => '2026-11-24', 'slots' => [$slot]], actual: $found->getData());
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
		$this->assertSame(expected: ['message' => 'Not found'], actual: $missing->getData());
		$this->assertFalse(condition: $found->isThrottled());
		$this->assertTrue(condition: $missing->isThrottled());
		$this->assertSame(expected: ['action' => PublicBookingLinkController::THROTTLE_ACTION], actual: $missing->getThrottleMetadata());
	}//end testSlotsOrNotFound()

	/**
	 * The HTTP status per booking outcome.
	 *
	 * @return array<string, array{0: string, 1: int}> Outcome and status.
	 */
	public static function outcomes(): array {
		return [
			'booked' => [BookingLinkService::BOOKED, Http::STATUS_CREATED],
			'unknown link' => [BookingLinkService::UNKNOWN_LINK, Http::STATUS_NOT_FOUND],
			'invalid' => [BookingLinkService::INVALID, Http::STATUS_BAD_REQUEST],
			'not free' => [BookingLinkService::NOT_FREE, Http::STATUS_CONFLICT],
			'no calendar' => [BookingLinkService::NO_CALENDAR, Http::STATUS_SERVICE_UNAVAILABLE],
		];
	}//end outcomes()

	/**
	 * A booking answers its outcome with the matching status.
	 *
	 * @param string $outcome The service's outcome.
	 * @param int    $status  The expected status.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testABookingAnswersItsOutcome(string $outcome, int $status): void {
		$bookings = $this->createMock(originalClassName: BookingLinkService::class);
		$bookings->expects($this->once())->method('book')
			->with('good', '2026-11-24T10:00:00+01:00', ['name' => 'Anna', 'email' => 'anna@example.org'])
			->willReturn($outcome);
		$controller = new PublicBookingLinkController(request: $this->createMock(originalClassName: IRequest::class), bookings: $bookings);

		$response = $controller->book(token: 'good', start: '2026-11-24T10:00:00+01:00', name: 'Anna', email: 'anna@example.org');

		$this->assertSame(expected: $status, actual: $response->getStatus());
		$this->assertSame(expected: ['outcome' => $outcome], actual: $response->getData());
		$this->assertSame(expected: $outcome === BookingLinkService::UNKNOWN_LINK, actual: $response->isThrottled());
	}//end testABookingAnswersItsOutcome()
}//end class
