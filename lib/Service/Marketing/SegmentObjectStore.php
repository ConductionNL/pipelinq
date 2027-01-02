<?php

/**
 * Pipelinq SegmentObjectStore
 *
 * @category  Service
 * @package   OCA\Pipelinq\Service\Marketing
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Persistence plumbing of SegmentService, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Util\PayloadToArray;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Saves and finds Segment objects through OpenRegister's ObjectService. Log
 * messages keep the `SegmentService.` prefix: they are SegmentService's own.
 *
 * @spec exclude Persistence plumbing of SegmentService, no spec surface of its own.
 */
class SegmentObjectStore {
	use PayloadToArray;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save a Segment payload, logging a failed save.
	 *
	 * @param array{0: string, 1: string, 2: object} $target  The register, schema and ObjectService.
	 * @param array<string, mixed>                   $payload Segment payload.
	 * @param string|null                            $id      Existing id when patching.
	 *
	 * @return array<string, mixed>|null Saved row or null on failure.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function save(array $target, array $payload, string|null $id): array|null {
		[$register, $schema, $objectService] = $target;
		try {
			$saved = $objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $id)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'SegmentService.saveSegmentObject: save failed',
				['exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->toArray(value: $saved);
	}//end save()

	/**
	 * Refuse a save that answered null, so a caller cannot report a write that did not happen.
	 *
	 * @param array<string, mixed>|null $saved What save() answered.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the save failed.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function requireSaved(array|null $saved): void {
		if ($saved === null) {
			throw new RuntimeException('Pipelinq: the refreshed segment size could not be persisted.');
		}
	}//end requireSaved()

	/**
	 * Find one Segment, logging a miss.
	 *
	 * @param array{0: string, 1: string, 2: object} $target    The register, schema and ObjectService.
	 * @param string                                 $segmentId The Segment UUID or slug.
	 *
	 * @return array<string, mixed>|null The Segment as an array or null.
	 *
	 * @spec openspec/specs/marketing-segmentation/spec.md#requirement-segments-are-live-not-frozen-lists
	 */
	public function find(array $target, string $segmentId): array|null {
		[$register, $schema, $objectService] = $target;
		try {
			$entity = $objectService->find(id: $segmentId, options: new ObjectFindOptions(register: $register, schema: $schema));
		} catch (Throwable $e) {
			$this->logger->info('SegmentService.loadSegment: not found', ['segmentId' => $segmentId, 'exception' => $e->getMessage()]);
			return null;
		}

		// OpenRegister's find() is documented to return null on a miss
		// rather than always throwing (ADR-084). Returning early here —
		// rather than letting a null fall through to toArray(), which
		// normalises it to `[]` — is what lets updateSegment()
		// (marketing-segments-ui-repair) tell "no such Segment" apart from
		// "an empty Segment row"; getSegmentById()
		// and show()'s 404 depend on the same distinction.
		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end find()
}//end class
