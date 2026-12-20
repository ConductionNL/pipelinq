<?php

/**
 * Pipelinq ClientFieldValues.
 *
 * Finds the clients that carry a value in a custom client field and empties
 * it on one of them, for the usage count and the purge after a field is
 * deleted (ClientCustomFieldService).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\ClientFields
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\ClientFields;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Util\SerialisedToArray;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The clients that carry a value in a custom field, and emptying it on one of them.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
class ClientFieldValues {
	use SerialisedToArray;

	/**
	 * How many clients a page reads.
	 *
	 * @var integer
	 */
	private const PAGE = 200;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The clients with a value in a field, page by page until no new client turns up.
	 *
	 * @param object $objects The ObjectService.
	 * @param string $key     The field's key.
	 *
	 * @return array<string, array<string, mixed>> By id.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function carriers(object $objects, string $key): array {
		$state  = ['key' => $key, 'seen' => [], 'found' => []];
		$offset = 0;
		do {
			$rows   = $this->page(objects: $objects, offset: $offset);
			$before = count($state['seen']);
			$state  = $this->takePage(rows: $rows, state: $state);
			$offset += self::PAGE;
			$more    = (count($state['seen']) > $before && count($rows) >= self::PAGE);
		} while ($more === true);

		return $state['found'];
	}//end carriers()

	/**
	 * One page of client rows.
	 *
	 * @param object $objects The ObjectService.
	 * @param int    $offset  The first row of the page.
	 *
	 * @return array<int, mixed>
	 */
	private function page(object $objects, int $offset): array {
		return $objects->findAll(
			config: [
				'limit'   => self::PAGE,
				'offset'  => $offset,
				'filters' => ['register' => ClientCustomFieldService::REGISTER, 'schema' => ClientCustomFieldService::SCHEMA],
			]
		);
	}//end page()

	/**
	 * Take in one page: every client not seen before is marked seen, and kept
	 * when it has a value in the field.
	 *
	 * @param array<int, mixed>                                $rows  The page.
	 * @param array{key: string, seen: array, found: array} $state The field's key, the ids seen and the clients found so far.
	 *
	 * @return array{key: string, seen: array<string, true>, found: array<string, array<string, mixed>>}
	 */
	private function takePage(array $rows, array $state): array {
		foreach ($rows as $row) {
			$payload = $this->toArray(value: $row);
			$id      = (string) ($payload['id'] ?? ($payload['@self']['id'] ?? ''));
			if ($id === '' || isset($state['seen'][$id]) === true) {
				continue;
			}

			$state['seen'][$id] = true;
			if ($this->hasValue(value: ($payload[$state['key']] ?? null)) === true) {
				$state['found'][$id] = $payload;
			}
		}

		return $state;
	}//end takePage()

	/**
	 * Whether a stored value counts as filled in.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function hasValue(mixed $value): bool {
		return $value !== null && $value !== '' && $value !== [];
	}//end hasValue()

	/**
	 * Empty the field on one client.
	 *
	 * @param object               $objects The ObjectService.
	 * @param array<string, mixed> $row     The client.
	 * @param string               $key     The field's key.
	 *
	 * @return bool Whether the client was written.
	 *
	 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function clearOne(object $objects, array $row, string $key): bool {
		$id = (string) ($row['id'] ?? ($row['@self']['id'] ?? ''));
		$row[$key] = null;
		try {
			$objects->saveObject(
				object: $row,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: ClientCustomFieldService::REGISTER, schema: ClientCustomFieldService::SCHEMA),
					uuid: $id
				)
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				'ClientCustomFieldService: a client kept a deleted field',
				['id' => $id, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end clearOne()
}//end class
