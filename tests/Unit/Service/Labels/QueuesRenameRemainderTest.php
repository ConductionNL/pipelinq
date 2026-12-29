<?php

/**
 * Tests for the QueuesRenameRemainder trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Labels
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Labels;

use OCA\Pipelinq\BackgroundJob\LabelRenameJob;
use OCA\Pipelinq\Service\Labels\QueuesRenameRemainder;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rename queues a background job only while items still carry the old name.
 */
#[CoversClass(QueuesRenameRemainder::class)]
class QueuesRenameRemainderTest extends TestCase {

	/**
	 * Items still carrying the old name get a job with the rename's arguments.
	 *
	 * @return void
	 */
	public function testAJobIsQueuedWhileItemsStillCarryTheOldName(): void {
		$jobs = $this->createMock(originalClassName: IJobList::class);
		$jobs->expects(matcher: $this->once())
			->method(constraint: 'add')
			->with(LabelRenameJob::class, ['from' => 'Hot', 'to' => 'Warm', 'userId' => 'admin']);

		$host = $this->host(jobs: $jobs, carries: true);

		$this->assertTrue(condition: $host->queue(from: 'Hot', to: 'Warm', userId: 'admin'));
		$this->assertSame(expected: 'Hot', actual: $host->asked);
	}//end testAJobIsQueuedWhileItemsStillCarryTheOldName()

	/**
	 * With nothing left to rewrite, no job is queued.
	 *
	 * @return void
	 */
	public function testNothingIsQueuedWhenNoItemCarriesTheOldName(): void {
		$jobs = $this->createMock(originalClassName: IJobList::class);
		$jobs->expects(matcher: $this->never())->method(constraint: 'add');

		$this->assertFalse(condition: $this->host(jobs: $jobs, carries: false)->queue(from: 'Hot', to: 'Warm', userId: 'admin'));
	}//end testNothingIsQueuedWhenNoItemCarriesTheOldName()

	/**
	 * An object that uses the trait over a fixed answer for "does anything carry the name".
	 *
	 * @param IJobList $jobs    The job list.
	 * @param bool     $carries Whether items still carry the old name.
	 *
	 * @return object
	 */
	private function host(IJobList $jobs, bool $carries): object {
		return new class ($jobs, $carries) {
			use QueuesRenameRemainder;

			/**
			 * The name the last check asked about.
			 *
			 * @var string
			 */
			public string $asked = '';

			/**
			 * Constructor.
			 *
			 * @param IJobList $jobList The job list.
			 * @param bool     $carries Whether items carry the old name.
			 */
			public function __construct(private IJobList $jobList, private bool $carries) {
			}

			/**
			 * Whether items still carry the name.
			 *
			 * @param object $objects The object service.
			 * @param string $name    The name.
			 *
			 * @return bool
			 */
			private function anyCarries(object $objects, string $name): bool {
				$this->asked = $name;
				return $this->carries;
			}

			/**
			 * Queue the remainder of a rename.
			 *
			 * @param string $from   The old name.
			 * @param string $to     The new name.
			 * @param string $userId The user.
			 *
			 * @return bool
			 */
			public function queue(string $from, string $to, string $userId): bool {
				return $this->queueRemainder(objects: new \stdClass(), from: $from, to: $to, userId: $userId);
			}
		};
	}//end host()
}//end class
