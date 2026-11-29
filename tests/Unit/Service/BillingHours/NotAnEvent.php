<?php

/**
 * A class with the event's constructor that is no event.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BillingHours
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BillingHours;

/**
 * A class with the event's constructor that is no event.
 */
final class NotAnEvent {

	/**
	 * Constructor.
	 *
	 * @param string               $sourceApp The asking app.
	 * @param array<string, mixed> $request   The booking.
	 */
	public function __construct(string $sourceApp, array $request) {
		unset($sourceApp, $request);
	}//end __construct()
}//end class
