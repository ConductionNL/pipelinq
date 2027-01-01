<?php

/**
 * Unit tests for BulkScopeResolver.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service\BulkJob;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Service\BulkJob\BulkScope;
use OCA\Pipelinq\Service\BulkJob\BulkScopeResolver;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-bulk-changes/spec.md#requirement-a-user-can-undo-their-own-bulk-change-req-cbe-002
 */
#[CoversClass(BulkScopeResolver::class)]
#[UsesClass(BulkScope::class)]
#[UsesClass(RegisterResolverService::class)]
#[UsesClass(ResolvesRegister::class)]
class BulkScopeResolverTest extends TestCase {
	/** @var IAppConfig&MockObject */
	private IAppConfig $appConfig;

	/**
	 * Mock the app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
	}

	/**
	 * Set the app config the resolver reads.
	 *
	 * @param array<string, string> $values The stored value per key.
	 *
	 * @return void
	 */
	private function configure(array $values): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $values[$key] ?? $default
		);
	}

	/**
	 * The scope carries the configured register and the client and contact schemas.
	 *
	 * @return void
	 */
	public function testTheScopeIsTheConfiguredRegisterWithTheClientAndContactSchemas(): void {
		$this->configure(['register' => '7', 'client_schema' => '11', 'contact_schema' => '12']);

		$scope = (new BulkScopeResolver(appConfig: $this->appConfig))->current();

		$this->assertSame('7', $scope->register);
		$this->assertSame(['11', '12'], $scope->schemas);
	}

	/**
	 * Nothing configured gives empty ids, never a guess.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterGivesAnEmptyScope(): void {
		$this->configure([]);

		$scope = (new BulkScopeResolver(appConfig: $this->appConfig))->current();

		$this->assertSame('', $scope->register);
		$this->assertSame(['', ''], $scope->schemas);
	}

	/**
	 * The register id is read from this app's own setting.
	 *
	 * @return void
	 */
	public function testTheRegisterIsReadFromTheAppSettingOfThisApp(): void {
		$seen = [];
		$this->appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$seen): string {
				$seen[] = [$app, $key];
				return '';
			}
		);

		(new BulkScopeResolver(appConfig: $this->appConfig))->current();

		$this->assertContains([AppIdentity::APP_ID, 'register'], $seen);
	}
}
