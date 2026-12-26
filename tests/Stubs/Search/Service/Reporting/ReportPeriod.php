<?php

/**
 * Test stub for OCA\OpenRegister\Search\Service\Reporting\ReportPeriod.
 *
 * Holds the two bounds, so a test can read the period a report was asked for.
 * A no-op when the real openregister app is present (class_exists guard).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Stubs\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

if (class_exists(ReportPeriod::class) === false) {
	/**
	 * Stub ReportPeriod, used only in standalone unit tests.
	 */
	final class ReportPeriod {
		/**
		 * Constructor.
		 *
		 * @param string $from The first day, inclusive.
		 * @param string $to The last day, inclusive.
		 */
		public function __construct(
			public readonly string $from,
			public readonly string $to,
		) {
		}//end __construct()
	}//end class
}//end if
