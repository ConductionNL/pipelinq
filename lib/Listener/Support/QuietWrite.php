<?php

/**
 * Pipelinq QuietWrite.
 *
 * Whether an OpenRegister object event comes from a write that tells nobody.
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
 *
 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Listener\Support;

use OCP\EventDispatcher\Event;

/**
 * Reads OpenRegister's `isQuiet()` off an object event.
 *
 * A resync or a backfill flow run declares `suppressEvents`, and OpenRegister
 * marks the events of its writes quiet. A listener that tells a person
 * something stays silent on such an event. Read by method, so an OpenRegister
 * without the flag reads as loud.
 *
 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
 */
final class QuietWrite {

	/**
	 * Whether the event's write declared that it tells nobody.
	 *
	 * @param Event $event The OpenRegister event.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/quiet-crm-resync/specs/crm-notifications/spec.md
	 */
	public function silences(Event $event): bool {
		return method_exists($event, 'isQuiet') === true && $event->isQuiet() === true;
	}//end silences()
}//end class
