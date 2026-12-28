<?php

/**
 * Pipelinq IdentitySourceRecordWriter.
 *
 * Writes the MDM provenance record of a resolved identity.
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

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Writes one MDM sourceRecord (sourceSystem pipelinq-identity-unify) for a
 * resolved object, so the golden-record layer can collapse duplicate
 * identities. Provenance is best-effort: a failed write is logged, never thrown.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentitySourceRecordWriter {
	/**
	 * Source-system tag written on every MDM sourceRecord this repair creates.
	 *
	 * @var string
	 */
	public const SOURCE_SYSTEM = 'pipelinq-identity-unify';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig          $appConfig The app configuration (the sourceRecord schema).
	 * @param IdentityObjectStore $store     The object store the record is saved through.
	 * @param LoggerInterface     $logger    The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IdentityObjectStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the sourceRecord of a resolved object; nothing when no sourceRecord schema is configured.
	 *
	 * @param IdentityPass        $pass                The collection and the kind of identity.
	 * @param array<string,mixed> $object              The raw object (provenance rawAttributes).
	 * @param string              $currentMasterEntity The resolved contactsUid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function write(IdentityPass $pass, array $object, string $currentMasterEntity): void {
		$sourceRecordSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sourceRecord_schema', '');
		if ($sourceRecordSchema === '') {
			// MDM source-record schema not configured; provenance is best-effort.
			return;
		}

		$nativeId = (string)($object['id'] ?? $object['uuid'] ?? '');
		$record = $this->sourceRecordObject(
			entityType: $pass->kind->entityType,
			nativeId: $nativeId,
			currentMasterEntity: $currentMasterEntity,
			object: $object
		);
		$records = new IdentityCollection(
			objectService: $pass->collection->objectService,
			register: $pass->collection->register,
			schema: $sourceRecordSchema
		);

		try {
			$this->store->save(collection: $records, object: $record);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: sourceRecord provenance write failed',
				['nativeId' => $nativeId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}
	}//end write()

	/**
	 * The MDM sourceRecord for a resolved object.
	 *
	 * @param string              $entityType          MDM entityType ('account'|'contact').
	 * @param string              $nativeId            The pipelinq object id/uuid.
	 * @param string              $currentMasterEntity The resolved contactsUid.
	 * @param array<string,mixed> $object              The raw object (provenance rawAttributes).
	 *
	 * @return array<string, mixed> The sourceRecord object.
	 */
	private function sourceRecordObject(string $entityType, string $nativeId, string $currentMasterEntity, array $object): array {
		$raw = $object;
		unset($raw['@self']);
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return [
			'sourceRecordId' => self::SOURCE_SYSTEM . ':' . $nativeId,
			'sourceSystem' => self::SOURCE_SYSTEM,
			'nativeId' => $nativeId,
			'entityType' => $entityType,
			'currentMasterEntity' => $currentMasterEntity,
			'rawAttributes' => $raw,
			'mappedAttributes' => ['contactsUid' => $currentMasterEntity],
			'firstSeen' => $now,
			'lastSeen' => $now,
			'lastChange' => $now,
			'linkageMethod' => 'system-auto-merge',
			'linkageConfidence' => 1.0,
			'confidence' => 1.0,
		];
	}//end sourceRecordObject()
}//end class
