<?php

/**
 * Pipelinq DefersObjectWork.
 *
 * Hands one object's follow-up work to the deferred listener job.
 *
 * @category Util
 * @package  OCA\Pipelinq\Listener\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener\Support;

use Closure;
use OCA\Pipelinq\BackgroundJob\DeferredObjectListenerJob;
use Throwable;

/**
 * Defers the host's work on one object, deduplicated per object. The host
 * class provides a ListenerDeferralService `$deferral` property and a
 * `HANDLER_KEY` constant, and for deferSafely a LoggerInterface `$logger`.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait DefersObjectWork {

	/**
	 * Defer the host's work on the object with this UUID.
	 *
	 * @param string $uuid The object UUID.
	 *
	 * @return void
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function deferObjectWork(string $uuid): void {
		$this->deferEntry(entry: ['handler' => self::HANDLER_KEY, 'uuid' => $uuid]);
	}//end deferObjectWork()

	/**
	 * Defer the host's work for one entry, deduplicated on the entry's `uuid`.
	 *
	 * @param array<string, mixed> $entry The entry, with at least `uuid`.
	 *
	 * @return void
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function deferEntry(array $entry): void {
		$this->deferral->defer(
			jobClass: DeferredObjectListenerJob::class,
			entry: $entry,
			dedupeKey: self::HANDLER_KEY . '|' . $entry['uuid']
		);
	}//end deferEntry()

	/**
	 * Defer the entry the reader finds, if any. A failure is logged with the
	 * host's `$logger` and never reaches the save that dispatched the event.
	 *
	 * @param Closure $reader  Returns the entry, or null when there is no work.
	 * @param string  $failure The warning logged when reading or deferring fails.
	 *
	 * @return void
	 *
	 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
	 */
	private function deferSafely(Closure $reader, string $failure): void {
		try {
			$entry = $reader();
			if ($entry !== null) {
				$this->deferEntry(entry: $entry);
			}
		} catch (Throwable $e) {
			$this->logger->warning($failure, ['exception' => $e->getMessage()]);
		}
	}//end deferSafely()
}//end trait
