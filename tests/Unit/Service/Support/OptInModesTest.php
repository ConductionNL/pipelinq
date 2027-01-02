<?php

/**
 * Pipelinq OptInModes tests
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

use OCA\Pipelinq\Service\MailingListService;
use OCA\Pipelinq\Service\Support\OptInModes;
use PHPUnit\Framework\TestCase;

/**
 * The modes are stored on mailing lists, so their values must never drift from what the mailing list service exposes.
 *
 * @spec exclude Constants only, no functional requirement.
 */
class OptInModesTest extends TestCase {

	/**
	 * The stored mode names keep their values.
	 *
	 * @return void
	 */
	public function testModesKeepTheirStoredNames(): void {
		$this->assertSame('double', OptInModes::DOUBLE);
		$this->assertSame('soft', OptInModes::SOFT);
	}//end testModesKeepTheirStoredNames()

	/**
	 * The mailing list service still exposes the same values.
	 *
	 * @return void
	 */
	public function testMailingListServiceExposesTheSameValues(): void {
		$this->assertSame(OptInModes::DOUBLE, MailingListService::OPT_IN_DOUBLE);
		$this->assertSame(OptInModes::SOFT, MailingListService::OPT_IN_SOFT);
	}//end testMailingListServiceExposesTheSameValues()
}//end class
