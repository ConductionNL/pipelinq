<?php

/**
 * Coverage tests for HolidayCalendarService: tenant-override parsing, a
 * calendar list naming only `none`, and a calendar whose file is missing.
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

use DateTimeImmutable;
use OCA\Pipelinq\Service\HolidayCalendarService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Branch coverage for HolidayCalendarService.
 */
#[CoversClass(\OCA\Pipelinq\Service\HolidayCalendarService::class)]
#[UsesClass(\OCA\Pipelinq\Service\CalendarYear::class)]
class HolidayCalendarServiceCoverageTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Build the service with a tenant-override JSON value.
	 *
	 * @param string $overrides The raw app-config value.
	 *
	 * @return HolidayCalendarService
	 */
	private function service(string $overrides): HolidayCalendarService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'sla_tenant_holiday_overrides' ? $overrides : $default)
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new HolidayCalendarService($appConfig, $this->logger);
	}

	public function testOverridesAreEmptyWhenUnset(): void {
		$this->assertSame([], $this->service('')->loadTenantOverrides());
	}

	public function testOverridesThatAreNotAnObjectAreIgnored(): void {
		$service = $this->service('"just a string"');
		$this->logger->expects($this->never())->method('warning');
		$this->assertSame([], $service->loadTenantOverrides());
	}

	public function testMalformedOverridesAreLoggedAndIgnored(): void {
		$service = $this->service('{not json');
		$this->logger->expects($this->once())->method('warning')->with(
			'HolidayCalendarService: tenant overrides JSON malformed, ignoring',
			$this->callback(static fn (array $ctx): bool => isset($ctx['error']) && $ctx['error'] !== '')
		);
		$this->assertSame([], $service->loadTenantOverrides());
	}

	public function testOverridesAreDecoded(): void {
		$json = '{"none":[{"date":"12-24"}]}';
		$this->assertSame(['none' => [['date' => '12-24']]], $this->service($json)->loadTenantOverrides());
	}

	public function testAListOfOnlyNoneUsesOverridesKeyedOnNoneButNotTheCatchAll(): void {
		$service = $this->service('{"none":[{"date":"12-24"}],"*":[{"date":"12-31"}],"all":[{"date":"12-30"}]}');

		$this->assertTrue($service->isHoliday('none, none', new DateTimeImmutable('2026-12-24')));
		$this->assertFalse($service->isHoliday('none, none', new DateTimeImmutable('2026-12-31')));
		$this->assertFalse($service->isHoliday('none, none', new DateTimeImmutable('2026-12-30')));
	}

	public function testAMissingCalendarFileFallsBackToEmptyAndWarns(): void {
		$service = $this->service('');
		$this->logger->expects($this->once())->method('warning')
			->with('HolidayCalendarService: calendar file not found, falling back to empty');

		$this->assertSame(['name' => 'xx-unknown', 'rules' => [], 'computed' => []], $service->loadCalendar('xx-unknown'));
		// Cached: the second load does not warn again.
		$this->assertSame(['name' => 'xx-unknown', 'rules' => [], 'computed' => []], $service->loadCalendar('xx-unknown'));
	}
}
