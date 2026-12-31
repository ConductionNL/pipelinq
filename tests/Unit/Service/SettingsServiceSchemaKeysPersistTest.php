<?php

/**
 * The admin's register and schema choices are persisted through IAppConfig under the app id (the retired request_schema is now ticket_schema).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\DefaultPipelineService;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\Quote\QuoteSettings;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsService;
use OCA\Pipelinq\Service\SettingsValueGuard;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/admin-settings/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(QuoteSettings::class)]
#[UsesClass(SettingsValueGuard::class)]
class SettingsServiceSchemaKeysPersistTest extends TestCase {

	/**
	 * The app config store, app id => key => value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $stored = [];

	/**
	 * A service over an in-memory app config.
	 *
	 * @return SettingsService The service.
	 */
	private function service(): SettingsService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$app][$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$app][$key] = $value;
				return true;
			}
		);

		return new SettingsService(
			appConfig: $appConfig,
			config: $this->createMock(originalClassName: IConfig::class),
			settingsLoadService: $this->createMock(originalClassName: SettingsLoadService::class),
			pipelineService: $this->createMock(originalClassName: DefaultPipelineService::class),
			skillService: $this->createMock(originalClassName: DefaultSkillService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * Saving the register and schema choices stores each one under the pipelinq app id.
	 *
	 * @return void
	 */
	public function testSavedRegisterAndSchemaKeysArePersistedUnderTheAppId(): void {
		$keys = [
			'register'               => '1',
			'client_schema'          => '2',
			'contact_schema'         => '3',
			'lead_schema'            => '4',
			'ticket_schema'          => '5',
			'pipeline_schema'        => '6',
			'product_schema'         => '7',
			'productCategory_schema' => '8',
			'leadProduct_schema'     => '9',
		];

		$result = $this->service()->updateSettings(data: $keys);

		foreach ($keys as $key => $value) {
			$this->assertSame($value, ($this->stored['pipelinq'][$key] ?? null), $key.' is stored under pipelinq');
		}

		$this->assertSame(['pipelinq'], array_keys($this->stored));
		$this->assertArrayHasKey('register', $result);
	}//end testSavedRegisterAndSchemaKeysArePersistedUnderTheAppId()

	/**
	 * A key the admin leaves out is not written, so an earlier choice survives a partial save.
	 *
	 * @return void
	 */
	public function testAKeyLeftOutOfTheSaveKeepsItsStoredValue(): void {
		$this->stored['pipelinq']['client_schema'] = '2';

		$this->service()->updateSettings(data: ['lead_schema' => '4']);

		$this->assertSame('2', $this->stored['pipelinq']['client_schema']);
		$this->assertSame('4', $this->stored['pipelinq']['lead_schema']);
	}//end testAKeyLeftOutOfTheSaveKeepsItsStoredValue()
}//end class
