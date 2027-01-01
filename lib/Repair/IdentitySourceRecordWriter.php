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
	 * How every sourceRecord this repair writes was linked to its master entity.
	 *
	 * @var array<string,string|float>
	 */
	private const LINKAGE = [
		'linkageMethod' => 'system-auto-merge',
		'linkageConfidence' => 1.0,
		'confidence' => 1.0,
	];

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
	 * @param IdentityPass $pass The collection and the kind of identity.
	 * @param IdentityLink $link The raw object (provenance rawAttributes) and its resolved contactsUid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function write(IdentityPass $pass, IdentityLink $link): void {
		$sourceRecordSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'sourceRecord_schema', '');
		if ($sourceRecordSchema === '') {
			// MDM source-record schema not configured; provenance is best-effort.
			return;
		}

		$records = new IdentityCollection(
			objectService: $pass->collection->objectService,
			register: $pass->collection->register,
			schema: $sourceRecordSchema
		);
		$this->saveQuietly(records: $records, record: $this->sourceRecordObject(entityType: $pass->kind->entityType, link: $link));
	}//end write()

	/**
	 * Save a sourceRecord; a failed save is logged, never thrown.
	 *
	 * @param IdentityCollection  $records The sourceRecord collection.
	 * @param array<string,mixed> $record  The sourceRecord object.
	 *
	 * @return void
	 */
	private function saveQuietly(IdentityCollection $records, array $record): void {
		try {
			$this->store->save(collection: $records, record: new IdentityRecord(object: $record));
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: sourceRecord provenance write failed',
				['nativeId' => $record['nativeId'], 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
		}
	}//end saveQuietly()

	/**
	 * The MDM sourceRecord for a resolved object.
	 *
	 * @param string       $entityType MDM entityType ('account'|'contact').
	 * @param IdentityLink $link       The raw object (provenance rawAttributes) and its resolved contactsUid.
	 *
	 * @return array<string, mixed> The sourceRecord object.
	 */
	private function sourceRecordObject(string $entityType, IdentityLink $link): array {
		$nativeId = (string)($link->object['id'] ?? $link->object['uuid'] ?? '');
		$raw = $link->object;
		unset($raw['@self']);
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		return [
			'sourceRecordId' => self::SOURCE_SYSTEM . ':' . $nativeId,
			'sourceSystem' => self::SOURCE_SYSTEM,
			'nativeId' => $nativeId,
			'entityType' => $entityType,
			'currentMasterEntity' => $link->contactsUid,
			'rawAttributes' => $raw,
			'mappedAttributes' => ['contactsUid' => $link->contactsUid],
			'firstSeen' => $now,
			'lastSeen' => $now,
			'lastChange' => $now,
		] + self::LINKAGE;
	}//end sourceRecordObject()
}//end class
