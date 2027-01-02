<?php

/**
 * Pipelinq IdentityObjectStore.
 *
 * Reads and saves identity objects as the system user.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Repair\Support\SystemRunner;
use OCA\Pipelinq\Util\CastingPayloadToArray;
use Psr\Log\LoggerInterface;

/**
 * Reads and saves the objects of an identity collection through the
 * OpenRegister object service, as the system user.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityObjectStore {
	use CastingPayloadToArray;
	use SystemRunner;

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
	 * Read every object of a collection (setRegister->setSchema->findAll).
	 *
	 * A ticket-backed surface narrows the shared `ticket` schema with the
	 * `ticketType` discriminator so only its own subtype is read. A failed
	 * read is logged and reads as no objects.
	 *
	 * @param IdentityCollection $collection The collection to read.
	 * @param string|null        $ticketType The ticket subtype, or null for a plain schema.
	 *
	 * @return array<int,array<string,mixed>> The objects as plain arrays.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function readAll(IdentityCollection $collection, ?string $ticketType=null): array {
		$config = [];
		if ($ticketType !== null) {
			$config = ['filters' => ['ticketType' => $ticketType]];
		}

		try {
			$rows = $collection->objectService
				->setRegister($collection->register)
				->setSchema($collection->schema)
				->findAll($config);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to read objects',
				['schema' => $collection->schema, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return array_map(fn ($row): array => $this->toArray(object: $row), array_values(($rows ?? [])));
	}//end readAll()

	/**
	 * Save one object of a collection as the system user.
	 *
	 * @param IdentityCollection $collection The collection the object belongs to.
	 * @param IdentityRecord     $record     The object and the UUID to save it under.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the object service refuses the save; the caller decides how to report it.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function save(IdentityCollection $collection, IdentityRecord $record): void {
		$object  = $record->object;
		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $collection->register, schema: $collection->schema),
			uuid: $record->uuid
		);
		$this->execAsSystem(
			objectService: $collection->objectService,
			operation: static fn () => $collection->objectService
				->setRegister($collection->register)
				->setSchema($collection->schema)
				->saveObject(object: $object, options: $options)
		);
	}//end save()

	/**
	 * Save a pipelinq object back under its own id, without its `@self` block.
	 *
	 * @param IdentityCollection  $collection The collection to save into.
	 * @param array<string,mixed> $object     The object as read (its `id`, else `uuid`, is the UUID).
	 *
	 * @return void
	 *
	 * @throws \Throwable When the object service refuses the save; the caller decides how to report it.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function saveObject(IdentityCollection $collection, array $object): void {
		$uuid = (string)($object['id'] ?? $object['uuid'] ?? '');
		unset($object['@self']);
		$this->save(collection: $collection, record: new IdentityRecord(object: $object, uuid: $uuid));
	}//end saveObject()

	/**
	 * Save an object whose contactsUid was just resolved, keeping every other
	 * identity field in place as the mirror. A failed save is logged, never thrown.
	 *
	 * @param IdentityCollection  $collection The collection the object belongs to.
	 * @param array<string,mixed> $object     The object carrying its resolved contactsUid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function saveContactsUid(IdentityCollection $collection, array $object): void {
		$objectId = (string)($object['id'] ?? $object['uuid'] ?? '');

		try {
			$this->saveObject(collection: $collection, object: $object);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to persist contactsUid on object',
				['objectId' => $objectId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}
	}//end saveContactsUid()
}//end class
