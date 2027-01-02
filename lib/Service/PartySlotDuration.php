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
 * The duration is `durationMinutes + (persons - 1) * extraMinutes`; the service's
 * buffers are added by the availability engine, not here.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class PartySlotDuration {

	/**
	 * The slot length in minutes for a party.
	 *
	 * @param array<string, mixed> $service The service: `durationMinutes`, `minutesPerExtraPerson` and `maxPersons`.
	 * @param int                  $persons How many persons come (at least one).
	 *
	 * @return int The slot length in minutes.
	 *
	 * @throws InvalidArgumentException When persons is below one or above the maximum.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function minutes(array $service, int $persons): int {
		$maxPersons = (int)($service['maxPersons'] ?? 0);
		if ($persons < 1) {
			throw new InvalidArgumentException(message: 'At least one person is needed for an appointment.');
		}

		if ($maxPersons > 0 && $persons > $maxPersons) {
			throw new InvalidArgumentException(message: 'An appointment holds at most '.$maxPersons.' persons.');
		}

		$extra = max(0, (int)($service['minutesPerExtraPerson'] ?? 0));

		return ((int)($service['durationMinutes'] ?? 0) + (($persons - 1) * $extra));
	}//end minutes()
}//end class
