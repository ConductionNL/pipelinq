<?php

/**
 * Parity fixture for the search query report.
 *
 * Pins the figures the current report code gives for one fixture, so the
 * `search-queries` engine template can be proven to give the same figures
 * before the old code is removed. The fixture and its expected output live
 * in tests/fixtures/search-queries-parity-*.json; the engine half of the
 * parity test reads the same two files.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\SearchConsole
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/search-queries-report-template/specs/marketing-campaign-attribution/spec.md#requirement-search-queries-page-lists-top-queries
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\SearchConsole;

use OCA\Pipelinq\Service\SearchConsole\SearchQueryDailyReader;
use OCA\Pipelinq\Service\SearchConsole\SearchQueryReportService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The current report code against the parity fixture.
 */
class SearchQueriesParityTest extends TestCase {

	/**
	 * The fixture's input: window, limit and the imported rows.
	 *
	 * @return array{from: string, to: string, limit: int, rows: array<int, array<string, mixed>>}
	 */
	public static function input(): array {
		return self::read(name: 'input');
	}//end input()

	/**
	 * The figures the current code gives for the fixture.
	 *
	 * @return array{from: string, to: string, rows: array<int, array<string, mixed>>, totalQueries: int}
	 */
	public static function expected(): array {
		return self::read(name: 'expected');
	}//end expected()

	/**
	 * The report over the fixture equals the recorded figures.
	 *
	 * @return void
	 */
	public function testCurrentCodeGivesTheRecordedFigures(): void {
		$input = self::input();
		$objectService = new class ($input['rows']) {
			/** @param array<int, array<string, mixed>> $rows */
			public function __construct(private array $rows) {
			}//end __construct()

			/** @return array<int, array<string, mixed>> */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				return array_slice($this->rows, (int)($config['offset'] ?? 0), (int)($config['limit'] ?? count($this->rows)));
			}//end findAll()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$reader = new SearchQueryDailyReader($container, $appConfig, $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class));
		$service = new SearchQueryReportService($reader);

		$report = $service->topQueries(from: $input['from'], to: $input['to'], limit: $input['limit']);

		$this->assertEquals(self::expected(), $report);
	}//end testCurrentCodeGivesTheRecordedFigures()

	/**
	 * The fixture exercises the tie-breaks the template must keep: three
	 * queries share the top click count and are ordered by impressions, and
	 * the cut leaves queries out, so the count before the cut differs.
	 *
	 * @return void
	 */
	public function testFixtureCoversTiesAndTheCut(): void {
		$expected = self::expected();
		$clicks = array_column($expected['rows'], 'clicks');

		$this->assertSame([21, 21, 21], $clicks);
		$this->assertGreaterThan(count($expected['rows']), $expected['totalQueries']);
	}//end testFixtureCoversTiesAndTheCut()

	/**
	 * Read one fixture file.
	 *
	 * @param string $name `input` or `expected`.
	 *
	 * @return array<string, mixed>
	 */
	private static function read(string $name): array {
		$path = dirname(__DIR__, 3) . '/fixtures/search-queries-parity-' . $name . '.json';

		return json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}//end read()
}//end class
