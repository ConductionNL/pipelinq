<?php

/**
 * Unit tests for the competitor watch runner contract and its wiring.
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
 * @spec openspec/specs/marketing-competitor-watches/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\CompetitorWatchServiceInterface;
use OCA\Pipelinq\Service\Competitor\CompetitorWatchService;
use OCA\Pipelinq\Service\ContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The competitor watch service is the watch runner, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class CompetitorWatchRunnerBindingTest extends TestCase {

	/**
	 * The watch contract includes the watch runner, so the service implements both.
	 *
	 * @return void
	 */
	public function testTheCompetitorWatchServiceIsTheWatchRunner(): void {
		$this->assertTrue(is_subclass_of(CompetitorWatchServiceInterface::class, CompetitorWatchRunnerInterface::class));
		$this->assertTrue(is_subclass_of(CompetitorWatchService::class, CompetitorWatchRunnerInterface::class));
	}//end testTheCompetitorWatchServiceIsTheWatchRunner()

	/**
	 * ContractBindings aliases the watch runner to the competitor watch service.
	 *
	 * @return void
	 */
	public function testTheWatchRunnerIsAliasedToTheCompetitorWatchService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(CompetitorWatchService::class, ($aliases[CompetitorWatchRunnerInterface::class] ?? null));
	}//end testTheWatchRunnerIsAliasedToTheCompetitorWatchService()
}//end class
