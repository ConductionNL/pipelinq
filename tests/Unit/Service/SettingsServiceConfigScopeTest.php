<?php

/**
 * Unit tests for the app-scoped config accessors and the per-user settings of SettingsService.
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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Every read and write lands under the pipelinq app id; user settings are kept per user.
 *
 * The app config and the user config are in-memory stores keyed by app id, so
 * a write under the wrong app id is not found again by the read.
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
class SettingsServiceConfigScopeTest extends TestCase {
	/**
	 * The app config store, app id => key => value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $appValues = [];

	/**
	 * The user config store, user => app id => key => value.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private array $userValues = [];

	/**
	 * The app ids the app config was called with.
	 *
	 * @var array<int, string>
	 */
	private array $appIds = [];

	/**
	 * A service over the in-memory stores.
	 *
	 * @return SettingsService The service.
	 */
	private function service(): SettingsService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$this->appIds[] = $app;
				return ($this->appValues[$app][$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->appIds[] = $app;
				$this->appValues[$app][$key] = $value;
				return true;
			}
		);

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $appName, string $key, mixed $default = ''): string => (string)($this->userValues[$userId][$appName][$key] ?? $default)
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $appName, string $key, mixed $value): void {
				$this->userValues[$userId][$appName][$key] = (string)$value;
			}
		);

		return new SettingsService(
			appConfig: $appConfig,
			config: $config,
			settingsLoadService: $this->createMock(originalClassName: SettingsLoadService::class),
			pipelineService: $this->createMock(originalClassName: DefaultPipelineService::class),
			skillService: $this->createMock(originalClassName: DefaultSkillService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end service()

	/**
	 * A stored value is read back, from the pipelinq app id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#req-as-110-generic-typed-app-config-accessor-must-scope-every-readwrite-to-the-pipelinq-app_id
	 */
	public function testGetReturnsTheStoredValue(): void {
		$this->appValues['pipelinq']['register'] = '42';

		$this->assertSame(expected: '42', actual: $this->service()->getConfigValue(key: 'register'));
		$this->assertSame(expected: ['pipelinq'], actual: $this->appIds);
	}//end testGetReturnsTheStoredValue()

	/**
	 * An unset key answers the supplied default, or the empty string without one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#req-as-110-generic-typed-app-config-accessor-must-scope-every-readwrite-to-the-pipelinq-app_id
	 */
	public function testAnUnsetKeyAnswersTheDefault(): void {
		$service = $this->service();

		$this->assertSame(expected: 'fallback', actual: $service->getConfigValue(key: 'client_schema', default: 'fallback'));
		$this->assertSame(expected: '', actual: $service->getConfigValue(key: 'unknown_key'));
	}//end testAnUnsetKeyAnswersTheDefault()

	/**
	 * A set value is read back, and was written under the pipelinq app id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#req-as-110-generic-typed-app-config-accessor-must-scope-every-readwrite-to-the-pipelinq-app_id
	 */
	public function testSetPersistsUnderThePipelinqAppId(): void {
		$service = $this->service();
		$service->setConfigValue(key: 'lead_schema', value: 'lead-42');

		$this->assertSame(expected: ['pipelinq' => ['lead_schema' => 'lead-42']], actual: $this->appValues);
		$this->assertSame(expected: 'lead-42', actual: $service->getConfigValue(key: 'lead_schema'));
	}//end testSetPersistsUnderThePipelinqAppId()

	/**
	 * Another app's key of the same name keeps its value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#req-as-110-generic-typed-app-config-accessor-must-scope-every-readwrite-to-the-pipelinq-app_id
	 */
	public function testAnotherAppsKeyIsNotTouched(): void {
		$this->appValues['otherapp']['register'] = '77';

		$this->service()->setConfigValue(key: 'register', value: 'new-value');

		$this->assertSame(expected: 'new-value', actual: $this->appValues['pipelinq']['register']);
		$this->assertSame(expected: '77', actual: $this->appValues['otherapp']['register']);
	}//end testAnotherAppsKeyIsNotTouched()

	/**
	 * User A's switched-off assignments do not reach user B, who keeps the default.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-075-user-notification-preferences-mvp
	 */
	public function testUserSettingsAreKeptPerUser(): void {
		$service = $this->service();
		$service->updateUserSettings(userId: 'anna', data: ['notify_assignments' => false]);

		$this->assertFalse(condition: $service->getUserSettings(userId: 'anna')['notify_assignments']);
		$this->assertTrue(condition: $service->getUserSettings(userId: 'bram')['notify_assignments']);
	}//end testUserSettingsAreKeptPerUser()

	/**
	 * A user preference is written to and read from the user config under pipelinq.
	 *
	 * A fresh service over the same store stands in for a restart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-req-as-080-settings-persistence-mvp
	 */
	public function testUserSettingsLiveInTheUserConfig(): void {
		$this->service()->updateUserSettings(userId: 'anna', data: ['notify_notes' => false]);

		$this->assertSame(expected: 'false', actual: $this->userValues['anna']['pipelinq']['notify_notes']);
		$this->assertFalse(condition: $this->service()->getUserSettings(userId: 'anna')['notify_notes']);
	}//end testUserSettingsLiveInTheUserConfig()
}//end class
