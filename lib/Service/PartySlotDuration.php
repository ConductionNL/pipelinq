<?php

/**
 * Pipelinq PartySlotDuration.
 *
 * The length of an appointment slot for a party of one or more persons.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use InvalidArgumentException;

/**
 * Grows a service's duration with the number of persons and refuses a party that is too large.
 *
 * The duration is `durationMinutes + (persons - 1) * minutesPerExtraPerson`; the service's
 * buffers are added by the availability engine, not here.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class PartySlotDuration {

	/**
	 * The slot length in minutes for a party.
	 *
	 * @param int $durationMinutes     The service's duration for one person.
	 * @param int $persons             How many persons come (at least one).
	 * @param int $minutesPerExtraPerson Minutes added for every person after the first.
	 * @param int $maxPersons          The most persons one slot may hold; 0 or less means no limit.
	 *
	 * @return int The slot length in minutes.
	 *
	 * @throws InvalidArgumentException When persons is below one or above the maximum.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public static function minutes(int $durationMinutes, int $persons, int $minutesPerExtraPerson, int $maxPersons): int {
		if ($persons < 1) {
			throw new InvalidArgumentException(message: 'At least one person is needed for an appointment.');
		}

		if ($maxPersons > 0 && $persons > $maxPersons) {
			throw new InvalidArgumentException(message: 'An appointment holds at most '.$maxPersons.' persons.');
		}

		return ($durationMinutes + (($persons - 1) * max(0, $minutesPerExtraPerson)));
	}//end minutes()
}//end class
