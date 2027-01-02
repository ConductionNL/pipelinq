<?php

/**
 * Pipelinq PortalAuditEvent.
 *
 * One portal audit event: who did what, in which tenant, with what outcome.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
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
 * @link https://pipelinq.nl
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

/**
 * An audit event to append to the portal audit trail.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
final class PortalAuditEvent {
	/**
	 * Constructor.
	 *
	 * @param string|null          $accountId The acting portal account id.
	 * @param string               $tenantId  The tenant id.
	 * @param string               $eventType The event type (e.g. login-success).
	 * @param string               $outcome   The outcome (success|denied|error|pending-verification).
	 * @param array<string, mixed> $details   Event-specific structured detail.
	 */
	public function __construct(
		public readonly ?string $accountId,
		public readonly string $tenantId,
		public readonly string $eventType,
		public readonly string $outcome,
		public readonly array $details=[],
	) {
	}//end __construct()
}//end class
