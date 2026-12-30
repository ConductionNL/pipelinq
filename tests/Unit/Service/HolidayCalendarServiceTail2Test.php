<?php

/**
 * Tail tests for HolidayCalendarService: unreadable calendar files and rules
 * without a date.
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
 * A calendar file that cannot be parsed, or whose root is not an object,
 * falls back to an empty calendar with an error logged; a rule without a
 * date gives no holiday.
 *
 * The calendar files are fixtures written into the bundled directory under a
 * unique slug and removed after each test, since only a slug reaches a file.
 */
#[CoversClass(\OCA\Pipelinq\Service\HolidayCalendarService::class)]
#[UsesClass(\OCA\Pipelinq\Service\CalendarYear::class)]
class HolidayCalendarServiceTail2Test extends TestCase {

	/**
	 * The fixture files written.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Remove the fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}//end tearDown()

	/**
	 * Write a calendar fixture and return the calendar name that reaches it.
	 *
	 * @param string $content The file content.
	 *
	 * @return string The calendar name.
	 */
	private function calendar(string $content): string {
		// Only a slug reaches a calendar file (a name with ../ is refused), so the fixture
		// sits in the bundled directory under a unique name and is removed in tearDown().
		$name = 'pq-holiday-tail2-' . str_replace('.', '', uniqid('', true));
		$file = __DIR__ . '/../../../lib/Resources/holidays/nl/' . $name . '.json';
		file_put_contents($file, $content);
		$this->files[] = $file;

		return $name;
	}//end calendar()

	/**
	 * The service with no app config values.
	 *
	 * @return HolidayCalendarService
	 */
	private function service(): HolidayCalendarService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new HolidayCalendarService($appConfig, $this->logger);
	}//end service()

	/**
	 * Invalid JSON is logged as a parse failure and gives an empty calendar.
	 *
	 * @return void
	 */
	public function testInvalidJsonFallsBackToAnEmptyCalendar(): void {
		$service = $this->service();
		$name = $this->calendar('{"rules": [');
		$this->logger->expects($this->once())->method('error')->with(
			'HolidayCalendarService: failed to parse calendar JSON',
			$this->callback(static fn (array $ctx): bool => $ctx['calendar'] === $name && $ctx['error'] === 'Syntax error')
		);

		$this->assertSame(['name' => $name, 'rules' => [], 'computed' => []], $service->loadCalendar($name));
	}//end testInvalidJsonFallsBackToAnEmptyCalendar()

	/**
	 * A root that is not an object is refused the same way.
	 *
	 * @return void
	 */
	public function testANonObjectRootFallsBackToAnEmptyCalendar(): void {
		$service = $this->service();
		$name = $this->calendar('42');
		$this->logger->expects($this->once())->method('error')->with(
			'HolidayCalendarService: failed to parse calendar JSON',
			['calendar' => $name, 'error' => 'calendar root is not an object']
		);

		$this->assertSame(['name' => $name, 'rules' => [], 'computed' => []], $service->loadCalendar($name));
	}//end testANonObjectRootFallsBackToAnEmptyCalendar()

	/**
	 * A rule without a date is skipped; the dated rule next to it counts.
	 *
	 * @return void
	 */
	public function testARuleWithoutADateGivesNoHoliday(): void {
		$service = $this->service();
		$name = $this->calendar('{"rules": [{"name": "undated"}, {"name": "Kerst", "date": "12-25"}], "computed": []}');
		$this->logger->expects($this->never())->method('error');

		$this->assertTrue($service->isHoliday($name, new DateTimeImmutable('2026-12-25')));
		$this->assertFalse($service->isHoliday($name, new DateTimeImmutable('2026-12-24')));
	}//end testARuleWithoutADateGivesNoHoliday()
}//end class
