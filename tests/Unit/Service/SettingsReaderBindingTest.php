<?php

/**
 * Unit tests for the settings reader contract and its wiring.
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
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Pipelinq\Kernel\Contracts\SettingsReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Pipelinq\Service\ContractBindings;
use OCA\Pipelinq\Service\SettingsService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The settings service is the settings reader, and the container hands it out for it.
 */
#[CoversClass(ContractBindings::class)]
class SettingsReaderBindingTest extends TestCase {

	/**
	 * The settings contract includes the reader, so the service implements both.
	 *
	 * @return void
	 */
	public function testTheSettingsServiceIsTheReader(): void {
		$this->assertTrue(is_subclass_of(SettingsServiceInterface::class, SettingsReaderInterface::class));
		$this->assertTrue(is_subclass_of(SettingsService::class, SettingsReaderInterface::class));
	}//end testTheSettingsServiceIsTheReader()

	/**
	 * ContractBindings aliases the reader to the settings service.
	 *
	 * @return void
	 */
	public function testTheReaderIsAliasedToTheSettingsService(): void {
		$aliases = [];
		$context = $this->createStub(IRegistrationContext::class);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$aliases): void {
				$aliases[$alias] = $target;
			}
		);

		(new ContractBindings())->register($context);

		$this->assertSame(SettingsService::class, ($aliases[SettingsReaderInterface::class] ?? null));
	}//end testTheReaderIsAliasedToTheSettingsService()
}//end class
