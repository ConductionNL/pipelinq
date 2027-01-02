<?php

/**
 * Pipelinq DispatchesShillinqApproval.
 *
 * What the Shillinq hand-off services share: the dispatch guard, the CloudEvents envelope and the clock.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * Shared parts of an approval hand-off to Shillinq (time entries, expenses).
 *
 * The host class provides `IntegrationDetector $integrations`,
 * `ContainerInterface $container` and `LoggerInterface $logger`.
 *
 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
 */
trait DispatchesShillinqApproval {

	/**
	 * Whether Shillinq is installed, so an approval is dispatched.
	 *
	 * @return bool
	 *
	 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
	 */
	public function shouldDispatch(): bool {
		return $this->integrations->shillinq()['installed'] === true;
	}//end shouldDispatch()

	/**
	 * The current UTC time as an ISO 8601 string.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
	 */
	public function now(): string {
		return $this->cloudEvents()->now();
	}//end now()

	/**
	 * Dispatch an approval when Shillinq is installed; false when it is not or delivery fails.
	 *
	 * @param callable $payload A builder taking the ShillinqApproval and returning the CloudEvent.
	 * @param string   $handOff The hand-off name used in logs.
	 * @param string   $approvedBy The approver's user id.
	 * @param string   $approvedAt The ISO 8601 approval timestamp.
	 *
	 * @return bool True on successful dispatch.
	 *
	 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
	 */
	private function dispatchApproval(callable $payload, string $handOff, string $approvedBy, string $approvedAt): bool {
		if ($this->shouldDispatch() === false) {
			return false;
		}

		$approval = new ShillinqApproval(approvedBy: $approvedBy, approvedAt: $approvedAt);
		return $this->cloudEvents()->dispatch(cloudEvent: $payload($approval), handOff: $handOff);
	}//end dispatchApproval()

	/**
	 * The CloudEvents 1.0 envelope of an approval.
	 *
	 * @param string               $type     The event type.
	 * @param string               $source   The event source.
	 * @param string               $id       The subject id.
	 * @param ShillinqApproval     $approval Who approved it, and when.
	 * @param array<string, mixed> $data     The event data.
	 *
	 * @return array<string, mixed> The CloudEvent payload.
	 *
	 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
	 */
	private function approvalEnvelope(string $type, string $source, string $id, ShillinqApproval $approval, array $data): array {
		$time = $approval->approvedAt;
		if ($time === '') {
			$time = $this->now();
		}

		return [
			'specversion' => '1.0',
			'type' => $type,
			'source' => $source,
			'id' => $id,
			'time' => $time,
			'datacontenttype' => 'application/json',
			'data' => $data,
		];
	}//end approvalEnvelope()

	/**
	 * The CloudEvents sender over the host's container and logger.
	 *
	 * @return ShillinqCloudEvents
	 *
	 * @spec exclude shared plumbing of the services that use it, no spec surface of its own.
	 */
	private function cloudEvents(): ShillinqCloudEvents {
		return new ShillinqCloudEvents(container: $this->container, logger: $this->logger);
	}//end cloudEvents()
}//end trait
