<?php

/**
 * Pipelinq BookingLinkChoices.
 *
 * What the owner of a booking link lets the other person choose (board
 * PqBoekingslink, "What the other person can choose"): the length of the
 * appointment (15, 30 or 60 minutes), the window it falls in (working hours,
 * Monday to Friday 9:00 to 17:00, or 9:00 to 16:00 and not on Friday) and how
 * the meeting takes place (phone or video, the other person chooses; phone
 * only; at the desk). Each choice is a pipelinq user preference of the owner;
 * a missing or unknown value reads as the first option.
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
 * Reads and saves the owner's booking link choices.
 *
 * @spec openspec/changes/specify-capability-rows/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkChoices {

	/**
	 * The lengths an appointment can have, in minutes; the first is the default.
	 *
	 * @var array<int, int>
	 */
	public const DURATIONS = [30, 15, 60];

	/**
	 * The windows an appointment can fall in: first minute, last minute and the last weekday (1 = Monday).
	 *
	 * @var array<string, array{0: int, 1: int, 2: int}>
	 */
	public const WINDOWS = [
		'working-hours' => [540, 1020, 5],
		'mornings-to-four-no-friday' => [540, 960, 4],
	];

	/**
	 * How the meeting takes place: the booker chooses phone or video, phone only, or at the desk.
	 *
	 * @var array<int, string>
	 */
	public const HOWS = ['phone-or-video', 'phone', 'desk'];

	/**
	 * The user preference per choice.
	 *
	 * @var array<string, string>
	 */
	private const KEYS = [
		'duration' => 'booking_link_duration',
		'window' => 'booking_link_window',
		'how' => 'booking_link_how',
	];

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
	 * The owner's choices, unknown values read as the default.
	 *
	 * @param string $userId The owner.
	 *
	 * @return array{duration: int, window: string, how: string, dayStart: int, dayEnd: int, lastWeekday: int}
	 *         The choices, with the window spelled out in minutes after midnight and its last weekday.
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function for(string $userId): array {
		$stored = [];
		foreach (self::KEYS as $choice => $key) {
			$stored[$choice] = (string)$this->config->getUserValue($userId, AppIdentity::APP_ID, $key, '');
		}

		return self::resolve(choices: $stored);
	}//end for()

	/**
	 * Save the choices the owner sent; a choice not sent is kept, an unknown value is refused.
	 *
	 * @param string               $userId  The owner.
	 * @param array<string, mixed> $choices `duration` (minutes), `window` and/or `how`.
	 *
	 * @return array<string, mixed>|null The owner's choices after saving, or null when a value is not one of the options
	 *                                   (nothing is saved then).
	 *
	 * @spec openspec/changes/specify-capability-rows/tasks.md#task-34.1
	 */
	public function save(string $userId, array $choices): ?array {
		$valid = [];
		foreach (self::KEYS as $choice => $key) {
			if (array_key_exists($choice, $choices) === false) {
				continue;
			}

			$value = (string)$choices[$choice];
			if (self::allowed(choice: $choice, value: $value) === false) {
				return null;
			}

			$valid[$key] = $value;
		}

		foreach ($valid as $key => $value) {
			$this->config->setUserValue($userId, AppIdentity::APP_ID, $key, $value);
		}

		return $this->for(userId: $userId);
	}//end save()

	/**
	 * The choices with unknown values replaced by the default, and the window spelled out.
	 *
	 * @param array<string, string> $choices The stored values.
	 *
	 * @return array{duration: int, window: string, how: string, dayStart: int, dayEnd: int, lastWeekday: int} The choices.
	 */
	private static function resolve(array $choices): array {
		$duration = self::DURATIONS[0];
		if (self::allowed(choice: 'duration', value: $choices['duration']) === true) {
			$duration = (int)$choices['duration'];
		}

		$window = array_key_first(self::WINDOWS);
		if (self::allowed(choice: 'window', value: $choices['window']) === true) {
			$window = $choices['window'];
		}

		$how = self::HOWS[0];
		if (self::allowed(choice: 'how', value: $choices['how']) === true) {
			$how = $choices['how'];
		}

		[$dayStart, $dayEnd, $lastWeekday] = self::WINDOWS[$window];
		return [
			'duration' => $duration,
			'window' => $window,
			'how' => $how,
			'dayStart' => $dayStart,
			'dayEnd' => $dayEnd,
			'lastWeekday' => $lastWeekday,
		];
	}//end resolve()

	/**
	 * Whether a value is one of a choice's options.
	 *
	 * @param string $choice `duration`, `window` or `how`.
	 * @param string $value  The value.
	 *
	 * @return bool True for an option.
	 */
	private static function allowed(string $choice, string $value): bool {
		return match ($choice) {
			'duration' => in_array($value, array_map('strval', self::DURATIONS), true),
			'window' => array_key_exists($value, self::WINDOWS),
			'how' => in_array($value, self::HOWS, true),
			default => false,
		};
	}//end allowed()
}//end class
