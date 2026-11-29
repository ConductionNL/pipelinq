<?php

/**
 * Pipelinq BookingLinkLog.
 *
 * The appointments booked through a user's booking link, as board
 * PqBoekingslink lists them under "Booked through the link": who booked,
 * when the appointment is, how it takes place and what it is about. The
 * appointment itself lives in the user's calendar; this keeps the short list
 * the owner sees on My booking link, in a pipelinq user preference of the
 * owner. The booker's email address is not kept here (it is in the event).
 * Only the most recent bookings are kept.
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

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IConfig;

/**
 * Records and lists the bookings made through a user's booking link.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkLog {

	/**
	 * The user preference that holds the list.
	 *
	 * @var string
	 */
	public const KEY = 'booking_link_booked';

	/**
	 * How many bookings are kept; the oldest booked goes first.
	 *
	 * @var int
	 */
	public const KEEP = 20;

	/**
	 * The longest name or subject the list keeps.
	 *
	 * @var int
	 */
	private const TEXT_MAX = 120;

	/**
	 * The ways of meeting the list names; anything else is kept as not said.
	 *
	 * @var array<int, string>
	 */
	private const CHANNELS = ['phone', 'video', 'desk'];

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The user preferences.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Add a booking to the owner's list, dropping the oldest booked beyond `KEEP`.
	 *
	 * @param string                $owner   The owner's uid.
	 * @param array<string, string> $booking `start` and `end` (ISO-8601), `name`, and optionally `channel`
	 *                                       (`phone`, `video` or `desk`) and `subject`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function record(string $owner, array $booking): void {
		$channel = (string)($booking['channel'] ?? '');
		if (in_array($channel, self::CHANNELS, true) === false) {
			$channel = '';
		}

		$entries = $this->stored(owner: $owner);
		$entries[] = [
			'start' => (string)($booking['start'] ?? ''),
			'end' => (string)($booking['end'] ?? ''),
			'name' => self::clip(text: (string)($booking['name'] ?? '')),
			'channel' => $channel,
			'subject' => self::clip(text: (string)($booking['subject'] ?? '')),
		];
		$entries = array_slice($entries, -self::KEEP);

		$this->config->setUserValue($owner, AppIdentity::APP_ID, self::KEY, (string)json_encode($entries));
	}//end record()

	/**
	 * The owner's bookings through the link, the latest appointment first.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return array<int, array{start: string, end: string, name: string, channel: string, subject: string}> The bookings.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function recent(string $owner): array {
		$entries = $this->stored(owner: $owner);
		usort(
			$entries,
			static fn (array $one, array $other): int => self::moment(start: $other['start']) <=> self::moment(start: $one['start'])
		);

		return $entries;
	}//end recent()

	/**
	 * The stored list; a damaged preference or a damaged entry reads as nothing.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return array<int, array{start: string, end: string, name: string, channel: string, subject: string}> The entries, in the order booked.
	 */
	private function stored(string $owner): array {
		$decoded = json_decode((string)$this->config->getUserValue($owner, AppIdentity::APP_ID, self::KEY, '[]'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		$entries = [];
		foreach ($decoded as $entry) {
			if (is_array($entry) === false || is_string($entry['start'] ?? null) === false || is_string($entry['name'] ?? null) === false) {
				continue;
			}

			$entries[] = [
				'start' => $entry['start'],
				'end' => (string)($entry['end'] ?? ''),
				'name' => $entry['name'],
				'channel' => (string)($entry['channel'] ?? ''),
				'subject' => (string)($entry['subject'] ?? ''),
			];
		}

		return $entries;
	}//end stored()

	/**
	 * A start as a Unix timestamp; one that is no moment sorts last.
	 *
	 * @param string $start ISO-8601.
	 *
	 * @return int The timestamp, or 0.
	 */
	private static function moment(string $start): int {
		$moment = strtotime($start);
		if ($moment === false) {
			return 0;
		}

		return $moment;
	}//end moment()

	/**
	 * Text trimmed and cut to the length the list keeps.
	 *
	 * @param string $text The text.
	 *
	 * @return string The clipped text.
	 */
	private static function clip(string $text): string {
		return mb_substr(trim($text), 0, self::TEXT_MAX);
	}//end clip()
}//end class
