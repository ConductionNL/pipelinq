<?php

/**
 * Behavioural tests for the DefersObjectWork trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener\Support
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

namespace OCA\Pipelinq\Tests\Unit\Listener\Support;

use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use OCA\Pipelinq\Listener\Support\DefersObjectWork;
use OCA\Pipelinq\Tests\Unit\Listener\RecordingDeferralService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * One deferred job per object, keyed by the host's handler key.
 */
#[CoversClass(\OCA\Pipelinq\Listener\Support\DefersObjectWork::class)]
class DefersObjectWorkTest extends TestCase {

	/**
	 * @return void
	 */
	public function testDefersTheObjectUnderTheHostsHandlerKey(): void {
		$deferral = new RecordingDeferralService();
		$host = new class($deferral) {
			use DefersObjectWork;

			private const HANDLER_KEY = 'probe';

			/**
			 * @param RecordingDeferralService $deferral The deferral service.
			 */
			public function __construct(
				private RecordingDeferralService $deferral,
			) {
			}

			/**
			 * @param string $uuid The object UUID.
			 *
			 * @return void
			 */
			public function queue(string $uuid): void {
				$this->deferObjectWork(uuid: $uuid);
			}
		};

		$host->queue(uuid: 'o-1');

		self::assertSame([['handler' => 'probe', 'uuid' => 'o-1']], $deferral->entries);
		self::assertSame([DeferredObjectListenerJob::class], $deferral->jobClasses);
		self::assertSame(['probe|o-1'], $deferral->dedupeKeys);
	}//end testDefersTheObjectUnderTheHostsHandlerKey()

	/**
	 * A host that defers what a reader finds, logging with the given logger.
	 *
	 * @param RecordingDeferralService $deferral The deferral service.
	 * @param LoggerInterface          $logger   The logger.
	 *
	 * @return object The host, with queue(Closure $reader).
	 */
	private function safeHost(RecordingDeferralService $deferral, LoggerInterface $logger): object {
		return new class($deferral, $logger) {
			use DefersObjectWork;

			private const HANDLER_KEY = 'probe';

			/**
			 * @param RecordingDeferralService $deferral The deferral service.
			 * @param LoggerInterface          $logger   The logger.
			 */
			public function __construct(
				private RecordingDeferralService $deferral,
				private LoggerInterface $logger,
			) {
			}

			/**
			 * @param \Closure $reader The entry reader.
			 *
			 * @return void
			 */
			public function queue(\Closure $reader): void {
				$this->deferSafely(reader: $reader, failure: 'probe: not queued');
			}
		};
	}//end safeHost()

	/**
	 * The entry a reader finds is deferred as it is, keyed on its uuid.
	 *
	 * @return void
	 */
	public function testDefersTheEntryTheReaderFinds(): void {
		$deferral = new RecordingDeferralService();
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$this->safeHost($deferral, $logger)->queue(static fn (): array => ['handler' => 'probe', 'uuid' => 'o-2', 'at' => 'x']);

		self::assertSame([['handler' => 'probe', 'uuid' => 'o-2', 'at' => 'x']], $deferral->entries);
		self::assertSame([DeferredObjectListenerJob::class], $deferral->jobClasses);
		self::assertSame(['probe|o-2'], $deferral->dedupeKeys);
	}//end testDefersTheEntryTheReaderFinds()

	/**
	 * A reader that finds no work defers nothing.
	 *
	 * @return void
	 */
	public function testNoEntryDefersNothing(): void {
		$deferral = new RecordingDeferralService();
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$this->safeHost($deferral, $logger)->queue(static fn (): ?array => null);

		self::assertSame([], $deferral->entries);
	}//end testNoEntryDefersNothing()

	/**
	 * A reader that fails is logged with the host's message and never escapes.
	 *
	 * @return void
	 */
	public function testAFailingReaderIsLoggedAndSwallowed(): void {
		$deferral = new RecordingDeferralService();
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('probe: not queued', ['exception' => 'register down']);

		$this->safeHost($deferral, $logger)->queue(static function (): array {
			throw new RuntimeException('register down');
		});

		self::assertSame([], $deferral->entries);
	}//end testAFailingReaderIsLoggedAndSwallowed()
}//end class
