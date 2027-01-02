<?php

/**
 * Unit tests for the two social adapter lookups and their wiring.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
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
 * @spec openspec/specs/social-accounts/spec.md#requirement-a-network-with-no-filing-says-so-instead-of-failing-quietly
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Service\ContractBindings;
use OCA\Pipelinq\Service\Social\SocialAdapterLookupInterface;
use OCA\Pipelinq\Service\Social\SocialAdapterRegistry;
use OCA\Pipelinq\Service\Social\SocialReadinessLookupInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The registry answers both lookups, and the container hands it out for each.
 */
#[CoversClass(ContractBindings::class)]
class SocialAdapterLookupBindingTest extends TestCase {

	/**
	 * The registry is both lookups, and the readiness lookup includes the adapter lookup.
	 *
	 * @return void
	 */
	public function testTheRegistryImplementsBothLookups(): void {
		$this->assertTrue(is_subclass_of(SocialAdapterRegistry::class, SocialReadinessLookupInterface::class));
		$this->assertTrue(is_subclass_of(SocialReadinessLookupInterface::class, SocialAdapterLookupInterface::class));
	}//end testTheRegistryImplementsBothLookups()

	/**
	 * ContractBindings aliases each lookup to the registry.
	 *
	 * @return void
	 */
	public function testBothLookupsAreAliasedToTheRegistry(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(SocialAdapterRegistry::class, ($aliases[SocialAdapterLookupInterface::class] ?? null));
		$this->assertSame(SocialAdapterRegistry::class, ($aliases[SocialReadinessLookupInterface::class] ?? null));
	}//end testBothLookupsAreAliasedToTheRegistry()
}//end class
