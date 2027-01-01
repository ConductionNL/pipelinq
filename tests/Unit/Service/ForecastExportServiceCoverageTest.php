<?php

/**
 * Coverage tests for ForecastExportService::toCsv().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ForecastExportService;
use OCA\Pipelinq\Service\ForecastService;
use OCA\Pipelinq\Service\ReportingService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Pipelinq\Service\ForecastExportService::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class ForecastExportServiceCoverageTest extends TestCase {
	public function testToCsvFlattensSnapshotsInHeaderOrderWithDefaults(): void {
		$reporting = $this->createMock(ReportingService::class);
		$reporting->expects($this->once())->method('generateCsv')
			->with(
				['as_of_date', 'owner_id', 'level', 'commit', 'best_case', 'pipeline', 'closed_won', 'quota'],
				[
					['2026-10-01', 'alice', 'rep', '100', '200.5', '300', '50', '1000'],
					['', '', '', '0', '0', '0', '0', ''],
				]
			)
			->willReturn('CSV');
		$service = new ForecastExportService(
			$this->createMock(IAppConfig::class),
			$this->createMock(ForecastService::class),
			$reporting,
			$this->createMock(LoggerInterface::class),
			$this->createMock(ObjectServiceInterface::class),
		);
		$csv = $service->toCsv([
			['as_of_date' => '2026-10-01', 'owner_id' => 'alice', 'level' => 'rep', 'commit' => 100, 'best_case' => 200.5, 'pipeline' => 300, 'closed_won' => 50, 'quota' => 1000],
			[],
		]);
		$this->assertSame('CSV', $csv);
	}
}//end class
