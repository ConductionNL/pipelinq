<?php

/**
 * Pipelinq BookingLinkOwner.
 *
 * What the booking link needs to know of the user who owns it: the time zone
 * their working day is in, and the language the booked event is written in.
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

use DateTimeZone;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use Throwable;

/**
 * The owner's time zone, language and booking link choices.
 *
 * @spec openspec/specs/appointment-booking/spec.md#requirement-a-user-can-send-a-booking-link-that-offers-the-free-slots-in-their-own-calendar
 */
class BookingLinkOwner {

	/**
	 * Constructor.
	 *
	 * @param IConfig            $config  The user's and the server's time zone.
	 * @param IUserManager       $users   The user, for their language.
	 * @param IFactory           $l10n    The translations.
	 * @param BookingLinkChoices $choices The length, window and way of meeting the owner offers.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IUserManager $users,
		private readonly IFactory $l10n,
		private readonly BookingLinkChoices $choices,
	) {
	}//end __construct()

	/**
	 * The owner's time zone: their own setting, else the server's default, else UTC.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return DateTimeZone The zone.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function zone(string $owner): DateTimeZone {
		$name = (string)$this->config->getUserValue($owner, 'core', 'timezone', '');
		if ($name === '') {
			$name = $this->config->getSystemValueString('default_timezone', 'UTC');
		}

		try {
			return new DateTimeZone($name);
		} catch (Throwable) {
			return new DateTimeZone('UTC');
		}
	}//end zone()

	/**
	 * The name the owner shows to others: their display name, else their uid.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function displayName(string $owner): string {
		$name = trim((string)$this->users->getDisplayName($owner));
		if ($name === '') {
			return $owner;
		}

		return $name;
	}//end displayName()

	/**
	 * The owner's email address, or '' when their account has none.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function email(string $owner): string {
		return trim((string)$this->users->get($owner)?->getEMailAddress());
	}//end email()

	/**
	 * Pipelinq's translations in the owner's language.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return IL10N The translations.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function translations(string $owner): IL10N {
		return $this->l10n->get(AppIdentity::APP_ID, $this->l10n->getUserLanguage($this->users->get($owner)));
	}//end translations()

	/**
	 * What the owner lets the other person choose: length, window and way of meeting.
	 *
	 * @param string $owner The owner's uid.
	 *
	 * @return array{duration: int, window: string, how: string, dayStart: int, dayEnd: int, lastWeekday: int} The choices.
	 *
	 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-34.1
	 */
	public function choices(string $owner): array {
		return $this->choices->for(userId: $owner);
	}//end choices()
}//end class
