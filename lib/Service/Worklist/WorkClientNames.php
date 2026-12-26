<?php

/**
 * Pipelinq WorkClientNames.
 *
 * Names the client of each work item on My work, reading every client of
 * the list in one OpenRegister query.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Worklist
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Worklist;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Adds `clientName` to work items.
 *
 * The clients are read in ONE query by their ids (ADR-124: an API answers
 * within 100 ms; one read per client made My work's worklist calls 120 ms
 * and more on the reference stack). Every work record's `client` points at
 * the client schema (`$ref: client`), so a client that query does not return
 * does not exist or may not be read, and gets '' as a lookup by id gave it.
 * Only when the query cannot run is each client read on its own.
 *
 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
 */
class WorkClientNames {
	use PayloadToArray;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param IAppConfig             $appConfig     Where the register and client schema are set.
	 * @param LoggerInterface        $logger        Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Each item with the name of its client (`clientName`); '' when the item
	 * has none or the client cannot be read.
	 *
	 * @param array<int, array<string, mixed>> $items The items, each with its `record`.
	 *
	 * @return array<int, array<string, mixed>> The items with names.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	public function named(array $items): array {
		$clientIds = $this->clientIdsOf(items: $items);
		$names     = ($this->namesInOneQuery(clientIds: $clientIds) ?? $this->namesOneByOne(clientIds: $clientIds));
		foreach ($items as $index => $item) {
			$items[$index]['clientName'] = ($names[$this->clientIdOf(record: $item['record'])] ?? '');
		}

		return $items;
	}//end named()

	/**
	 * The distinct client ids the items point at.
	 *
	 * @param array<int, array<string, mixed>> $items The items, each with its `record`.
	 *
	 * @return array<int, string> The client ids.
	 */
	private function clientIdsOf(array $items): array {
		$clientIds = [];
		foreach ($items as $item) {
			$clientIds[$this->clientIdOf(record: $item['record'])] = true;
		}

		unset($clientIds['']);

		return array_map('strval', array_keys($clientIds));
	}//end clientIdsOf()

	/**
	 * The names of the given clients, each read on its own (when the one query cannot run).
	 *
	 * @param array<int, string> $clientIds The client ids.
	 *
	 * @return array<string, string> The names by client id.
	 */
	private function namesOneByOne(array $clientIds): array {
		$names = [];
		foreach ($clientIds as $clientId) {
			$names[$clientId] = $this->nameOf(clientId: $clientId);
		}

		return $names;
	}//end namesOneByOne()

	/**
	 * The client id a work record points at, '' when it has none.
	 *
	 * @param array<string, mixed> $record The lead, ticket or task.
	 *
	 * @return string The client id.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	private function clientIdOf(array $record): string {
		$clientId = ($record['client'] ?? ($record['clientId'] ?? ''));
		if (is_scalar($clientId) === false) {
			return '';
		}

		return (string)$clientId;
	}//end clientIdOf()

	/**
	 * The names of the given clients, read in one query, keyed by the id
	 * each item names (the uuid, or the id when the row has no uuid).
	 * Clients the query does not return are left out. Null when the query
	 * cannot run (no client schema configured, or OpenRegister fails): the
	 * caller then reads each client on its own.
	 *
	 * @param array<int, string> $clientIds The client ids.
	 *
	 * @return array<string, string>|null The names by client id, or null.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	private function namesInOneQuery(array $clientIds): ?array {
		if ($clientIds === []) {
			return [];
		}

		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if ($register === '' || $schema === '') {
			return null;
		}

		$results = $this->readClients(filters: ['register' => $register, 'schema' => $schema], clientIds: $clientIds);
		if ($results === null) {
			return null;
		}

		return $this->namesByWantedId(results: $results, clientIds: $clientIds);
	}//end namesInOneQuery()

	/**
	 * One batched read of the given clients, or null (after logging) when it fails.
	 *
	 * @param array<string, string> $filters   The register and schema filters.
	 * @param array<int, string>    $clientIds The client ids to read.
	 *
	 * @return iterable<mixed>|null The raw results, or null when the read failed.
	 */
	private function readClients(array $filters, array $clientIds): ?iterable {
		try {
			return $this->objectService->findAll(
				config: [
					'filters' => $filters,
					'ids'     => $clientIds,
					'limit'   => count($clientIds),
				]
			);
		} catch (\Throwable $e) {
			$this->logger->info(
				message: '[WorkClientNames] batched client read failed, reading each client',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end readClients()

	/**
	 * The names of the read clients, by each of their ids that was asked for.
	 *
	 * @param iterable<mixed>    $results   The clients read.
	 * @param array<int, string> $clientIds The client ids asked for.
	 *
	 * @return array<string, string> The names by client id.
	 */
	private function namesByWantedId(iterable $results, array $clientIds): array {
		$wanted = array_flip($clientIds);
		$names  = [];
		foreach ($results as $result) {
			$client = $this->toArray(value: $result);
			$name   = (string)($client['name'] ?? ($client['title'] ?? ''));
			foreach (array_keys(array_intersect_key(self::idsOf(client: $client), $wanted)) as $key) {
				$names[(string)$key] = $name;
			}
		}

		return $names;
	}//end namesByWantedId()

	/**
	 * Every id a client can be known by (uuid, id, @self.id), as array keys.
	 *
	 * @param array<string, mixed> $client The client.
	 *
	 * @return array<string, true> The ids.
	 */
	private static function idsOf(array $client): array {
		$ids = [];
		foreach ([($client['uuid'] ?? null), ($client['id'] ?? null), ($client['@self']['id'] ?? null)] as $key) {
			if (is_scalar($key) === true) {
				$ids[(string)$key] = true;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * One client's name, or '' when it cannot be read.
	 *
	 * @param string $clientId The client's id.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/my-work/spec.md#requirement-my-work-lists-all-my-items-in-one-list
	 */
	private function nameOf(string $clientId): string {
		try {
			$client = $this->toArray(value: $this->objectService->find($clientId));
		} catch (\Throwable $e) {
			return '';
		}

		return (string)($client['name'] ?? ($client['title'] ?? ''));
	}//end nameOf()
}//end class
