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
use OCP\IL10N;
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
	 * Constructor.
	 *
	 * @param IMailer          $mailer The mailer.
	 * @param BookingLinkOwner $owners The owner's name, language and time zone.
	 * @param IUserManager     $users  The owner's email address.
	 * @param LoggerInterface  $logger Where a mail that could not be sent is noted.
	 */
	public function __construct(
		private readonly IMailer $mailer,
		private readonly BookingLinkOwner $owners,
		private readonly IUserManager $users,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mail both sides of a booking that landed in the owner's calendar.
	 *
	 * @param string               $owner   The owner's uid.
	 * @param array<string, mixed> $booking `start` and `end` (DateTimeImmutable), `name` and `email` of the
	 *                                      booker, and optionally `channel` and `subject`.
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
	 * @return void
	 */
	private function send(IMessage $message, string $to): void {
		try {
			$this->mailer->send($message);
		} catch (Throwable $e) {
			$this->logger->warning('Booking link confirmation to the ' . $to . ' could not be sent', ['exception' => $e]);
		}
	}//end send()
}//end class
