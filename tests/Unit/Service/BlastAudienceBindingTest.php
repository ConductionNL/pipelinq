<?php

/**
 * Unit tests for the blast audience contract and its wiring.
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
 * @spec openspec/specs/marketing-integrated-campaigns/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\BlastAudienceInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Service\BlastService;
use OCA\Pipelinq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The blast service is the audience, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class BlastAudienceBindingTest extends TestCase {

	/**
	 * The blast contract includes the audience, so the service implements both.
	 *
	 * @return void
	 */
	public function testTheBlastServiceIsTheAudience(): void {
		$this->assertTrue(is_subclass_of(BlastServiceInterface::class, BlastAudienceInterface::class));
		$this->assertTrue(is_subclass_of(BlastService::class, BlastAudienceInterface::class));
	}//end testTheBlastServiceIsTheAudience()

	/**
	 * ContractBindings aliases the audience to the blast service.
	 *
	 * @return void
	 */
	public function testTheAudienceIsAliasedToTheBlastService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(BlastService::class, ($aliases[BlastAudienceInterface::class] ?? null));
	}//end testTheAudienceIsAliasedToTheBlastService()
}//end class
