<?php

/**
 * Contract of the portal tenant reader
 *
 * What a portal page needs from a tenant: its configuration, its public
 * configuration and the guard for a feature switch. Split from
 * PortalTenantServiceInterface so the portal controllers do not depend on the
 * admin surface that saves and lists configurations.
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

use OCA\Pipelinq\Service\Portal\PortalException;

/**
 * Reads a portal tenant's configuration.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PortalTenantReaderInterface {

	/**
	 * Load a tenant's full config record, or null when it does not exist.
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<string, mixed>|null The config, or null.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function getConfig(string $tenantId): ?array;

	/**
	 * The client-safe public branding for a tenant (no admin/security fields).
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<string, mixed> The public config (defaults when unconfigured).
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function getPublicConfig(string $tenantId): array;

	/**
	 * Assert a feature is enabled or throw a 404 featureNotEnabled.
	 *
	 * @param string $tenantId The tenant id.
	 * @param string $feature The feature key.
	 *
	 * @return void
	 *
	 * @throws PortalException When the feature is disabled.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	public function requireFeature(string $tenantId, string $feature): void;
}//end interface
