<?php

/**
 * Unit tests for BookingLinkBookedController.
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

use OCA\Pipelinq\Controller\BookingLinkBookedController;
use OCA\Pipelinq\Service\BookingLink\BookingLinkLog;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The signed-in user reads the appointments booked through their own link.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkBookedController::class)]
class BookingLinkBookedControllerTest extends TestCase {

	/**
	 * The controller for a session user, or for nobody.
	 *
	 * @param string|null    $uid The signed-in user.
	 * @param BookingLinkLog $log The bookings made through the link.
	 *
	 * @return BookingLinkBookedController The controller.
	 */
	private function controller(?string $uid, BookingLinkLog $log): BookingLinkBookedController {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new BookingLinkBookedController(request: $this->createMock(originalClassName: IRequest::class), session: $session, log: $log);
	}//end controller()

	/**
	 * The signed-in user reads their own list, and only theirs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheUserReadsTheBookingsMadeThroughTheirLink(): void {
		$booking = [
			'start' => '2026-11-17T10:30:00+01:00',
			'end' => '2026-11-17T11:00:00+01:00',
			'name' => 'Sanne Visser',
			'channel' => 'phone',
			'subject' => 'Quote Kerkstraat 12',
		];
		$log = $this->createMock(originalClassName: BookingLinkLog::class);
		$log->expects($this->once())->method('recent')->with('daan')->willReturn([$booking]);

		$response = $this->controller(uid: 'daan', log: $log)->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [$booking]], actual: $response->getData());
	}//end testTheUserReadsTheBookingsMadeThroughTheirLink()

	/**
	 * Without a session user nothing is read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function testNoSessionIsUnauthorized(): void {
		$log = $this->createMock(originalClassName: BookingLinkLog::class);
		$log->expects($this->never())->method('recent');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(uid: null, log: $log)->index()->getStatus());
	}//end testNoSessionIsUnauthorized()

	/**
	 * The route needs a signed-in user but no admin.
	 *
	 * @return void
	 */
	public function testTheRouteNeedsAUserButNoAdmin(): void {
		$attributes = (new ReflectionMethod(BookingLinkBookedController::class, 'index'))->getAttributes(NoAdminRequired::class);
		$this->assertCount(expectedCount: 1, haystack: $attributes);
	}//end testTheRouteNeedsAUserButNoAdmin()
}//end class
