<?php

/**
 * Pipelinq BookingLinkBooking.
 *
 * The booker's details behind a booking link: the checked name and email,
 * the way of meeting written, and the text the calendar event carries.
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

use OCP\IL10N;

/**
 * The booker's details and the calendar event's text for BookingLinkService::book().
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
 */
final class BookingLinkBooking {
	/**
	 * The longest name a booker can give.
	 *
	 * @var int
	 */
	private const NAME_MAX = 120;

	/**
	 * The longest subject a booking keeps.
	 *
	 * @var int
	 */
	private const SUBJECT_MAX = 500;

	/**
	 * The booker's trimmed name and email, or null when the name is empty or
	 * too long or the email is no email address.
	 *
	 * @param array<string, string> $booker The booker as the form sent it.
	 *
	 * @return array{name: string, email: string}|null The booker.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function booker(array $booker): array|null {
		$name = trim((string)($booker['name'] ?? ''));
		$email = trim((string)($booker['email'] ?? ''));
		if ($name === '' || mb_strlen($name) > self::NAME_MAX || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return null;
		}

		return ['name' => $name, 'email' => $email];
	}//end booker()

	/**
	 * The way of meeting written: the booker's choice only when the owner offers phone or video.
	 *
	 * @param array<string, string> $booker The booker.
	 * @param string                $how    The owner's way of meeting.
	 *
	 * @return string The channel.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function channel(array $booker, string $how): string {
		if ($how !== 'phone-or-video') {
			return $how;
		}

		return (string)($booker['channel'] ?? '');
	}//end channel()

	/**
	 * The calendar event's summary, description and listed fields, in the owner's language.
	 *
	 * @param IL10N                $l10n    The owner's translations.
	 * @param array<string, mixed> $booking `booker` (with its channel) and `token`.
	 *
	 * @return array{summary: string, description: string, listed: array<string, string>} The text.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function eventText(IL10N $l10n, array $booking): array {
		$booker = $booking['booker'];
		return [
			'summary' => $l10n->t('Meeting with %s', [$booker['name']]),
			'description' => self::description(l10n: $l10n, booker: $booker),
			'listed' => self::listedOf(booker: $booker, token: $booking['token']),
		];
	}//end eventText()

	/**
	 * What the calendar event lists about the booking, for the owner's bookings view.
	 *
	 * @param array<string, string> $booker The booker, with name, email and channel.
	 * @param string                $token  The link's token.
	 *
	 * @return array{name: string, email: string, channel: string, subject: string, token: string} The listed fields.
	 */
	private static function listedOf(array $booker, string $token): array {
		return [
			'name' => $booker['name'],
			'email' => $booker['email'],
			'channel' => $booker['channel'],
			'subject' => (string)($booker['subject'] ?? ''),
			'token' => $token,
		];
	}//end listedOf()

	/**
	 * The text the booking carries in the owner's calendar.
	 *
	 * @param IL10N                 $l10n   The owner's translations.
	 * @param array<string, string> $booker `name`, `email`, and optionally `subject` and `channel`
	 *                                      (`phone`, `video`, `desk` or anything else for not said).
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	private static function description(IL10N $l10n, array $booker): string {
		$lines = [$l10n->t('Booked through your booking link by %1$s (%2$s).', [$booker['name'], $booker['email']])];
		$subject = mb_substr(trim((string)($booker['subject'] ?? '')), 0, self::SUBJECT_MAX);
		if ($subject !== '') {
			$lines[] = $l10n->t('About: %s', [$subject]);
		}

		$how = (new BookingLinkText(l10n: $l10n))->how(channel: (string)($booker['channel'] ?? ''));
		if ($how !== '') {
			$lines[] = $how;
		}

		return implode("\n", $lines);
	}//end description()
}//end class
