<?php

/**
 * Contract of the messaging contact reader
 *
 * Loads the contact or client a message or a subscription link is for,
 * through the per-object accessibility guard. Split from
 * MessagingServiceInterface so a caller that only looks a contact up does
 * not depend on the whole send surface.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Loads a contact by id, or null when it is not accessible.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface MessagingContactReaderInterface {

	/**
	 * Load a contact / client object by id (per-object accessibility guard).
	 *
	 * Returns null when OpenRegister is absent, the register is unconfigured,
	 * or the object does not exist — the caller treats null as "not accessible"
	 * and refuses before any adapter is invoked (no-admin-idor).
	 *
	 * @param string $contactId Contact or client UUID.
	 *
	 * @return array<string, mixed>|null The object, or null.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
	 */
	public function loadContact(string $contactId): ?array;
}//end interface
