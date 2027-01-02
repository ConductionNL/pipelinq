<?php

/**
 * Unit tests for the portal tenant reader contract and its wiring.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/customer-portal/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\PortalTenantReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalTenantServiceInterface;
use OCA\Pipelinq\Service\Portal\PortalTenantService;
use OCA\Pipelinq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The portal tenant service is the tenant reader, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class PortalTenantReaderBindingTest extends TestCase {

	/**
	 * The tenant contract includes the tenant reader, so the service implements both.
	 *
	 * @return void
	 */
	public function testThePortalTenantServiceIsTheTenantReader(): void {
		$this->assertTrue(is_subclass_of(PortalTenantServiceInterface::class, PortalTenantReaderInterface::class));
		$this->assertTrue(is_subclass_of(PortalTenantService::class, PortalTenantReaderInterface::class));
	}//end testThePortalTenantServiceIsTheTenantReader()

	/**
	 * ContractBindings aliases the tenant reader to the portal tenant service.
	 *
	 * @return void
	 */
	public function testTheTenantReaderIsAliasedToThePortalTenantService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(PortalTenantService::class, ($aliases[PortalTenantReaderInterface::class] ?? null));
	}//end testTheTenantReaderIsAliasedToThePortalTenantService()
}//end class
