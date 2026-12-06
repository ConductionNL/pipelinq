<?php

/**
 * Unit tests for BookingLinkChoicesController and BookingLinkChoices.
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
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\BookingLinkChoicesController;
use OCA\Pipelinq\Service\BookingLink\BookingLinkChoices;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The signed-in user reads and saves what the other person can choose (board PqBookingLink).
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
#[CoversClass(BookingLinkChoicesController::class)]
#[CoversClass(BookingLinkChoices::class)]
class BookingLinkChoicesControllerTest extends TestCase {

	/**
	 * The user preferences: "uid/key" => value.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * The controller for a session user, or for nobody, over a request body.
	 *
	 * @param string|null          $uid  The signed-in user.
	 * @param array<string, mixed> $body The request's parameters.
	 *
	 * @return BookingLinkChoicesController The controller.
	 */
	private function controller(?string $uid, array $body = []): BookingLinkChoicesController {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $user, string $app, string $key, string $default = ''): string => ($this->prefs[$user . '/' . $key] ?? $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, string $value): void {
				$this->assertSame(expected: 'pipelinq', actual: $app);
				$this->prefs[$user . '/' . $key] = $value;
			}
		);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));

		return new BookingLinkChoicesController(request: $request, choices: new BookingLinkChoices(config: $config), session: $session);
	}//end controller()

	/**
	 * Without saved choices the user reads the defaults; an unknown stored value reads as the default too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheUserReadsTheDefaults(): void {
		$this->assertSame(
			expected: ['duration' => 30, 'window' => 'working-hours', 'how' => 'phone-or-video'],
			actual: $this->controller(uid: 'daan')->show()->getData()
		);

		$this->prefs = ['daan/booking_link_duration' => '45', 'daan/booking_link_how' => 'phone'];
		$this->assertSame(
			expected: ['duration' => 30, 'window' => 'working-hours', 'how' => 'phone'],
			actual: $this->controller(uid: 'daan')->show()->getData()
		);
	}//end testTheUserReadsTheDefaults()

	/**
	 * The user saves one or more choices; a choice left out is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testTheUserSavesTheirChoices(): void {
		$first = $this->controller(uid: 'daan', body: ['duration' => '60', 'how' => 'desk'])->update();
		$second = $this->controller(uid: 'daan', body: ['window' => 'mornings-to-four-no-friday'])->update();

		$this->assertSame(expected: Http::STATUS_OK, actual: $first->getStatus());
		$this->assertSame(expected: ['duration' => 60, 'window' => 'working-hours', 'how' => 'desk'], actual: $first->getData());
		$this->assertSame(expected: ['duration' => 60, 'window' => 'mornings-to-four-no-friday', 'how' => 'desk'], actual: $second->getData());
		$this->assertSame(expected: '60', actual: $this->prefs['daan/booking_link_duration']);
		$this->assertSame(expected: 15, actual: $this->controller(uid: 'daan', body: ['duration' => 15])->update()->getData()['duration']);
	}//end testTheUserSavesTheirChoices()

	/**
	 * A value that is not one of the options, a list, or nothing at all saves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testAChoiceThatIsNoOptionIsRefused(): void {
		$bodies = [['duration' => '45'], ['duration' => '15', 'how' => 'pigeon'], ['duration' => '15', 'window' => ['a']], []];
		foreach ($bodies as $body) {
			$response = $this->controller(uid: 'daan', body: $body)->update();
			$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->prefs);
	}//end testAChoiceThatIsNoOptionIsRefused()

	/**
	 * Without a session user nothing is read or saved; both routes need a user but no admin.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function testNoSessionIsUnauthorized(): void {
		$controller = $this->controller(uid: null, body: ['duration' => '15']);

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->show()->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $controller->update()->getStatus());
		$this->assertSame(expected: [], actual: $this->prefs);
		foreach (['show', 'update'] as $method) {
			$attributes = (new ReflectionMethod(BookingLinkChoicesController::class, $method))->getAttributes(NoAdminRequired::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $method);
		}
	}//end testNoSessionIsUnauthorized()
}//end class
