<?php

/**
 * Pipelinq ConnectorSourceRateLimit.
 *
 * Reads the per-second rate an OpenConnector source declares.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-throttle-respects-provider-rate-limits
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing\Transport;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Service\Support\CastSerialisedToArray;
use Throwable;

/**
 * The rate limit a `provider`-kind transport's OpenConnector source declares:
 * its limit spread over its window. Used only by MailTransportService.
 *
 * @spec openspec/specs/marketing-blast/spec.md#requirement-throttle-respects-provider-rate-limits
 */
final class ConnectorSourceRateLimit {
	use CastSerialisedToArray;

	/**
	 * Constructor.
	 *
	 * @param ConnectorSourceRegister $connectorRegister Which slug the source register answers to here.
	 */
	public function __construct(
		private readonly ConnectorSourceRegister $connectorRegister,
	) {
	}//end __construct()

	/**
	 * The per-second rate a source declares, or null when it is unset or cannot be read.
	 *
	 * @param object $objectService     The OpenRegister ObjectService.
	 * @param string $connectorSourceId The source id.
	 *
	 * @return int|null Rate limit (messages/second).
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-throttle-respects-provider-rate-limits
	 */
	public function perSecond(object $objectService, string $connectorSourceId): ?int {
		$source = $this->findConnectorSource(objectService: $objectService, connectorSourceId: $connectorSourceId);
		if ($source === null) {
			return null;
		}

		return $this->rateLimitOf(source: $this->toArray(value: $source));
	}//end perSecond()

	/**
	 * Find a connector source in the register the connector declares, or null.
	 *
	 * @param object $objectService     The OpenRegister ObjectService.
	 * @param string $connectorSourceId The source id.
	 *
	 * @return mixed The source entity, or null.
	 */
	private function findConnectorSource(object $objectService, string $connectorSourceId): mixed {
		// The register is asked for, never assumed. A null here means the sender
		// falls back to DEFAULT_RATE_LIMIT_PER_SECOND, which is exactly what an
		// unread source used to produce silently: reading with a slug this instance
		// does not carry returns no source and no declared limit, and a blast then
		// sends at 100/s against a provider that may allow far less.
		// ConnectorSourceRegister writes the warning that says so.
		$registerSlug = $this->connectorRegister->slugOrNull(
			operation: 'MailTransportService.readSourceRateLimit',
			sourceId: $connectorSourceId
		);
		if ($registerSlug === null) {
			return null;
		}

		try {
			return $objectService->find(
				id: $connectorSourceId,
				options: new ObjectFindOptions(register: $registerSlug, schema: ConnectorSourceRegister::SOURCE_SCHEMA)
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end findConnectorSource()


	/**
	 * The per-second rate a source declares: its limit spread over its window.
	 *
	 * A non-positive or unreadable window counts as one second, and the rate
	 * never drops below 1.
	 *
	 * @param array<string, mixed> $source The OpenConnector source.
	 *
	 * @return int|null Rate limit (messages/second), or null when no positive limit is declared.
	 */
	private function rateLimitOf(array $source): ?int {
		$limit = $this->wholeNumber(value: ($source['rateLimitLimit'] ?? null));
		if ($limit === null || $limit <= 0) {
			return null;
		}

		$window = $this->wholeNumber(value: ($source['rateLimitWindow'] ?? null));
		if ($window === null || $window <= 0) {
			$window = 1;
		}

		return max(1, (int)floor($limit / $window));
	}//end rateLimitOf()

	/**
	 * A numeric value as an integer.
	 *
	 * @param mixed $value The raw source value.
	 *
	 * @return int|null The integer, or null when the value is absent or not numeric.
	 */
	private function wholeNumber(mixed $value): ?int {
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end wholeNumber()
}//end class
