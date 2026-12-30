<?php

/**
 * SettingsService: the relationship types list.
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
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\DefaultPipelineService;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The list reads empty (the shipped types) by default, stores a list of
 * types and refuses a malformed one without changing the stored value.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Relationship\RelationshipTypes::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsValueGuard::class)]
class SettingsServiceRelationshipTypesTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $store = [];

	/**
	 * Service under test.
	 *
	 * @var SettingsService
	 */
	private SettingsService $service;

	/**
	 * Build the service over an in-memory app config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$this->service = new SettingsService(
			$appConfig,
			$this->createMock(IConfig::class),
			$this->createMock(SettingsLoadService::class),
			$this->createMock(DefaultPipelineService::class),
			$this->createMock(DefaultSkillService::class),
			$this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Without a stored value the list reads empty.
	 *
	 * @return void
	 */
	public function testTheListDefaultsToEmpty(): void {
		$this->assertSame('', $this->service->getSettings()['relationship_types']);
	}//end testTheListDefaultsToEmpty()

	/**
	 * A list of types is stored and read back.
	 *
	 * @return void
	 */
	public function testAListIsStored(): void {
		$list   = '[{"value":"buur","inverse":"buur","symmetric":true}]';
		$config = $this->service->updateSettings(['relationship_types' => $list]);

		$this->assertSame($list, $config['relationship_types']);
	}//end testAListIsStored()

	/**
	 * A malformed list is refused and the stored list stays as it was.
	 *
	 * @return void
	 */
	public function testAMalformedListIsRefused(): void {
		$this->store['relationship_types'] = '[{"value":"buur"}]';

		try {
			$this->service->updateSettings(['relationship_types' => '[{"label":"no value"}]']);
			$this->fail('a malformed list must be refused');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString('relationship types', $e->getMessage());
		}

		$this->assertSame('[{"value":"buur"}]', $this->store['relationship_types']);
	}//end testAMalformedListIsRefused()
}//end class
