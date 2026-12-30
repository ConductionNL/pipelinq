<?php

/**
 * Pipelinq ProviderCost.
 *
 * A realised cost to add to one provider's budget.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The tenant, provider and EUR amount of a cost the budget has to count.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
final class ProviderCost {
	/**
	 * Constructor.
	 *
	 * @param string $tenantId   Tenant id.
	 * @param string $providerId Provider UUID.
	 * @param float  $costEur    Realised cost in EUR.
	 */
	public function __construct(
		public readonly string $tenantId,
		public readonly string $providerId,
		public readonly float $costEur,
	) {
	}//end __construct()
}//end class
