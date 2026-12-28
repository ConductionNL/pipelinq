<?php

/**
 * Pipelinq BrpRequestClosureRetention.
 *
 * Starts the retention period of the BRP persons fetched for a request at the
 * moment that request closes.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\BrpClosureRetention;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sets `retentionTo` on the BRP persons of a closed request, and clears it when the request reopens.
 *
 * A request reaches its persons through the lookups done for it: each
 * `brpLookupVerzoek` names the request in `linkedRequest`, and each
 * `brpPersoon` names its lookup in `lookupRequestId`. BrpRetentionJob then
 * deletes the persons once that date has passed.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
 */
class BrpRequestClosureRetention {

	/**
	 * Register slug of the BRP schemas.
	 *
	 * @var string
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * Schema slug of a BRP lookup.
	 *
	 * @var string
	 */
	private const LOOKUP = 'brpLookupVerzoek';

	/**
	 * Schema slug of a fetched BRP person.
	 *
	 * @var string
	 */
	private const PERSON = 'brpPersoon';

	/**
	 * Days a BRP person is kept after its request closes when nothing is configured.
	 *
	 * @var int
	 */
	public const DEFAULT_DAYS = BrpClosureRetention::DEFAULT_DAYS;

	/**
	 * The retention date rule.
	 *
	 * @var BrpClosureRetention
	 */
	private readonly BrpClosureRetention $retention;

	/**
	 * Constructor.
	 *
	 * @param object          $objects OpenRegister's ObjectService.
	 * @param int             $days    Days to keep a person after its request closes; 0 or less uses the default.
	 * @param LoggerInterface $logger  PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly object $objects,
		int $days,
		private readonly LoggerInterface $logger,
	) {
		$this->retention = new BrpClosureRetention(days: $days);
	}//end __construct()

	/**
	 * Start the retention period of the persons fetched for a closed request.
	 *
	 * @param string $requestUuid The closed request.
	 * @param string $closedAt    When it closed.
	 *
	 * @return int The number of persons whose retention date was set.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
	 */
	public function apply(string $requestUuid, string $closedAt): int {
		if ($requestUuid === '') {
			return 0;
		}

		return $this->setRetention(requestUuid: $requestUuid, retentionTo: $this->retention->retentionTo(closedAt: $closedAt));
	}//end apply()

	/**
	 * Stop the retention clock of the persons fetched for a request that is open again.
	 *
	 * BrpRetentionJob never deletes a person without a retention date, and the next close sets a fresh one.
	 *
	 * @param string $requestUuid The reopened request.
	 *
	 * @return int The number of persons whose retention date was cleared.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008
	 */
	public function clear(string $requestUuid): int {
		if ($requestUuid === '') {
			return 0;
		}

		return $this->setRetention(requestUuid: $requestUuid, retentionTo: null);
	}//end clear()

	/**
	 * Set or clear `retentionTo` on every person of a request's lookups.
	 *
	 * @param string      $requestUuid The request.
	 * @param string|null $retentionTo The new date, or null to remove it.
	 *
	 * @return int The number of persons saved.
	 */
	private function setRetention(string $requestUuid, ?string $retentionTo): int {
		$updated = 0;
		$lookups = $this->rows(schema: self::LOOKUP, filter: ['linkedRequest' => $requestUuid]);
		foreach (array_keys($lookups) as $lookupUuid) {
			foreach ($this->rows(schema: self::PERSON, filter: ['lookupRequestId' => (string)$lookupUuid]) as $personUuid => $person) {
				unset($person['retentionTo']);
				if ($retentionTo !== null) {
					$person['retentionTo'] = $retentionTo;
				}

				$updated += (int)$this->save(uuid: (string)$personUuid, person: $person);
			}
		}

		return $updated;
	}//end setRetention()

	/**
	 * The rows of a schema that match the filter, keyed by uuid.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string,string> $filter One property and the value it must hold.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rows(string $schema, array $filter): array {
		$found = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
			filters: $filter,
			_rbac: false,
			_multitenancy: false
		);

		return $this->keyed(found: $found, filter: $filter);
	}//end rows()

	/**
	 * The found rows that really match the filter, as arrays keyed by uuid.
	 *
	 * @param mixed                $found  The search result.
	 * @param array<string,string> $filter The property and value each row must hold.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function keyed(mixed $found, array $filter): array {
		if (is_array($found) === false) {
			return [];
		}

		$rows = [];
		foreach ($found as $row) {
			$data = $this->asArray(row: $row);
			$uuid = (string)($data['@self']['id'] ?? $data['uuid'] ?? $data['id'] ?? '');
			if ($uuid !== '' && array_intersect_assoc($filter, $data) === $filter) {
				$rows[$uuid] = $data;
			}
		}

		return $rows;
	}//end keyed()

	/**
	 * A search row as an array.
	 *
	 * @param mixed $row An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function asArray(mixed $row): array {
		if ($row instanceof ObjectEntityInterface) {
			$data = $row->getObject();
			$data['@self'] = ['id' => (string)$row->getUuid()];
			return $data;
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end asArray()

	/**
	 * Save a person that carries its new retention date.
	 *
	 * @param string               $uuid   The person's uuid.
	 * @param array<string, mixed> $person The person, with its new retentionTo or without one.
	 *
	 * @return bool Whether it was saved.
	 */
	private function save(string $uuid, array $person): bool {
		unset($person['@self'], $person['id'], $person['uuid']);
		$target = new ObjectFindTarget(register: self::REGISTER, schema: self::PERSON);
		try {
			$this->objects->saveObject(object: $person, options: new ObjectSaveOptions(target: $target, uuid: $uuid));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: 'BRP retention: could not set the retention date of a person',
				context: ['person' => $uuid, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end save()
}//end class
