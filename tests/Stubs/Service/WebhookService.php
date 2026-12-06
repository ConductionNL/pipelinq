<?php

/**
 * Test stub for OpenRegister's WebhookService.
 *
 * Mirrors the dispatchEvent() surface the pipelinq ledger service consumes;
 * OpenRegister is not a test-time dependency. Resolved via the
 * `OCA\OpenRegister\ => tests/Stubs/` autoload-dev mapping.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\EventDispatcher\Event;

/**
 * Minimal WebhookService stub.
 */
class WebhookService {
	/**
	 * Dispatch a CloudEvent to registered webhook consumers (OpenRegister main's signature).
	 *
	 * @param string|Event|null $eventName The event name (an Event here is the published positional form).
	 * @param array<string, mixed>|string|null $payload The payload (the event name in the positional form).
	 * @param array<string, mixed>|null $positionalPayload The payload in the positional form.
	 * @param Event|null $_event The originating event; not read.
	 *
	 * @return void
	 */
	public function dispatchEvent(
		string|Event|null $eventName = null,
		array|string|null $payload = null,
		?array $positionalPayload = null,
		?Event $_event = null,
	): void {
	}//end dispatchEvent()
}//end class
