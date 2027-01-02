<?php

/**
 * Pipelinq BookingConfigKeys tests
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\BookingServiceInterface;
use OCA\Pipelinq\Service\BookingService;
use OCA\Pipelinq\Service\Support\BookingConfigKeys;
use PHPUnit\Framework\TestCase;

/**
 * The keys are stored app-config names, so their values must never drift from what the booking service exposes.
 *
 * @spec exclude Constants only, no functional requirement.
 */
class BookingConfigKeysTest extends TestCase {

	/**
	 * The stored app-config key names keep their values.
	 *
	 * @return void
	 */
	public function testKeysKeepTheirStoredNames(): void {
		$this->assertSame('booking_schema', BookingConfigKeys::BOOKING_SCHEMA_KEY);
		$this->assertSame('service_schema', BookingConfigKeys::SERVICE_SCHEMA_KEY);
		$this->assertSame('contact_schema', BookingConfigKeys::CUSTOMER_SCHEMA_KEY);
		$this->assertSame('system', BookingConfigKeys::ACTOR_SYSTEM);
	}//end testKeysKeepTheirStoredNames()

	/**
	 * The booking service and its interface still expose the same values.
	 *
	 * @return void
	 */
	public function testBookingServiceExposesTheSameValues(): void {
		$this->assertSame(BookingConfigKeys::BOOKING_SCHEMA_KEY, BookingServiceInterface::BOOKING_SCHEMA_KEY);
		$this->assertSame(BookingConfigKeys::SERVICE_SCHEMA_KEY, BookingService::SERVICE_SCHEMA_KEY);
		$this->assertSame(BookingConfigKeys::CUSTOMER_SCHEMA_KEY, BookingService::CUSTOMER_SCHEMA_KEY);
		$this->assertSame(BookingConfigKeys::ACTOR_SYSTEM, BookingService::ACTOR_SYSTEM);
	}//end testBookingServiceExposesTheSameValues()
}//end class
