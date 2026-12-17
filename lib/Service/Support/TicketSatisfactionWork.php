<?php

/**
 * Pipelinq TicketSatisfactionWork.
 *
 * The deferred satisfaction-survey write of a closed ticket.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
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

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Override;
use Throwable;

/**
 * The deferred satisfaction-survey write of a closed ticket.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketSatisfactionWork {

	/**
	 * Write the rating as the ticket's `satisfaction` when it differs.
	 *
	 * @param array<string, mixed> $entry The deferred entry (uuid, rating).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-ticket-keeps-the-customers-rating-of-it
	 */
	#[Override]
	public function runDeferredWork(array $entry): void {
		$uuid     = (string)($entry['uuid'] ?? '');
		$rating   = ($entry['rating'] ?? null);
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'ticket_schema', '');
		$register = $this->appConfig->getValueString(AppIdentity::APP_ID, 'register', '');
		if ($uuid === '' || is_numeric($rating) === false || $schema === '' || $register === '') {
			return;
		}

		try {
			// Only a ticket is stamped: a response about another record finds nothing here.
			$ticket = $this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: $register, schema: $schema));
			if ($ticket === null) {
				return;
			}

			$data   = (array)$ticket->getObject();
			$rating = round((float)$rating, 1);
			if (is_numeric($data[self::FIELD] ?? null) === true && (float)$data[self::FIELD] === $rating) {
				return;
			}

			$data[self::FIELD] = $rating;
			$this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'TicketSatisfactionListener: the rating could not be written on the ticket',
				['uuid' => $uuid, 'exception' => $e->getMessage()]
			);
		}//end try
	}//end runDeferredWork()

	/**
	 * The deferral entry for a created survey response with a rating, or null.
	 *
	 * @param mixed $entity The created object entity.
	 *
	 * @return array<string, mixed>|null The entry (handler, uuid, rating).
	 */
	private function entryFor(mixed $entity): ?array {
		$responseSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'surveyResponse_schema', '');
		if ($responseSchema === '' || (string)$entity->getSchema() !== $responseSchema) {
			return null;
		}

		$response = (array)$entity->getObject();
		$record   = $response['linkedEntityId'] ?? null;
		$rating   = $response['averageRating'] ?? null;
		if (is_string($record) === false || trim($record) === '' || is_numeric($rating) === false) {
			return null;
		}

		if ((float)$rating < 1 || (float)$rating > 5) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid'    => trim($record),
			'rating'  => (float)$rating,
		];
	}//end entryFor()
}//end trait
