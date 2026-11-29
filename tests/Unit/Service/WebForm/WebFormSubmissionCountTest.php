<?php

/**
 * Unit tests for WebFormSubmissionCount.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebForm
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebForm;

use DateTime;
use OCA\Pipelinq\Service\WebForm\WebFormSubmissionCount;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each form's submits are counted per calendar month, in lazy app config keys.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
 */
#[CoversClass(WebFormSubmissionCount::class)]
class WebFormSubmissionCountTest extends TestCase {

	/**
	 * The app config values, by key.
	 *
	 * @var array<string, string>
	 */
	public array $values = [];

	/**
	 * Whether every write asked for a lazy key.
	 *
	 * @var bool
	 */
	public bool $allLazy = true;

	/**
	 * The month the clock reads, as Y-m-d.
	 *
	 * @var string
	 */
	private string $today = '2026-11-29';

	/**
	 * The counter over an in-memory app config and this test's clock.
	 *
	 * @return WebFormSubmissionCount The counter.
	 */
	private function counter(): WebFormSubmissionCount {
		return new WebFormSubmissionCount(appConfig: self::configOver(test: $this), time: $this->clock());
	}//end counter()

	/**
	 * An app config mock that keeps string values in the test's `values`.
	 *
	 * @param WebFormSubmissionCountTest $test The test whose `values` hold the config.
	 *
	 * @return IAppConfig The config.
	 */
	public static function configOver(WebFormSubmissionCountTest $test): IAppConfig {
		$config = $test->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '', bool $lazy = false): string => ($test->values[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value, bool $lazy = false) use ($test): bool {
				$test->values[$key] = $value;
				$test->allLazy = ($test->allLazy && $lazy);
				return true;
			}
		);

		return $config;
	}//end configOver()

	/**
	 * A clock that reads this test's `today`.
	 *
	 * @return ITimeFactory The clock.
	 */
	private function clock(): ITimeFactory {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(fn (): DateTime => new DateTime($this->today));

		return $time;
	}//end clock()

	/**
	 * Three submits of one form read as three this month; another form keeps its own count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testSubmitsAreCountedPerForm(): void {
		$counter = $this->counter();
		$counter->record(formId: 'a1b2c3d4-0000-4000-8000-000000000001');
		$counter->record(formId: 'a1b2c3d4-0000-4000-8000-000000000001');
		$counter->record(formId: 'a1b2c3d4-0000-4000-8000-000000000001');
		$counter->record(formId: 'a1b2c3d4-0000-4000-8000-000000000002');

		$this->assertSame(expected: 3, actual: $counter->thisMonth(formId: 'a1b2c3d4-0000-4000-8000-000000000001'));
		$this->assertSame(expected: 1, actual: $counter->thisMonth(formId: 'a1b2c3d4-0000-4000-8000-000000000002'));
		$this->assertSame(expected: 0, actual: $counter->thisMonth(formId: 'a1b2c3d4-0000-4000-8000-000000000003'));
		$this->assertSame(
			expected: '202611:3',
			actual: $this->values[WebFormSubmissionCount::KEY_PREFIX . 'a1b2c3d4-0000-4000-8000-000000000001']
		);
		$this->assertTrue(condition: $this->allLazy, message: 'The tallies are lazy keys, not loaded on every request');
	}//end testSubmitsAreCountedPerForm()

	/**
	 * Last month's count is not this month's: the first submit of a new month starts at one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testANewMonthStartsAgain(): void {
		$counter = $this->counter();
		$counter->record(formId: 'form-1');
		$counter->record(formId: 'form-1');

		$this->today = '2026-12-01';
		$this->assertSame(expected: 0, actual: $counter->thisMonth(formId: 'form-1'));
		$counter->record(formId: 'form-1');
		$this->assertSame(expected: 1, actual: $counter->thisMonth(formId: 'form-1'));
	}//end testANewMonthStartsAgain()

	/**
	 * An id that cannot name an app config key is neither counted nor read; a garbled value reads as 0.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function testAnUnusableIdOrValueCountsNothing(): void {
		$counter = $this->counter();
		foreach (['', 'form/1', str_repeat('a', 41), 'form 1'] as $formId) {
			$counter->record(formId: $formId);
			$this->assertSame(expected: 0, actual: $counter->thisMonth(formId: $formId));
		}

		$this->assertSame(expected: [], actual: $this->values);

		$this->values[WebFormSubmissionCount::KEY_PREFIX . 'form-2'] = '202611:many';
		$this->assertSame(expected: 0, actual: $counter->thisMonth(formId: 'form-2'));
	}//end testAnUnusableIdOrValueCountsNothing()
}//end class
