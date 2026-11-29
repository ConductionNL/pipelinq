<?php

/**
 * Pipelinq BookingLinkConfirmation.
 *
 * The confirmation to both sides of an appointment booked through a booking
 * link (board PqBoekingslink: "De afspraak komt in uw agenda ... met een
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
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\BookingLink;

use DateTimeImmutable;
use DateTimeZone;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Mails the confirmation of a link booking to the booker and to the owner.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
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
	public const MANAGE_ROUTE = 'pipelinq.bookingLinkPage.appointment';

	/**
	 * Constructor.
	 *
	 * @param IMailer          $mailer The mailer.
	 * @param BookingLinkOwner $owners The owner's name, language and time zone.
	 * @param IUserManager     $users  The owner's email address.
	 * @param LoggerInterface  $logger Where a mail that could not be sent is noted.
	 * @param IURLGenerator    $urls   The address of the page where the booker moves or cancels.
	 * @param ITimeFactory     $time   The clock, for the cancellation's stamp.
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly BookingLinkOwner $owners,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
		private readonly IURLGenerator $urls,
		private readonly ITimeFactory $time,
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
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function confirm(string $owner, array $booking, string $ics): void {
		$l10n = $this->owners->translations(owner: $owner);
		$ownerName = $this->owners->displayName(owner: $owner);
		$ownerEmail = trim((string)$this->users->get($owner)?->getEMailAddress());
		$name = (string)$booking['name'];
		$email = (string)$booking['email'];
		$details = $this->details(owner: $owner, l10n: $l10n, booking: $booking);

		$forBooker = $this->mailer->createMessage();
		$forBooker->setTo([$email => $name]);
		$forBooker->setSubject($l10n->t('Your appointment with %s', [$ownerName]));
		$forBooker->setPlainBody(
			implode(
				"\n",
				[
					$l10n->t('Your appointment with %s is booked.', [$ownerName]),
					'',
					...$details,
					'',
					$l10n->t('The invitation is attached, so you can add the appointment to your calendar.'),
					...$this->manageLines(l10n: $l10n, booking: $booking),
				]
			)
		);
		$forBooker->attach($this->mailer->createAttachment($ics, self::INVITATION, 'text/calendar'));
		if ($ownerEmail !== '') {
			$forBooker->setReplyTo([$ownerEmail => $ownerName]);
		}

		$this->send(message: $forBooker, to: 'booker');

		if ($ownerEmail === '') {
			return;
		}

		$forOwner = $this->mailer->createMessage();
		$forOwner->setTo([$ownerEmail => $ownerName]);
		$forOwner->setReplyTo([$email => $name]);
		$forOwner->setSubject($l10n->t('%s booked an appointment through your link', [$name]));
		$forOwner->setPlainBody(
			implode(
				"\n",
				[
					$l10n->t('%1$s (%2$s) booked an appointment through your booking link.', [$name, $email]),
					'',
					...$details,
					'',
					$l10n->t('It is in your calendar.'),
				]
			)
		);
		$this->send(message: $forOwner, to: 'owner');
	}//end confirm()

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
	 *
	 * @return bool True when the mail went out.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function cancelled(string $owner, array $booking): bool {
		$ownerEmail = trim((string)$this->users->get($owner)?->getEMailAddress());
		if ($ownerEmail === '') {
			return false;
		}

		$l10n = $this->owners->translations(owner: $owner);
		$ownerName = $this->owners->displayName(owner: $owner);
		$name = (string)$booking['name'];

		$message = $this->mailer->createMessage();
		$message->setTo([$ownerEmail => $ownerName]);
		$message->setSubject($l10n->t('%s cancelled the appointment booked through your link', [$name]));
		$message->setPlainBody(
			implode(
				"\n",
				[
					$l10n->t('%s cancelled the appointment booked through your booking link.', [$name]),
					'',
					...$this->details(owner: $owner, l10n: $l10n, booking: $booking),
					'',
					$l10n->t('The appointment is still in your calendar: remove it from your calendar.'),
				]
			)
		);
		$uid = trim((string)($booking['uid'] ?? ''));
		if ($uid !== '') {
			$ics = self::cancellationIcs(
				uid: $uid,
				start: new DateTimeImmutable((string)$booking['start']),
				end: new DateTimeImmutable((string)$booking['end']),
				summary: $l10n->t('Meeting with %s', [$name]),
				stamp: new DateTimeImmutable('@' . $this->time->getTime())
			);
			$message->attach($this->mailer->createAttachment($ics, self::CANCELLATION, 'text/calendar; method=CANCEL'));
		}

		return $this->send(message: $message, to: 'owner');
	}//end cancelled()

	/**
	 * The iCalendar METHOD:CANCEL for one event.
	 *
	 * @param string            $uid     The event's UID.
	 * @param DateTimeImmutable $start   Start of the event.
	 * @param DateTimeImmutable $end     End of the event.
	 * @param string            $summary The event's title.
	 * @param DateTimeImmutable $stamp   When the cancellation is made.
	 *
	 * @return string The iCalendar text, CRLF line ends.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public static function cancellationIcs(
		string $uid,
		DateTimeImmutable $start,
		DateTimeImmutable $end,
		string $summary,
		DateTimeImmutable $stamp,
	): string {
		$utc = new DateTimeZone('UTC');
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Conduction//Pipelinq booking link//EN',
			'METHOD:CANCEL',
			'BEGIN:VEVENT',
			'UID:' . self::icsText(text: $uid),
			'DTSTAMP:' . $stamp->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z'),
			'DTEND:' . $end->setTimezone($utc)->format('Ymd\THis\Z'),
			'SEQUENCE:1',
			'STATUS:CANCELLED',
			'SUMMARY:' . self::icsText(text: $summary),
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
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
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
