<?php

/**
 * Pipelinq BrpClosureRetention.
 *
 * The date until which a BRP person may be kept once the request it was
 * fetched for is closed.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeZone;
use InvalidArgumentException;

/**
 * Counts the retention period of a BRP person from the closing of its request.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */
final class BrpClosureRetention {

	/**
	 * Days a BRP person is kept after its request closes when nothing is configured.
	 *
	 * @var int
	 */
	public const DEFAULT_DAYS = 7;

	/**
	 * Constructor.
	 *
	 * @param int $days Days to keep the person after the request closes; 0 or less uses the default.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly int $days = self::DEFAULT_DAYS,
	) {
	}//end __construct()

	/**
	 * The retention date for a request closed at the given moment.
	 *
	 * @param string $closedAt When the request closed, any date PHP reads; read as UTC without an offset.
	 *
	 * @return string The retention date as ATOM, in UTC.
	 *
	 * @throws InvalidArgumentException When the closing moment is empty or not a date.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
	 */
	public function retentionTo(string $closedAt): string {
		$utc = new DateTimeZone(timezone: 'UTC');
		$closed = false;
		if (trim($closedAt) !== '') {
			$closed = date_create_immutable(datetime: $closedAt, timezone: $utc);
		}

		if ($closed === false) {
			throw new InvalidArgumentException('A request closing moment must be a date.');
		}

		$days = self::DEFAULT_DAYS;
		if ($this->days > 0) {
			$days = $this->days;
		}

		return $closed->setTimezone($utc)->modify('+' . $days . ' days')->format(DATE_ATOM);
	}//end retentionTo()
}//end class
