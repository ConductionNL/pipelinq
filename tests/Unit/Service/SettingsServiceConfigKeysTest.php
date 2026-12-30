<?php

/**
 * Unit tests for the admin settings keys that SettingsService persists in the app config.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\DefaultPipelineService;
use OCA\Pipelinq\Service\DefaultSkillService;
use OCA\Pipelinq\Service\SettingsLoadService;
use OCA\Pipelinq\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Saving the admin settings stores each register and schema key as a string under the pipelinq app id.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
#[UsesClass(\OCA\Pipelinq\Service\SettingsValueGuard::class)]
class SettingsServiceConfigKeysTest extends TestCase {
	/**
	 * The keys the admin-settings spec names as persisted through IAppConfig.
	 *
	 * @var array<int, string>
	 */
	private const SPEC_KEYS = [
		'register',
		'client_schema',
		'contact_schema',
		'lead_schema',
		'ticket_schema',
		'pipeline_schema',
		'product_schema',
		'productCategory_schema',
		'leadProduct_schema',
	];

	/**
	 * The writes made to the app config, in order.
	 *
	 * @var array<int, array{app: string, key: string, value: string}>
	 */
	private array $writes = [];

	/**
	 * A service over an app config that records what is written and reads it back.
	 *
	 * @return SettingsService The service.
	 */
	private function service(): SettingsService {
		$store = [];
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$store): string {
				return ($store[$app][$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$store): bool {
				$store[$app][$key] = $value;
				$this->writes[] = ['app' => $app, 'key' => $key, 'value' => $value];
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
	 * Every key the spec lists is written as a string under the pipelinq app id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-080-settings-persistence-mvp
	 */
	public function testEverySpecKeyIsPersistedUnderThePipelinqAppId(): void {
		$data = [];
		foreach (self::SPEC_KEYS as $index => $key) {
			$data[$key] = 'value-' . $index;
		}

		$this->service()->updateSettings(data: $data);

		$written = [];
		foreach ($this->writes as $write) {
			$this->assertSame(expected: 'pipelinq', actual: $write['app']);
			$written[$write['key']] = $write['value'];
		}

		foreach (self::SPEC_KEYS as $index => $key) {
			$this->assertSame(expected: 'value-' . $index, actual: ($written[$key] ?? null), message: $key);
		}
	}//end testEverySpecKeyIsPersistedUnderThePipelinqAppId()

	/**
	 * A numeric id is stored as a string, and the saved values come back from the same call.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-080-settings-persistence-mvp
	 */
	public function testANumericIdIsStoredAsAStringAndReadBack(): void {
		$result = $this->service()->updateSettings(data: ['register' => 42, 'client_schema' => 7]);

		$this->assertSame(expected: '42', actual: $result['register']);
		$this->assertSame(expected: '7', actual: $result['client_schema']);
	}//end testANumericIdIsStoredAsAStringAndReadBack()

	/**
	 * A key left out of the save is not written, so its stored value stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-080-settings-persistence-mvp
	 */
	public function testAKeyLeftOutOfTheSaveIsNotWritten(): void {
		$this->service()->updateSettings(data: ['lead_schema' => 'lead-1']);

		$keys = array_column(array: $this->writes, column_key: 'key');
		$this->assertContains(needle: 'lead_schema', haystack: $keys);
		$this->assertNotContains(needle: 'client_schema', haystack: $keys);
	}//end testAKeyLeftOutOfTheSaveIsNotWritten()
}//end class
