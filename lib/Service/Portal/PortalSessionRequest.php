<?php

/**
 * Pipelinq PortalSessionRequest.
 *
 * What a new portal session is created for: the account, the client it comes from and its terms.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude the portal backend has no owning requirement; customer-portal specifies only the widget-mode origin allow-list
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

/**
 * A request to open a portal session.
 *
 * @spec exclude the portal backend has no owning requirement; customer-portal specifies only the widget-mode origin allow-list
 */
final class PortalSessionRequest {
	/**
	 * Constructor.
	 *
	 * @param string       $accountId  The account id.
	 * @param string       $tenantId   The tenant id.
	 * @param PortalClient $client     The hashed IP and user agent of the client.
	 * @param int          $ttlHours   Session TTL in hours.
	 * @param bool         $mfaPending Whether MFA still has to be satisfied (a half-open session).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $mfaPending is a half-open marker.
	 */
	public function __construct(
		public readonly string $accountId,
		public readonly string $tenantId,
		public readonly PortalClient $client,
		public readonly int $ttlHours = PortalSessionManager::DEFAULT_TTL_HOURS,
		public readonly bool $mfaPending = false,
	) {
	}//end __construct()
}//end class
