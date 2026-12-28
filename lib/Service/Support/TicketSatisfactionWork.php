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

use OCA\Pipelinq\Kernel\AppIdentity;
use Override;

/**
 * The deferred satisfaction-survey write of a closed ticket.
 *
 * The host class provides a `$registerResolver` property that finds the configured register.
 *
 * @property-read \OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface $registerResolver
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketSatisfactionWork {
	use StampsTicketOnce;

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
		$register = $this->registerResolver->resolve();
		if ($uuid === '' || is_numeric($rating) === false || $schema === '' || $register === '') {
			return;
		}

		// Only a ticket is stamped: a response about another record finds nothing here.
		$failure = 'TicketSatisfactionListener: the rating could not be written on the ticket';
		$this->stampTicket(target: ['uuid' => $uuid, 'register' => $register, 'schema' => $schema, 'failure' => $failure], value: round((float)$rating, 1));
	}//end runDeferredWork()

	/**
	 * The ticket already has this rating.
	 *
	 * @param array{current: mixed, value: mixed} $stamp The stored and the new rating.
	 *
	 * @return bool
	 */
	private function alreadyStamped(array $stamp): bool {
		return is_numeric($stamp['current']) === true && (float)$stamp['current'] === $stamp['value'];
	}//end alreadyStamped()

	/**
	 * The deferral entry for a created survey response with a rating, or null.
	 *
	 * @param mixed $entity The created object entity.
	 *
	 * @return array<string, mixed>|null The entry (handler, uuid, rating).
	 */
	private function entryFor(mixed $entity): ?array {
		$response = $this->dataOfConfiguredSchema(entity: $entity, schemaKey: 'surveyResponse_schema');
		$record   = ($response['linkedEntityId'] ?? null);
		$rating   = ($response['averageRating'] ?? null);
		if ($response === null || is_string($record) === false || trim($record) === '' || self::isRating(value: $rating) === false) {
			return null;
		}

		return [
			'handler' => self::HANDLER_KEY,
			'uuid'    => trim($record),
			'rating'  => (float)$rating,
		];
	}//end entryFor()

	/**
	 * Whether a value is a rating on the 1 to 5 scale.
	 *
	 * @param mixed $value The response's average rating.
	 *
	 * @return bool
	 */
	private static function isRating(mixed $value): bool {
		return is_numeric($value) === true && (float)$value >= 1 && (float)$value <= 5;
	}//end isRating()
}//end trait
