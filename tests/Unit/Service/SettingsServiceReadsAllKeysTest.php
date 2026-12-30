<?php

/**
 * Unit test: the settings read returns every app config key the admin page needs.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * getSettings reads each schema and register key from the app config as a key-value map.
 *
 * The spec names `request_schema`; the unified ticket supertype retired that schema, so the
 * key is `ticket_schema` now. The other eight keys are as the spec lists them.
 *
 * @spec openspec/specs/openregister-integration/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\SettingsService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteSettings::class)]
class SettingsServiceReadsAllKeysTest extends TestCase {
	/**
	 * The nine keys of the spec scenario, with `ticket_schema` for the retired `request_schema`.
	 *
	 * @var array<int, string>
	 */
	private const KEYS = [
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
	 * A service over an app config holding the given stored values.
	 *
	 * @param array<string, string> $stored The stored values by key.
	 *
	 * @return SettingsService The service.
	 */
	private function service(array $stored): SettingsService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use ($stored): string {
				if ($app === 'pipelinq' && isset($stored[$key]) === true) {
					return $stored[$key];
				}

				return $default;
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
	 * Every stored key comes back under its own name with its stored value.
	 *
	 * @return void
	 */
	public function testEveryStoredKeyIsReturnedWithItsValue(): void {
		$stored = [];
		foreach (self::KEYS as $index => $key) {
			$stored[$key] = 'id-' . $index;
		}

		$settings = $this->service(stored: $stored)->getSettings();

		foreach (self::KEYS as $index => $key) {
			$this->assertSame(expected: 'id-' . $index, actual: ($settings[$key] ?? null), message: $key);
		}
	}//end testEveryStoredKeyIsReturnedWithItsValue()

	/**
	 * A key nobody stored comes back as an empty string, never missing or null.
	 *
	 * @return void
	 */
	public function testAMissingKeyDefaultsToAnEmptyString(): void {
		$settings = $this->service(stored: ['register' => '5'])->getSettings();

		$this->assertSame(expected: '5', actual: $settings['register']);
		foreach (self::KEYS as $key) {
			if ($key === 'register') {
				continue;
			}

			$this->assertSame(expected: '', actual: ($settings[$key] ?? null), message: $key);
		}
	}//end testAMissingKeyDefaultsToAnEmptyString()
}//end class
