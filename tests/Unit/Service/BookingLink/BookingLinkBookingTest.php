<?php

/**
 * Unit tests for BookingLinkBooking.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BookingLink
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

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use OCA\Pipelinq\Service\BookingLink\BookingLinkBooking;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The booker's details and the calendar event's text behind a booking link.
 */
#[CoversClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkBooking::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkText::class)]
class BookingLinkBookingTest extends TestCase {

	/**
	 * Translations that fill in the placeholders.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		return $l10n;
	}//end l10n()

	/**
	 * A name and a valid email are kept, trimmed; anything else is refused.
	 *
	 * @return void
	 */
	public function testTheBookerNeedsANameAndAValidEmail(): void {
		$booking = new BookingLinkBooking();

		$this->assertSame(['name' => 'Fatima', 'email' => 'f@example.org'], $booking->booker(booker: ['name' => ' Fatima ', 'email' => ' f@example.org ']));
		$this->assertNull($booking->booker(booker: ['name' => '', 'email' => 'f@example.org']));
		$this->assertNull($booking->booker(booker: ['name' => str_repeat('a', 121), 'email' => 'f@example.org']));
		$this->assertNotNull($booking->booker(booker: ['name' => str_repeat('a', 120), 'email' => 'f@example.org']), 'A name of exactly the maximum is kept.');
		$this->assertNull($booking->booker(booker: ['name' => 'Fatima', 'email' => 'not an address']));
		$this->assertNull($booking->booker(booker: []));
	}//end testTheBookerNeedsANameAndAValidEmail()

	/**
	 * The booker chooses the channel only when the owner offers phone or video.
	 *
	 * @return void
	 */
	public function testTheBookerChoosesTheChannelOnlyWhenOffered(): void {
		$booking = new BookingLinkBooking();

		$this->assertSame('video', $booking->channel(booker: ['channel' => 'video'], how: 'phone-or-video'));
		$this->assertSame('', $booking->channel(booker: [], how: 'phone-or-video'));
		$this->assertSame('desk', $booking->channel(booker: ['channel' => 'video'], how: 'desk'));
	}//end testTheBookerChoosesTheChannelOnlyWhenOffered()

	/**
	 * The event names the booker, says what it is about and how, and lists the fields.
	 *
	 * @return void
	 */
	public function testTheEventTextNamesTheBookerTheSubjectAndTheWay(): void {
		$text = (new BookingLinkBooking())->eventText(
			l10n: $this->l10n(),
			booking: [
				'booker' => ['name' => 'Fatima', 'email' => 'f@example.org', 'channel' => 'phone', 'subject' => '  Parking permit  '],
				'token' => 'tok-1',
			]
		);

		$this->assertSame('Meeting with Fatima', $text['summary']);
		$this->assertSame(
			"Booked through your booking link by Fatima (f@example.org).\nAbout: Parking permit\nHow: phone call",
			$text['description']
		);
		$this->assertSame(
			['name' => 'Fatima', 'email' => 'f@example.org', 'channel' => 'phone', 'subject' => '  Parking permit  ', 'token' => 'tok-1'],
			$text['listed']
		);
	}//end testTheEventTextNamesTheBookerTheSubjectAndTheWay()

	/**
	 * Without a subject or a known way the description is one line, and a long subject is cut.
	 *
	 * @return void
	 */
	public function testTheDescriptionLeavesOutWhatIsNotSaidAndCutsALongSubject(): void {
		$booking = new BookingLinkBooking();
		$plain = $booking->eventText(l10n: $this->l10n(), booking: ['booker' => ['name' => 'Ab', 'email' => 'a@b.nl', 'channel' => ''], 'token' => 't']);
		$this->assertSame('Booked through your booking link by Ab (a@b.nl).', $plain['description']);
		$this->assertSame('', $plain['listed']['subject']);

		$long = $booking->eventText(
			l10n: $this->l10n(),
			booking: ['booker' => ['name' => 'Ab', 'email' => 'a@b.nl', 'channel' => '', 'subject' => str_repeat('x', 600)], 'token' => 't']
		);
		$this->assertSame('About: ' . str_repeat('x', 500), explode("\n", $long['description'])[1]);
	}//end testTheDescriptionLeavesOutWhatIsNotSaidAndCutsALongSubject()
}//end class
