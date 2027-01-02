<?php

/**
 * Tells a listener that the write it observes is its own deferred work.
 *
 * @category Util
 * @package  OCA\Pipelinq\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Util;

use OCA\Pipelinq\Listener\DeferredWorkGuard;

/**
 * Lets a deferred listener ask whether its own background pass is writing the object, so it does not queue
 * another job for that write. The host class declares a `HANDLER_KEY` constant.
 *
 * @spec exclude shared plumbing of the listeners that use it, no spec surface of its own.
 */
trait ChecksOwnDeferredWrite {

	/**
	 * Whether this listener's deferred pass is running for the object.
	 *
	 * @param string $uuid The uuid of the object being written.
	 *
	 * @return bool True when the write comes from this listener's own deferred work.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DeferredWorkGuard is a process-scoped
	 *  re-entrancy guard: its `$inFlight` map MUST be shared across every listener
	 *  instance in the request, which is exactly what an injected per-instance
	 *  service cannot give. Static is the mechanism, not an accident.
	 */
	private function isOwnDeferredWriteRunning(string $uuid): bool {
		return DeferredWorkGuard::isRunning(key: DeferredWorkGuard::key(handler: static::HANDLER_KEY, uuid: $uuid));
	}//end isOwnDeferredWriteRunning()
}//end trait
