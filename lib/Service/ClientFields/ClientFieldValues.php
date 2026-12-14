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
		$found = [];
		$seen = [];
		$offset = 0;
		do {
			$rows = $objects->findAll(
				config: [
					'limit'   => self::PAGE,
					'offset'  => $offset,
					'filters' => ['register' => ClientCustomFieldService::REGISTER, 'schema' => ClientCustomFieldService::SCHEMA],
				]
			);
			$fresh = 0;
			foreach ($rows as $row) {
				$payload = $this->toArray(value: $row);
				$id = (string) ($payload['id'] ?? ($payload['@self']['id'] ?? ''));
				if ($id === '' || isset($seen[$id]) === true) {
					continue;
				}

				$seen[$id] = true;
				$fresh++;
				if ($this->hasValue(value: ($payload[$key] ?? null)) === true) {
					$found[$id] = $payload;
				}
			}

			$offset += self::PAGE;
			$full = (count($rows) >= self::PAGE);
		} while ($fresh > 0 && $full === true);

		return $found;
	}//end carriers()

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
