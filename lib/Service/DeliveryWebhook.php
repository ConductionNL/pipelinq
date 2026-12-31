<?php

/**
 * Pipelinq DeliveryWebhook.
 *
 * A verified provider webhook that may report a delivery.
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
 * The body of a webhook, the provider it arrived on and the vendor and channel of that provider.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
final class DeliveryWebhook {
	/**
	 * Constructor.
	 *
	 * @param string       $rawBody    The webhook body (JSON or form-encoded).
	 * @param string       $providerId channelProvider UUID the webhook arrived on.
	 * @param MessageRoute $route      The vendor and channel of that provider.
	 */
	public function __construct(
		public readonly string $rawBody,
		public readonly string $providerId,
		public readonly MessageRoute $route,
	) {
	}//end __construct()
}//end class
