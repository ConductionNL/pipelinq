<?php

/**
 * Behavioural tests for the SilentSystemBackfill trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ObjectEventSilence;
use OCA\Pipelinq\Service\Support\SilentSystemBackfill;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A backfill runs as the system only when a silent path exists, and says why it did not.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\SilentSystemBackfill::class)]
class SilentSystemBackfillTest extends TestCase {

	/**
	 * Run a backfill over a silence that is or is not supported and a system run that gives a result.
	 *
	 * @param bool  $supported Whether a silent path exists.
	 * @param mixed $result    What the system run gives.
	 * @param int   $asked     How many times the system run is expected to be asked.
	 *
	 * @return array<string, mixed>
	 */
	private function backfill(bool $supported, mixed $result, int $asked): array {
		$silence = $this->createMock(originalClassName: ObjectEventSilence::class);
		$silence->method('isSupported')->willReturn($supported);
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->expects($this->exactly(count: $asked))->method('runAsSystem')->willReturn($result);

		$host = new class($silence, $service) {
			use SilentSystemBackfill;

			/**
			 * A host over the given collaborators.
			 *
			 * @param ObjectEventSilence     $silence       Whether a write reaches no listener.
			 * @param ObjectServiceInterface $objectService The object service.
			 */
			public function __construct(
				private readonly ObjectEventSilence $silence,
				private readonly ObjectServiceInterface $objectService,
			) {
			}

			/**
			 * Run the backfill.
			 *
			 * @param array<string, mixed> $counts The counts so far.
			 *
			 * @return array<string, mixed>
			 */
			public function run(array $counts): array {
				return $this->runSilentlyAsSystem(counts: $counts, work: static fn (): array => []);
			}
		};

		return $host->run(counts: ['seen' => 2]);
	}//end backfill()

	/**
	 * Without a silent path nothing runs as the system and the status says so.
	 *
	 * @return void
	 */
	public function testWithoutASilentPathNothingRuns(): void {
		$out = $this->backfill(supported: false, result: ['seen' => 9], asked: 0);

		$this->assertSame(expected: ['seen' => 2, 'status' => 'no-silent-path'], actual: $out);
	}//end testWithoutASilentPathNothingRuns()

	/**
	 * A system run that gives no counts leaves the status scope-inactive.
	 *
	 * @return void
	 */
	public function testASystemRunWithoutCountsIsScopeInactive(): void {
		$out = $this->backfill(supported: true, result: null, asked: 1);

		$this->assertSame(expected: ['seen' => 2, 'status' => 'scope-inactive'], actual: $out);
	}//end testASystemRunWithoutCountsIsScopeInactive()

	/**
	 * A system run that gives counts hands them back as they are.
	 *
	 * @return void
	 */
	public function testASystemRunGivesItsCounts(): void {
		$out = $this->backfill(supported: true, result: ['seen' => 5, 'fixed' => 3], asked: 1);

		$this->assertSame(expected: ['seen' => 5, 'fixed' => 3], actual: $out);
	}//end testASystemRunGivesItsCounts()
}//end class
