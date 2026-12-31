<?php

/**
 * Scenario test: the documented ICP and prospect scoring operations run.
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
 * @spec openspec/specs/prospect-discovery/spec.md#scenario-documented-operations-are-available-for-prospect-discovery-and-icp
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\IcpConfigReader;
use OCA\Pipelinq\Service\IcpConfigService;
use OCA\Pipelinq\Service\ProspectScoringService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The ICP configuration operations (getString, setString, getJsonArray, setJsonArray,
 * setBool and the settings built on them) run against one app config, and the
 * criteria they return score prospects.
 */
#[CoversClass(IcpConfigService::class)]
#[CoversClass(IcpConfigReader::class)]
#[CoversClass(ProspectScoringService::class)]
final class ProspectIcpDocumentedOperationsScenarioTest extends TestCase {

	/**
	 * Values stored in the in-memory app config, keyed by config key.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The ICP service over a real reader and the in-memory app config.
	 *
	 * @var IcpConfigService
	 */
	private IcpConfigService $service;

	/**
	 * Build the service over an app config that keeps what is written.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appConfig = $this->createStub(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->stored[$key] ?? $default
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);

		$this->service = new IcpConfigService(reader: new IcpConfigReader(appConfig: $appConfig));
	}//end setUp()

	/**
	 * Saved settings are read back, with the API key masked and kept for the lookup.
	 *
	 * @return void
	 */
	public function testSavedSettingsAreReadBack(): void {
		$this->assertFalse(condition: $this->service->isConfigured());

		$this->service->saveSettings(
			data: [
				'sbiCodes'              => ['6201', '6202'],
				'employeeCountMin'      => 10,
				'employeeCountMax'      => 100,
				'provinces'             => ['Noord-Holland'],
				'cities'                => ['Amsterdam'],
				'legalForms'            => ['BV'],
				'keywords'              => ['software'],
				'excludeInactive'       => false,
				'openCorporatesEnabled' => true,
				'kvkApiKey'             => 'kvk-secret',
			]
		);

		$this->assertTrue(condition: $this->service->isConfigured());
		$this->assertSame(
			expected: [
				'sbiCodes'              => ['6201', '6202'],
				'employeeCountMin'      => 10,
				'employeeCountMax'      => 100,
				'provinces'             => ['Noord-Holland'],
				'cities'                => ['Amsterdam'],
				'legalForms'            => ['BV'],
				'excludeInactive'       => false,
				'keywords'              => ['software'],
				'kvkApiKey'             => '***configured***',
				'openCorporatesEnabled' => true,
			],
			actual: $this->service->getSettings()
		);
		$this->assertSame(expected: 'kvk-secret', actual: $this->service->getKvkApiKey());

		// The masked value sent back by the settings form keeps the stored key.
		$this->service->saveSettings(data: ['kvkApiKey' => '***configured***']);
		$this->assertSame(expected: 'kvk-secret', actual: $this->service->getKvkApiKey());
	}//end testSavedSettingsAreReadBack()

	/**
	 * The hash follows the stored ICP and changes when it changes.
	 *
	 * @return void
	 */
	public function testTheHashFollowsTheStoredIcp(): void {
		$first = $this->service->saveSettings(data: ['sbiCodes' => ['6201']]);
		$this->assertSame(expected: $first, actual: $this->service->getIcpHash());
		$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f]{8}$/', string: $first);

		$second = $this->service->saveSettings(data: ['sbiCodes' => ['6201', '6202']]);
		$this->assertNotSame(expected: $first, actual: $second);
		$this->assertSame(expected: $second, actual: $this->service->getIcpHash());
	}//end testTheHashFollowsTheStoredIcp()

	/**
	 * The stored criteria score and rank prospects, best fit first.
	 *
	 * @return void
	 */
	public function testStoredCriteriaScoreAndRankProspects(): void {
		$this->service->saveSettings(
			data: [
				'sbiCodes'         => ['6201'],
				'employeeCountMin' => 10,
				'employeeCountMax' => 100,
				'provinces'        => ['Noord-Holland'],
				'legalForms'       => ['BV'],
				'excludeInactive'  => true,
			]
		);

		$criteria = $this->service->getCriteria();
		$this->assertSame(
			expected: [
				'sbiCodes'         => ['6201'],
				'employeeCountMin' => 10,
				'employeeCountMax' => 100,
				'provinces'        => ['Noord-Holland'],
				'legalForms'       => ['BV'],
				'excludeInactive'  => true,
			],
			actual: $criteria
		);

		$ranked = (new ProspectScoringService())->scoreAll(
			prospects: [
				[
					'name' => 'Low', 'sbiCode' => '4711', 'employeeCount' => 5,
					'address' => ['province' => 'Groningen'], 'legalForm' => 'Eenmanszaak', 'isActive' => true,
				],
				[
					'name' => 'High', 'sbiCode' => '6201', 'employeeCount' => 45,
					'address' => ['province' => 'Noord-Holland'], 'legalForm' => 'BV', 'isActive' => true,
				],
			],
			criteria: $criteria
		);

		$this->assertSame(expected: ['High', 'Low'], actual: array_column(array: $ranked, column_key: 'name'));
		$this->assertSame(expected: [100, 10], actual: array_column(array: $ranked, column_key: 'fitScore'));
	}//end testStoredCriteriaScoreAndRankProspects()
}//end class
