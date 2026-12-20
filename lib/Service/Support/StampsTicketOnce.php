<?php

/**
 * Pipelinq StampsTicketOnce.
 *
 * Write one field on a ticket from deferred work, once.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the deferred ticket stamps, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use Throwable;

/**
 * Reads the ticket, keeps it as it is when the host's alreadyStamped() says
 * the field is set, else writes the host's FIELD. A failure is logged, never
 * thrown: deferred work must not break the save that queued it.
 *
 * @property-read \OCA\OpenRegister\Contract\ObjectServiceInterface $objectService
 * @property-read \Psr\Log\LoggerInterface                          $logger
 * @property-read \OCP\IAppConfig                                   $appConfig
 *
 * @spec exclude shared plumbing of the deferred ticket stamps, no spec surface of its own.
 */
trait StampsTicketOnce {
	/**
	 * Whether the ticket already carries the stamp, so nothing is written.
	 *
	 * @param array{current: mixed, value: mixed} $stamp The field's current value and the new one.
	 *
	 * @return bool True to leave the ticket as it is.
	 */
	abstract private function alreadyStamped(array $stamp): bool;

	/**
	 * Write the value as the ticket's FIELD, unless it already carries it.
	 *
	 * @param array{uuid: string, register: string, schema: string, failure: string} $target The ticket, where it lives, and the log line for a failure.
	 * @param mixed                                                                     $value  The value to write.
	 *
	 * @return void
	 */
	private function stampTicket(array $target, mixed $value): void {
		try {
			$data = $this->ticketData(target: $target);
			if ($data === null || $this->alreadyStamped(stamp: ['current' => ($data[self::FIELD] ?? null), 'value' => $value]) === true) {
				return;
			}

			$data[self::FIELD] = $value;
			$this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']), uuid: $target['uuid'])
			);
		} catch (Throwable $e) {
			$this->logger->warning($target['failure'], ['uuid' => $target['uuid'], 'exception' => $e->getMessage()]);
		}
	}//end stampTicket()

	/**
	 * The ticket's data, or null when there is no such ticket (a record of
	 * another schema finds nothing here).
	 *
	 * @param array{uuid: string, register: string, schema: string} $target The ticket and where it lives.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ticketData(array $target): ?array {
		$ticket = $this->objectService->find(id: $target['uuid'], options: new ObjectFindOptions(register: $target['register'], schema: $target['schema']));
		if ($ticket === null) {
			return null;
		}

		return (array)$ticket->getObject();
	}//end ticketData()

	/**
	 * The data of a created object, when it is of the schema the app config
	 * names under the key; else null (that schema not set up, or another one).
	 *
	 * @param mixed  $entity    The created object entity.
	 * @param string $schemaKey The app config key of the schema.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dataOfConfiguredSchema(mixed $entity, string $schemaKey): ?array {
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, $schemaKey, '');
		if ($schema === '' || (string)$entity->getSchema() !== $schema) {
			return null;
		}

		return (array)$entity->getObject();
	}//end dataOfConfiguredSchema()
}//end trait
