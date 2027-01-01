<?php

/**
 * Pipelinq ContractReportPriorityCap.
 *
 * The highest priority a client may report an outage at, read from the
 * client's running contracts (`highestReportPriority`). The portal files an
 * outage as `urgent`; a contract with a lighter promise lowers that ceiling.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Support\SerialisedCast;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Lowers an outage's priority to what the client's contract allows.
 *
 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
 */
class ContractReportPriorityCap {
	use SerialisedCast;

	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * The ticket priorities, lowest first.
	 *
	 * @var array<int, string>
	 */
	private const ORDER = ['low', 'normal', 'high', 'urgent'];

	/**
	 * Contract statuses that count as a running contract.
	 *
	 * @var array<int, string>
	 */
	private const RUNNING = ['active', 'expiring'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                       $appConfig        The app configuration.
	 * @param ContainerInterface               $container        The container, for OpenRegister.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The priority an outage of this client is filed at.
	 *
	 * The contract's cap applies only when every running contract of the client
	 * sets one (the highest of them wins); a client without a running contract,
	 * or with one that sets no cap, keeps the wanted priority.
	 *
	 * @param string $clientId The client's id.
	 * @param string $wanted   The priority the outage would get without a cap.
	 *
	 * @return string The wanted priority, or the contract's lower ceiling.
	 *
	 * @spec openspec/changes/portal-outage-priority/specs/portal-contribution/spec.md
	 */
	public function capped(string $clientId, string $wanted): string {
		$wantedRank = array_search($wanted, self::ORDER, true);
		if ($clientId === '' || $wantedRank === false) {
			return $wanted;
		}

		$ceiling = $this->ceilingOf(contracts: $this->runningContracts(clientId: $clientId));
		if ($ceiling === null) {
			return $wanted;
		}

		return self::ORDER[min($wantedRank, array_search($ceiling, self::ORDER, true))];
	}//end capped()

	/**
	 * The highest cap across the contracts, or null when there is no ceiling.
	 *
	 * @param array<int, array<string, mixed>> $contracts The running contracts.
	 *
	 * @return string|null The ceiling, or null when a contract sets none or there are no contracts.
	 */
	private function ceilingOf(array $contracts): ?string {
		if ($contracts === []) {
			return null;
		}

		$highest = -1;
		foreach ($contracts as $contract) {
			$rank = array_search((string)($contract['highestReportPriority'] ?? ''), self::ORDER, true);
			if ($rank === false) {
				return null;
			}

			$highest = max($highest, $rank);
		}

		return self::ORDER[$highest];
	}//end ceilingOf()

	/**
	 * Every contract of the client as OpenRegister returns it.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return array<int, mixed> The rows, empty when OpenRegister cannot be read.
	 */
	private function contractsOf(string $clientId): array {
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'contract_schema', 'salesContract');
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$filters = ['register' => $register, 'schema' => $schema, 'clientRef' => $clientId];
			return (array)$this->container->get(self::OBJECT_SERVICE)->findAll(config: ['filters' => $filters, 'limit' => 50]);
		} catch (Throwable) {
			return [];
		}
	}//end contractsOf()

	/**
	 * The client's running contracts.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return array<int, array<string, mixed>> The contracts, empty when OpenRegister cannot be read.
	 */
	private function runningContracts(string $clientId): array {
		$rows = array_map(fn (mixed $row): array => $this->asArray(object: $row), $this->contractsOf(clientId: $clientId));

		return array_values(array_filter($rows, static fn (array $row): bool => in_array(($row['status'] ?? ''), self::RUNNING, true) === true));
	}//end runningContracts()
}//end class
