<?php

/**
 * Tests for BillingLineBookingBackfill.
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

use OCA\Pipelinq\Service\Time\BillingLineBookingBackfill;
use OCA\Pipelinq\Service\Time\HumaniqBookingRequest;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for moving billing lines onto humaniq bookings.
 */
class BillingLineBookingBackfillTest extends TestCase {

	/**
	 * The object service fake.
	 *
	 * @var FakeBillingLineObjects
	 */
	private FakeBillingLineObjects $objects;

	/**
	 * The booking request mock.
	 *
	 * @var HumaniqBookingRequest&MockObject
	 */
	private $bookings;

	/**
	 * Two lines: one without a booking, one that names one.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeBillingLineObjects();
		$this->objects->lines = [
			'line-1' => ['title' => 'Advies', 'hours' => 4, 'date' => '2026-11-03', 'user' => 'anna'],
			'line-2' => ['title' => 'Workshop', 'hours' => 2, 'date' => '2026-11-04', 'user' => 'anna', 'timeEntry' => 'te-old'],
		];
		$this->bookings = $this->createMock(originalClassName: HumaniqBookingRequest::class);
		$this->bookings->method('isAvailable')->willReturn(true);
	}//end setUp()

	/**
	 * The backfill.
	 *
	 * @param bool $openRegister Whether OpenRegister is installed.
	 *
	 * @return BillingLineBookingBackfill The backfill.
	 */
	private function build(bool $openRegister = true): BillingLineBookingBackfill {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturn($openRegister);

		return new BillingLineBookingBackfill(
			container: $container,
			apps: $apps,
			bookings: $this->bookings,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end build()

	/**
	 * A line without a booking is booked and pointed at it, keeping its hours;
	 * a line that names one is left alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#scenario-a-line-without-a-booking-gets-one
	 */
	public function testALineWithoutABookingGetsOne(): void {
		$this->bookings->expects($this->once())->method('bookingFor')->with('line-1', $this->objects->lines['line-1'])
			->willReturn(['status' => 'booked', 'entryId' => 'te-9', 'reason' => '']);

		$result = $this->build()->run();

		self::assertSame(expected: ['status' => 'done', 'booked' => 1, 'skipped' => 1, 'refused' => 0, 'failed' => 0], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->objects->saves);
		self::assertSame(expected: 'line-1', actual: $this->objects->saves[0]['uuid']);
		self::assertSame(expected: 'te-9', actual: $this->objects->saves[0]['data']['timeEntry']);
		self::assertSame(expected: 4, actual: $this->objects->saves[0]['data']['hours']);
		$save = $this->objects->saves[0];
		self::assertSame(expected: ['pipelinq', 'billingTimeEntry', false], actual: [$save['register'], $save['schema'], $save['rbac']]);
		self::assertSame(expected: ['register' => 'pipelinq', 'schema' => 'billingTimeEntry', 'rbac' => false], actual: $this->objects->reads[0]);
	}//end testALineWithoutABookingGetsOne()

	/**
	 * A second run asks for nothing and changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#scenario-a-second-run-changes-nothing
	 */
	public function testASecondRunChangesNothing(): void {
		$this->bookings->expects($this->once())->method('bookingFor')->willReturn(['status' => 'booked', 'entryId' => 'te-9', 'reason' => '']);
		$this->build()->run();

		$result = $this->build()->run();

		self::assertSame(expected: ['status' => 'done', 'booked' => 0, 'skipped' => 2, 'refused' => 0, 'failed' => 0], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->objects->saves);
	}//end testASecondRunChangesNothing()

	/**
	 * A refused line keeps its hours and names no booking.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#scenario-a-refused-line-keeps-its-hours
	 */
	public function testARefusedLineKeepsItsHours(): void {
		$this->bookings->method('bookingFor')->willReturn(['status' => 'refused', 'entryId' => '', 'reason' => 'no-employee: Geen medewerker.']);

		$result = $this->build()->run();

		self::assertSame(expected: 1, actual: $result['refused']);
		self::assertSame(expected: [], actual: $this->objects->saves);
		self::assertArrayNotHasKey(key: 'timeEntry', array: $this->objects->lines['line-1']);
	}//end testARefusedLineKeepsItsHours()

	/**
	 * A booking humaniq did not answer counts as failed and saves nothing.
	 *
	 * @return void
	 */
	public function testAnUnansweredBookingFails(): void {
		$this->bookings->method('bookingFor')->willReturn(['status' => 'unavailable', 'entryId' => '', 'reason' => '']);

		self::assertSame(expected: 1, actual: $this->build()->run()['failed']);
		self::assertSame(expected: [], actual: $this->objects->saves);
	}//end testAnUnansweredBookingFails()

	/**
	 * Without humaniq nothing is read or asked; without OpenRegister nothing is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entry-core/spec.md#scenario-without-humaniq-nothing-is-asked
	 */
	public function testWithoutHumaniqOrOpenRegisterNothingHappens(): void {
		$bookings = $this->createMock(originalClassName: HumaniqBookingRequest::class);
		$bookings->method('isAvailable')->willReturn(false);
		$bookings->expects($this->never())->method('bookingFor');
		$this->bookings = $bookings;

		self::assertSame(expected: 'no-humaniq', actual: $this->build()->run()['status']);
		self::assertSame(expected: [], actual: $this->objects->reads);

		$this->setUp();
		self::assertSame(expected: 'no-openregister', actual: $this->build(openRegister: false)->run()['status']);
		self::assertSame(expected: [], actual: $this->objects->reads);
	}//end testWithoutHumaniqOrOpenRegisterNothingHappens()
}//end class
