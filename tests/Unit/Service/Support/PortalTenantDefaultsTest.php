<?php

/**
 * Unit tests for PortalTenantDefaults.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Service\Portal\PortalTenantService;
use OCA\Pipelinq\Service\Support\PortalTenantDefaults;
use PHPUnit\Framework\TestCase;

/**
 * The default tenant id is stored on every tenant record, so it must never drift from what the tenant contract exposes.
 *
 * @spec exclude Constants only, no functional requirement.
 */
class PortalTenantDefaultsTest extends TestCase {

	/**
	 * The default tenant id keeps its stored value, and the contract and its service expose the same one.
	 *
	 * @return void
	 */
	public function testTheDefaultTenantKeepsItsValue(): void {
		$this->assertSame('default', PortalTenantDefaults::DEFAULT_TENANT);
		$this->assertSame(PortalTenantDefaults::DEFAULT_TENANT, PortalTenantServiceInterface::DEFAULT_TENANT);
		$this->assertSame(PortalTenantDefaults::DEFAULT_TENANT, PortalTenantService::DEFAULT_TENANT);
	}//end testTheDefaultTenantKeepsItsValue()
}//end class
