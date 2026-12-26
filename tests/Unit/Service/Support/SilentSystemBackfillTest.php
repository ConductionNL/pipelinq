<?php

/**
 * Unit tests for the SilentSystemBackfill trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\SilentSystemBackfill;
use PHPUnit\Framework\TestCase;

/**
 * The trait runs a backfill as the system only when the silent path exists, and says why it did
 * not run otherwise.
 *
 * @spec exclude shared plumbing of the backfill steps, no spec surface of its own.
 */
final class SilentSystemBackfillTest extends TestCase {

	/**
	 * A host class using the trait.
	 *
	 * @param bool  $supported Whether the silent path is supported.
	 * @param mixed $result    What runAsSystem answers, or null to run the work itself.
	 *
	 * @return object The host, with `run()` and the recorded `$objectService->runs`.
	 */
	private function host(bool $supported, mixed $result=null): object {
		$silence = new class($supported) {
			public function __construct(private bool $supported) {
			}

			public function isSupported(): bool {
				return $this->supported;
			}
		};

		$objectService = new class($result) {
			public int $runs = 0;

			public function __construct(private mixed $result) {
			}

			public function runAsSystem(callable $work): mixed {
				$this->runs++;
				return ($this->result ?? $work());
			}
		};

		return new class($silence, $objectService) {
			use SilentSystemBackfill;

			public function __construct(public object $silence, public object $objectService) {
			}

			public function run(array $counts, callable $work): array {
				return $this->runSilentlyAsSystem($counts, $work);
			}
		};
	}//end host()

	/**
	 * With the silent path the work runs as the system and its counts are the answer.
	 *
	 * @return void
	 */
	public function testRunsTheWorkAsTheSystem(): void {
		$host = $this->host(supported: true);

		$answer = $host->run(['updated' => 0], static fn (): array => ['updated' => 4, 'status' => 'done']);

		$this->assertSame(['updated' => 4, 'status' => 'done'], $answer);
		$this->assertSame(1, $host->objectService->runs);
	}//end testRunsTheWorkAsTheSystem()

	/**
	 * Without the silent path nothing runs and the counts say so.
	 *
	 * @return void
	 */
	public function testWithoutTheSilentPathNothingRuns(): void {
		$host = $this->host(supported: false);
		$ran  = false;

		$answer = $host->run(['updated' => 0], static function () use (&$ran): array {
			$ran = true;
			return [];
		});

		$this->assertSame(['updated' => 0, 'status' => 'no-silent-path'], $answer);
		$this->assertFalse($ran);
		$this->assertSame(0, $host->objectService->runs);
	}//end testWithoutTheSilentPathNothingRuns()

	/**
	 * When the system scope does not run the work (no array back), the counts say the scope was inactive.
	 *
	 * @return void
	 */
	public function testInactiveScopeIsReported(): void {
		$host = $this->host(supported: true, result: false);

		$answer = $host->run(['updated' => 0], static fn (): array => ['updated' => 4]);

		$this->assertSame(['updated' => 0, 'status' => 'scope-inactive'], $answer);
	}//end testInactiveScopeIsReported()
}//end class
