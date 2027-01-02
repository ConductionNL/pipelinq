<?php

/**
 * Unit tests for CompetitorWatchSettings.
 *
 * @category  Test
 * @package   OCA\Pipelinq\Tests\Unit\Service\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchServiceInterface;
use OCA\Pipelinq\Service\Competitor\CompetitorWatchService;
use OCA\Pipelinq\Service\Support\CompetitorWatchSettings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
use PHPUnit\Framework\TestCase;

/**
 * The source key is a stored app-config name, so it and the batch size must never drift from what the watch contract exposes.
 *
 * @spec exclude Constants only, no functional requirement.
 */
class CompetitorWatchSettingsTest extends TestCase {

	/**
	 * The stored app-config key and the default batch size keep their values.
	 *
	 * @return void
	 */
	public function testSettingsKeepTheirValues(): void {
		$this->assertSame('competitor.egress_source', CompetitorWatchSettings::SOURCE_KEY);
		$this->assertSame(25, CompetitorWatchSettings::DEFAULT_LIMIT);
	}//end testSettingsKeepTheirValues()

	/**
	 * The watch contract and its service still expose the same values.
	 *
	 * @return void
	 */
	public function testTheWatchContractExposesTheSameValues(): void {
		$this->assertSame(CompetitorWatchSettings::SOURCE_KEY, CompetitorWatchServiceInterface::SOURCE_KEY);
		$this->assertSame(CompetitorWatchSettings::DEFAULT_LIMIT, CompetitorWatchServiceInterface::DEFAULT_LIMIT);
		$this->assertSame(CompetitorWatchSettings::SOURCE_KEY, CompetitorWatchService::SOURCE_KEY);
	}//end testTheWatchContractExposesTheSameValues()
}//end class
