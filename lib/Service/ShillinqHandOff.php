<?php

/**
 * Pipelinq ShillinqHandOff.
 *
 * What the Shillinq hand-off services share: the detected app as the on/off
 * switch, the CloudEvent delivery and the timestamp.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec exclude shared plumbing of the classes that extend it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Base of the services that hand an approved record to Shillinq as a CloudEvent.
 *
 * @spec exclude shared plumbing of the classes that extend it, no spec surface of its own.
 */
abstract class ShillinqHandOff {

	/**
	 * Constructor.
	 *
	 * @param IntegrationDetector $integrations Detects the Shillinq app on this server.
	 * @param ContainerInterface  $container    The DI container (OpenRegister WebhookService lookup).
	 * @param LoggerInterface     $logger       The logger.
	 */
	public function __construct(
		protected IntegrationDetector $integrations,
		protected ContainerInterface $container,
		protected LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether dispatch is enabled.
	 *
	 * True when the Shillinq app is installed on this server. Nobody types a
	 * webhook URL: the event travels internally through OpenRegister's
	 * WebhookService, so detecting Shillinq is all the configuration there is.
	 * Without Shillinq the listeners no-op silently.
	 *
	 * @return bool True when Shillinq is installed.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-shillinq-hand-offs-follow-the-detected-app
	 */
	public function shouldDispatch(): bool {
		return $this->integrations->shillinq()['installed'] === true;
	}//end shouldDispatch()

	/**
	 * Current UTC timestamp in ISO 8601 format.
	 *
	 * Public so listeners and controllers can stamp a synced-at field
	 * consistently without each coupling directly to the date-time classes.
	 *
	 * @return string The ISO 8601 timestamp.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md#requirement-approved-time-entries-are-emitted-to-shillinqs-time-intake
	 */
	public function now(): string {
		return $this->cloudEvents()->now();
	}//end now()

	/**
	 * The shared Shillinq CloudEvent delivery on this service's container and logger.
	 *
	 * @return ShillinqCloudEvents The delivery.
	 *
	 * @spec openspec/specs/time-approval-workflow/spec.md#requirement-approved-time-entries-are-emitted-to-shillinqs-time-intake
	 */
	protected function cloudEvents(): ShillinqCloudEvents {
		return new ShillinqCloudEvents(container: $this->container, logger: $this->logger);
	}//end cloudEvents()
}//end class
