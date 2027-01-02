<?php

/**
 * Pipelinq LocationSlotRequest.
 *
 * One question of the availability service: which slots a resource offers at
 * a location on a date for a service of a given duration.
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

/**
 * The resource, location, date and duration of a slot question.
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */
final class LocationSlotRequest {

	/**
	 * Constructor.
	 *
	 * @param string $resourceId      Resource UUID/slug.
	 * @param string $locationId      Location UUID/slug.
	 * @param string $date            ISO date `YYYY-MM-DD`.
	 * @param int    $durationMinutes Service duration in minutes.
	 */
	public function __construct(
		public readonly string $resourceId,
		public readonly string $locationId,
		public readonly string $date,
		public readonly int $durationMinutes,
	) {
	}//end __construct()
}//end class
