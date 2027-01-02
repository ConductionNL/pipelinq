<?php

/**
 * Pipelinq booking config keys
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

/**
 * The app-config keys and the system actor name that appointment collaborators share.
 *
 * Payment, deposit and email code needs these names but not the booking service itself,
 * so they live here and those classes no longer depend on the service for a string.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://pipelinq.nl
 *
 * @spec exclude Constants only, no functional requirement.
 */
final class BookingConfigKeys {

	/**
	 * App-config key for the Booking schema id/slug.
	 *
	 * @var string
	 */
	public const BOOKING_SCHEMA_KEY = 'booking_schema';

	/**
	 * App-config key for the Service schema id/slug.
	 *
	 * @var string
	 */
	public const SERVICE_SCHEMA_KEY = 'service_schema';

	/**
	 * App-config key for the customer schema id/slug.
	 *
	 * @var string
	 */
	public const CUSTOMER_SCHEMA_KEY = 'contact_schema';

	/**
	 * Sentinel used in `changedBy` when no user session is available (cron, CLI).
	 *
	 * @var string
	 */
	public const ACTOR_SYSTEM = 'system';
}//end class
