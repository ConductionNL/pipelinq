<?php

/**
 * Pipelinq TicketSave.
 *
 * The write of a ticket to OpenRegister.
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

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use RuntimeException;

/**
 * The write of a ticket to OpenRegister.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketSave {

	/**
	 * Create or update a ticket of one subtype.
	 *
	 * The `ticketType` discriminator is always forced onto the payload so a
	 * caller can never write an untyped ticket.
	 *
	 * @param string $ticketType One of the TYPE_* constants.
	 * @param array<string, mixed> $payload The ticket fields.
	 * @param string|null $uuid Existing ticket uuid, or null to create.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface The saved ticket.
	 *   ObjectServiceInterface::saveObject() is declared against the CONTRACT,
	 *   not the concrete Db\ObjectEntity — narrowing it here was a phpstan error
	 *   and would have broken any alternative entity implementation.
	 *
	 * @throws RuntimeException If the ticket surface is unconfigured.
	 * @throws InvalidArgumentException When assertFacetFields() refuses the
	 *   payload: a required facet field is missing, the direction is not one
	 *   this app offers, or the case set holds a duplicate. Declared here
	 *   because callers catch it to answer 400, and without the tag static
	 *   analysis reads that catch as dead.
	 *
	 * @spec openspec/specs/unify-ticket-supertype/spec.md#requirement-create-surfaces-write-tickets
	 */
	public function save(string $ticketType, array $payload, ?string $uuid = null): object {
		if ($this->isConfigured() === false) {
			throw new RuntimeException('Ticket register or schema not configured.');
		}

		$payload = $this->sanitizeForSave(payload: $payload);

		$this->assertFacetFields(ticketType: $ticketType, payload: $payload);

		$payload['ticketType'] = $ticketType;
		if ($uuid === null) {
			$payload = $this->withClientMunicipality(payload: $payload);
		}

		return $this->getObjectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->getRegisterId(), schema: $this->getSchemaId()),
				uuid: $uuid
			)
		);
	}//end save()
}//end trait
