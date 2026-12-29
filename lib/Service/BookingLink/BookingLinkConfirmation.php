<?php

/**
 * Pipelinq BookingLinkConfirmation.
 *
 * The confirmation to both sides of an appointment booked through a booking
 * link (board PqBookingLink: "De afspraak komt in uw agenda ... met een
 * bevestiging aan u beiden"). The booker gets a mail with the moment, how the
 * meeting takes place and what it is about, and the appointment as a calendar
 * invitation (.ics); the owner gets a mail naming who booked. Both are written
 * in the owner's language and time zone. Replies go to the other side. A mail
 * that cannot be sent never undoes the booking: it is logged and skipped. The
 * owner gets no mail when their account has no email address.
 *
 * The booker's mail carries the address of the page where they move or
 * cancel the appointment. A cancellation is told to the owner by mail with an
 * iCalendar METHOD:CANCEL for the event, asking them to remove it from their
 * calendar: pipelinq does not change the event itself (FINISH-ORDER decision
 * 29 Nov 2026, booking link reschedule/cancel option (a), OCP only).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\BookingLink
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

namespace OCA\Pipelinq\Service\BookingLink;

use DateTimeImmutable;
use DateTimeZone;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Mails the confirmation of a link booking to the booker and to the owner.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkConfirmation {

	/**
	 * The file name of the invitation the booker gets.
	 *
	 * @var string
	 */
	public const INVITATION = 'appointment.ics';

	/**
	 * The file name of the cancellation the owner gets.
	 *
	 * @var string
	 */
	public const CANCELLATION = 'cancellation.ics';

	/**
	 * The route of the page where the booker moves or cancels an appointment.
	 *
	 * @var string
	 */
	public const MANAGE_ROUTE = 'pipelinq.bookingLinkAppointmentPage.show';

	/**
	 * Constructor.
	 *
	 * @param IMailer          $mailer The mailer.
	 * @param BookingLinkOwner $owners The owner's name, email address, language and time zone.
	 * @param LoggerInterface  $logger Where a mail that could not be sent is noted.
	 * @param IURLGenerator    $urls   The address of the page where the booker moves or cancels.
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly BookingLinkOwner $owners,
		private readonly LoggerInterface $logger,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * Mail both sides of a booking that landed in the owner's calendar.
	 *
	 * @param string               $owner   The owner's uid.
	 * @param array<string, mixed> $booking `start` and `end` (DateTimeImmutable), `name` and `email` of the
	 *                                      booker, and optionally `channel`, `subject`, and `token` and `ref`
	 *                                      (the link and the booking's reference, for the page to move or
	 *                                      cancel it).
	 * @param string               $ics     The appointment as an iCalendar file, for the booker.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function confirm(string $owner, array $booking, string $ics): void {
		$ctx = $this->confirmation(owner: $owner, booking: $booking);

		$this->send(message: $this->bookerMessage(ctx: $ctx, ics: $ics), to: 'booker');

		if ($ctx['ownerEmail'] === '') {
			return;
		}

		$this->send(message: $this->ownerMessage(ctx: $ctx), to: 'owner');
	}//end confirm()

	/**
	 * What both mails of a confirmation are written from.
	 *
	 * @param string               $owner   The owner's uid.
	 * @param array<string, mixed> $booking The booking.
	 *
	 * @return array<string, mixed> `l10n`, `ownerName`, `ownerEmail`, `name`, `email`, `details` and `booking`.
	 */
	private function confirmation(string $owner, array $booking): array {
		$l10n = $this->owners->translations(owner: $owner);

		return [
			'l10n' => $l10n,
			'ownerName' => $this->owners->displayName(owner: $owner),
			'ownerEmail' => $this->owners->email(owner: $owner),
			'name' => (string)$booking['name'],
			'email' => (string)$booking['email'],
			'details' => $this->details(owner: $owner, l10n: $l10n, booking: $booking),
			'booking' => $booking,
		];
	}//end confirmation()

	/**
	 * The mail to the booker: the appointment, the invitation attached and how to move or cancel it.
	 *
	 * @param array<string, mixed> $ctx What `confirmation()` made.
	 * @param string               $ics The appointment as an iCalendar file.
	 *
	 * @return IMessage The message.
	 */
	private function bookerMessage(array $ctx, string $ics): IMessage {
		$l10n      = $ctx['l10n'];
		$ownerName = $ctx['ownerName'];
		$message   = $this->mailer->createMessage();
		$message->setTo([$ctx['email'] => $ctx['name']]);
		$message->setSubject($l10n->t('Your appointment with %s', [$ownerName]));
		$message->setPlainBody(implode("\n", $this->bookerLines(ctx: $ctx)));
		$message->attach($this->mailer->createAttachment($ics, self::INVITATION, 'text/calendar'));
		if ($ctx['ownerEmail'] !== '') {
			$message->setReplyTo([$ctx['ownerEmail'] => $ownerName]);
		}

		return $message;
	}//end bookerMessage()

	/**
	 * The mail to the owner: who booked, the appointment and that it is in their calendar.
	 *
	 * @param array<string, mixed> $ctx What `confirmation()` made.
	 *
	 * @return IMessage The message.
	 */
	private function ownerMessage(array $ctx): IMessage {
		$l10n    = $ctx['l10n'];
		$message = $this->mailer->createMessage();
		$message->setTo([$ctx['ownerEmail'] => $ctx['ownerName']]);
		$message->setReplyTo([$ctx['email'] => $ctx['name']]);
		$message->setSubject($l10n->t('%s booked an appointment through your link', [$ctx['name']]));
		$message->setPlainBody(implode("\n", $this->ownerLines(ctx: $ctx)));

		return $message;
	}//end ownerMessage()

	/**
	 * The lines of the booker's mail.
	 *
	 * @param array<string, mixed> $ctx What `confirmation()` made.
	 *
	 * @return array<int, string> The lines.
	 */
	private function bookerLines(array $ctx): array {
		$l10n = $ctx['l10n'];
		$details = (array)$ctx['details'];

		return [
			$l10n->t('Your appointment with %s is booked.', [$ctx['ownerName']]),
			'',
			...$details,
			'',
			$l10n->t('The invitation is attached, so you can add the appointment to your calendar.'),
			...$this->manageLines(l10n: $l10n, booking: $ctx['booking']),
		];
	}//end bookerLines()

	/**
	 * The lines of the owner's mail.
	 *
	 * @param array<string, mixed> $ctx What `confirmation()` made.
	 *
	 * @return array<int, string> The lines.
	 */
	private function ownerLines(array $ctx): array {
		$l10n = $ctx['l10n'];
		$details = (array)$ctx['details'];

		return [
			$l10n->t('%1$s (%2$s) booked an appointment through your booking link.', [$ctx['name'], $ctx['email']]),
			'',
			...$details,
			'',
			$l10n->t('It is in your calendar.'),
		];
	}//end ownerLines()

	/**
	 * Tell the owner that the booker cancelled an appointment booked through the link.
	 *
	 * The mail carries the event as an iCalendar METHOD:CANCEL when its UID is
	 * known, and asks the owner to remove it from their calendar. An owner
	 * without an email address gets no mail.
	 *
	 * @param string               $owner   The owner's uid.
	 * @param array<string, mixed> $booking The booking as `BookingLinkLog::find()` gives it: `start` and
	 *                                      `end` (ISO-8601), `name`, `channel`, `subject` and `uid`.
	 * @param DateTimeImmutable    $stamp   When it was cancelled.
	 *
	 * @return bool True when the mail went out.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function cancelled(string $owner, array $booking, DateTimeImmutable $stamp): bool {
		$ownerEmail = $this->owners->email(owner: $owner);
		if ($ownerEmail === '') {
			return false;
		}

		$l10n = $this->owners->translations(owner: $owner);
		$ctx  = ['l10n' => $l10n, 'booking' => $booking, 'stamp' => $stamp];

		$message = $this->mailer->createMessage();
		$message->setTo([$ownerEmail => $this->owners->displayName(owner: $owner)]);
		$message->setSubject($l10n->t('%s cancelled the appointment booked through your link', [(string)$booking['name']]));
		$message->setPlainBody($this->cancellationBody(ctx: $ctx, details: $this->details(owner: $owner, l10n: $l10n, booking: $booking)));
		$this->attachCancellation(message: $message, ctx: $ctx);

		return $this->send(message: $message, to: 'owner');
	}//end cancelled()

	/**
	 * The plain-text body of the owner's cancellation mail.
	 *
	 * @param array<string, mixed> $ctx     `l10n` (the owner's translations) and `booking`.
	 * @param array<int, string>   $details The lines `details()` made for the booking.
	 *
	 * @return string The body.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function cancellationBody(array $ctx, array $details): string {
		$l10n = $ctx['l10n'];

		return implode(
			"\n",
			[
				$l10n->t('%s cancelled the appointment booked through your booking link.', [(string)$ctx['booking']['name']]),
				'',
				...$details,
				'',
				$l10n->t('The appointment is still in your calendar: remove it from your calendar.'),
			]
		);
	}//end cancellationBody()

	/**
	 * Attach the METHOD:CANCEL iCalendar when the booking's UID is known.
	 *
	 * @param IMessage             $message The mail.
	 * @param array<string, mixed> $ctx     `l10n` (the owner's translations), `booking` and `stamp` (when it was cancelled).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function attachCancellation(IMessage $message, array $ctx): void {
		$uid = trim((string)($ctx['booking']['uid'] ?? ''));
		if ($uid === '') {
			return;
		}

		$ics = self::cancellationIcs(event: self::cancelledEvent(ctx: $ctx, uid: $uid), stamp: $ctx['stamp']);
		$message->attach($this->mailer->createAttachment($ics, self::CANCELLATION, 'text/calendar; method=CANCEL'));
	}//end attachCancellation()

	/**
	 * The cancelled booking as the event `cancellationIcs()` writes.
	 *
	 * @param array<string, mixed> $ctx `l10n` (the owner's translations) and `booking`.
	 * @param string               $uid The event's UID.
	 *
	 * @return array{uid: string, start: DateTimeImmutable, end: DateTimeImmutable, summary: string} The event.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private static function cancelledEvent(array $ctx, string $uid): array {
		$booking = $ctx['booking'];

		return [
			'uid' => $uid,
			'start' => new DateTimeImmutable((string)$booking['start']),
			'end' => new DateTimeImmutable((string)$booking['end']),
			'summary' => $ctx['l10n']->t('Meeting with %s', [(string)$booking['name']]),
		];
	}//end cancelledEvent()

	/**
	 * The iCalendar METHOD:CANCEL for one event.
	 *
	 * @param array{uid: string, start: DateTimeImmutable, end: DateTimeImmutable, summary: string} $event The event.
	 * @param DateTimeImmutable                                                                     $stamp The moment.
	 *
	 * @return string The iCalendar text, CRLF line ends.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public static function cancellationIcs(array $event, DateTimeImmutable $stamp): string {
		$utc = new DateTimeZone('UTC');
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Conduction//Pipelinq booking link//EN',
			'METHOD:CANCEL',
			'BEGIN:VEVENT',
			'UID:' . self::icsText(text: $event['uid']),
			'DTSTAMP:' . $stamp->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTSTART:' . $event['start']->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTEND:' . $event['end']->setTimezone($utc)->format('Ymd\THis\Z'),
			'SEQUENCE:1',
			'STATUS:CANCELLED',
			'SUMMARY:' . self::icsText(text: $event['summary']),
			'END:VEVENT',
			'END:VCALENDAR',
		];

		return implode("\r\n", $lines) . "\r\n";
	}//end cancellationIcs()

	/**
	 * Text escaped for an iCalendar property value (RFC 5545 3.3.11).
	 *
	 * @param string $text The text.
	 *
	 * @return string The escaped text.
	 */
	private static function icsText(string $text): string {
		$text = str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', '\\n'], $text);
		return $text;
	}//end icsText()

	/**
	 * The lines of the booker's mail that point at the page to move or cancel the appointment.
	 *
	 * @param IL10N                $l10n    The owner's translations.
	 * @param array<string, mixed> $booking The booking, see `confirm()`.
	 *
	 * @return array<int, string> The lines; none when the booking has no reference.
	 */
	private function manageLines(IL10N $l10n, array $booking): array {
		$token = (string)($booking['token'] ?? '');
		$ref = (string)($booking['ref'] ?? '');
		if ($token === '' || $ref === '') {
			return [];
		}

		$url = $this->urls->linkToRouteAbsolute(self::MANAGE_ROUTE, ['token' => $token, 'ref' => $ref]);
		return ['', $l10n->t('To move or cancel the appointment: %s', [$url])];
	}//end manageLines()

	/**
	 * The lines both mails share: when, how and what about.
	 *
	 * @param string               $owner   The owner's uid.
	 * @param IL10N                $l10n    The owner's translations.
	 * @param array<string, mixed> $booking The booking, see `confirm()`.
	 *
	 * @return array<int, string> The lines.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private function details(string $owner, IL10N $l10n, array $booking): array {
		$zone = $this->owners->zone(owner: $owner)->getName();
		$text = new BookingLinkText(l10n: $l10n);
		$slot = $text->slot(slot: ['start' => self::iso(moment: $booking['start']), 'end' => self::iso(moment: $booking['end'])], zone: $zone);

		$lines = [$l10n->t('When: %1$s (%2$s)', [$slot['label'], $zone])];
		$how = $text->how(channel: (string)($booking['channel'] ?? ''));
		if ($how !== '') {
			$lines[] = $how;
		}

		$subject = trim((string)($booking['subject'] ?? ''));
		if ($subject !== '') {
			$lines[] = $l10n->t('About: %s', [$subject]);
		}

		return $lines;
	}//end details()

	/**
	 * A moment as ISO-8601 with its offset.
	 *
	 * @param mixed $moment A DateTimeImmutable, or ISO-8601 already.
	 *
	 * @return string The moment.
	 */
	private static function iso(mixed $moment): string {
		if ($moment instanceof DateTimeImmutable) {
			return $moment->format(DATE_ATOM);
		}

		return (string)$moment;
	}//end iso()

	/**
	 * Send a mail; a failure is logged and never reaches the booking.
	 *
	 * @param IMessage $message The mail.
	 * @param string   $to      `booker` or `owner`, for the log.
	 *
	 * @return bool True when the mail went out.
	 */
	private function send(IMessage $message, string $to): bool {
		try {
			$this->mailer->send($message);
		} catch (Throwable $e) {
			$this->logger->warning('Booking link confirmation to the ' . $to . ' could not be sent', ['exception' => $e]);
			return false;
		}

		return true;
	}//end send()
}//end class
