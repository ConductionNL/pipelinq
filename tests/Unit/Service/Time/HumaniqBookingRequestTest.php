<?php

/**
 * Tests for HumaniqBookingRequest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Time
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Time;

use OCA\Pipelinq\Service\Time\HumaniqBookingRequest;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for asking humaniq to book a billing line.
 */
class HumaniqBookingRequestTest extends TestCase {

	/**
	 * A billing line of 4 hours.
	 *
	 * @var array<string, mixed>
	 */
	private const LINE = [
		'title' => 'Advies Bakkerij A',
		'hours' => 4,
		'date' => '2026-11-03T00:00:00+00:00',
		'user' => 'anna',
		'billingCategory' => 'cat-1',
	];

	/**
	 * The command the last request built.
	 *
	 * @var FakeTimeEntryRequestedEvent|null
	 */
	public ?FakeTimeEntryRequestedEvent $sent = null;

	/**
	 * The request service over a dispatcher that runs the given listener.
	 *
	 * @param callable|null $listener   What humaniq does with the command, or null for no listener.
	 * @param bool          $installed  Whether humaniq is installed.
	 * @param bool          $throws     Whether dispatching throws.
	 *
	 * @return HumaniqBookingRequest The service.
	 */
	private function build(?callable $listener, bool $installed = true, bool $throws = false): HumaniqBookingRequest {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($listener, $throws): void {
				if ($throws === true) {
					throw new RuntimeException('listener failed');
				}

				if ($listener !== null) {
					$listener($event);
				}
			}
		);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new class(dispatcher: $dispatcher, logger: $logger, test: $this, installed: $installed) extends HumaniqBookingRequest {
			/**
			 * Constructor.
			 *
			 * @param IEventDispatcher          $dispatcher The dispatcher.
			 * @param LoggerInterface           $logger     The logger.
			 * @param HumaniqBookingRequestTest $test       The test, to record the command.
			 * @param bool                      $installed  Whether humaniq is installed.
			 */
			public function __construct(
				IEventDispatcher $dispatcher,
				LoggerInterface $logger,
				private HumaniqBookingRequestTest $test,
				private bool $installed
			) {
				parent::__construct(dispatcher: $dispatcher, logger: $logger);
			}//end __construct()

			/**
			 * Whether humaniq is installed.
			 *
			 * @return bool
			 */
			public function isAvailable(): bool {
				return $this->installed;
			}//end isAvailable()

			/**
			 * The stand-in command.
			 *
			 * @param array<string, mixed> $request The request.
			 *
			 * @return Event|null
			 */
			protected function newCommand(array $request): ?Event {
				if ($this->installed === false) {
					return null;
				}

				$this->test->sent = new FakeTimeEntryRequestedEvent(sourceApp: 'pipelinq', request: $request);
				return $this->test->sent;
			}//end newCommand()
		};
	}//end build()

	/**
	 * Humaniq is asked for the line's hours, day, user and object, and its entry id comes back.
	 *
	 * @return void
	 */
	public function testALineIsBookedAndItsEntryIdComesBack(): void {
		$service = $this->build(
			listener: static fn (FakeTimeEntryRequestedEvent $event) => $event->setAnswer(['entry' => ['id' => 'te-9', 'hours' => 4.0], 'created' => true])
		);

		$outcome = $service->bookingFor(lineId: 'line-1', line: self::LINE);

		self::assertSame(expected: ['status' => 'booked', 'entryId' => 'te-9', 'reason' => ''], actual: $outcome);
		self::assertSame(
			expected: [
				'user' => 'anna',
				'date' => '2026-11-03',
				'hours' => 4,
				'description' => 'Advies Bakkerij A',
				'domainObjectType' => 'pipelinq:billingTimeEntry',
				'domainObjectRef' => 'line-1',
				'origin' => 'migration',
			],
			actual: $this->sent?->request
		);
	}//end testALineIsBookedAndItsEntryIdComesBack()

	/**
	 * The line's own description goes along when it has one.
	 *
	 * @return void
	 */
	public function testTheLinesDescriptionGoesAlong(): void {
		$service = $this->build(listener: static fn (FakeTimeEntryRequestedEvent $event) => $event->setAnswer(['entry' => ['id' => 'te-1']]));

		$service->bookingFor(lineId: 'line-1', line: (self::LINE + ['description' => 'Workshop']));

		self::assertSame(expected: 'Workshop', actual: $this->sent?->request['description']);
	}//end testTheLinesDescriptionGoesAlong()

	/**
	 * A refusal comes back with humaniq's code and reason.
	 *
	 * @return void
	 */
	public function testARefusalComesBackWithItsReason(): void {
		$service = $this->build(
			listener: static fn (FakeTimeEntryRequestedEvent $event) => $event->refuse(code: 'no-employee', reason: 'Geen medewerker.')
		);

		$outcome = $service->bookingFor(lineId: 'line-1', line: self::LINE);

		self::assertSame(expected: 'refused', actual: $outcome['status']);
		self::assertSame(expected: 'no-employee: Geen medewerker.', actual: $outcome['reason']);
	}//end testARefusalComesBackWithItsReason()

	/**
	 * No listener, a failing listener, an answer without an id or no humaniq at all: unavailable.
	 *
	 * @return void
	 */
	public function testWithoutAnAnswerTheBookingIsUnavailable(): void {
		self::assertSame(expected: 'unavailable', actual: $this->build(listener: null)->bookingFor(lineId: 'l', line: self::LINE)['status']);
		self::assertSame(
			expected: 'unavailable',
			actual: $this->build(listener: null, throws: true)->bookingFor(lineId: 'l', line: self::LINE)['status']
		);
		self::assertSame(
			expected: 'unavailable',
			actual: $this->build(listener: static fn (FakeTimeEntryRequestedEvent $event) => $event->setAnswer(['entry' => []]))
				->bookingFor(lineId: 'l', line: self::LINE)['status']
		);

		$this->sent = null;
		self::assertSame(
			expected: 'unavailable',
			actual: $this->build(listener: null, installed: false)->bookingFor(lineId: 'l', line: self::LINE)['status']
		);
		self::assertNull(actual: $this->sent);
	}//end testWithoutAnAnswerTheBookingIsUnavailable()
	/**
	 * Without humaniq installed the real service builds no command and dispatches nothing;
	 * a line with neither description nor title asks for no description.
	 *
	 * @return void
	 */
	public function testWithoutHumaniqNothingIsDispatched(): void {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');
		$service = new HumaniqBookingRequest(dispatcher: $dispatcher, logger: $this->createMock(originalClassName: LoggerInterface::class));

		self::assertFalse(condition: $service->isAvailable());
		self::assertSame(
			expected: ['status' => 'unavailable', 'entryId' => '', 'reason' => ''],
			actual: $service->bookingFor(lineId: 'l', line: ['hours' => 1, 'title' => '  '])
		);
	}//end testWithoutHumaniqNothingIsDispatched()

	/**
	 * With humaniq's command class present the real service builds it from pipelinq's request.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testWithHumaniqTheRealCommandIsBuilt(): void {
		require_once __DIR__ . '/FakeTimeEntryRequestedEvent.php';
		class_alias(FakeTimeEntryRequestedEvent::class, HumaniqBookingRequest::EVENT_CLASS);
		$sent       = null;
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (FakeTimeEntryRequestedEvent $event) use (&$sent): void {
				$sent = $event;
				$event->setAnswer(['entry' => ['id' => 'te-3']]);
			}
		);
		$service = new HumaniqBookingRequest(dispatcher: $dispatcher, logger: $this->createMock(originalClassName: LoggerInterface::class));

		self::assertTrue(condition: $service->isAvailable());
		self::assertSame(expected: 'te-3', actual: $service->bookingFor(lineId: 'line-2', line: self::LINE)['entryId']);
		self::assertSame(expected: 'pipelinq', actual: $sent?->sourceApp);
		self::assertSame(expected: 'line-2', actual: $sent?->request['domainObjectRef']);
	}//end testWithHumaniqTheRealCommandIsBuilt()
}//end class
