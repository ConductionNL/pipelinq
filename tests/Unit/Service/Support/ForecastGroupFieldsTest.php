<?php

/**
 * Tests for the ForecastGroupFields table.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Kernel\Contracts\ForecastAccessPolicyInterface;
use OCA\Pipelinq\Kernel\Contracts\SnapshotGenerationServiceInterface;
use OCA\Pipelinq\Service\Support\ForecastGroupFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The manager group saves before the team groups, each under its own config key.
 */
#[CoversClass(ForecastGroupFields::class)]
class ForecastGroupFieldsTest extends TestCase {
	public function testTheFieldsSaveInOrderUnderTheirConfigKeys(): void {
		$this->assertSame(
			expected: [
				'manager_group' => ['type' => 'string', 'key' => ForecastAccessPolicyInterface::MANAGER_GROUP_KEY],
				'team_groups' => ['type' => 'string', 'key' => SnapshotGenerationServiceInterface::TEAMS_KEY],
			],
			actual: ForecastGroupFields::FIELDS
		);
	}
}//end class
