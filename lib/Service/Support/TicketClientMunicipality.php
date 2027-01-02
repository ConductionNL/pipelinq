<?php

/**
 * Pipelinq TicketClientMunicipality.
 *
 * A new ticket takes its client's municipality when it names none. The host class provides appConfig, logger, getObjectService() and getRegisterId().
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
use OCA\Pipelinq\Kernel\AppIdentity;

/**
 * A new ticket takes its client's municipality when it names none. The host class provides appConfig, logger, getObjectService() and getRegisterId().
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait TicketClientMunicipality {

	/**
	 * A new ticket without a municipality takes its client's. A municipality
	 * given in the payload is kept, and without a client, a client without a
	 * municipality or a client that cannot be read the payload is unchanged.
	 *
	 * @param array<string, mixed> $payload The new ticket's fields.
	 *
	 * @return array<string, mixed> The fields, with the client's municipality when it applies.
	 *
	 * @spec openspec/changes/requests-municipality-per-contact/specs/served-municipality/spec.md
	 */
	private function withClientMunicipality(array $payload): array {
		if (self::filledText(value: ($payload['municipality'] ?? null)) === true) {
			return $payload;
		}

		$clientId = ($payload['client'] ?? null);
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'client_schema', '');
		if (self::filledText(value: $clientId) === false || $schema === '') {
			return $payload;
		}

		$municipality = $this->municipalityOfClient(clientId: $clientId, schema: $schema);
		if ($municipality !== null) {
			$payload['municipality'] = $municipality;
		}

		return $payload;
	}//end withClientMunicipality()

	/**
	 * Whether a value is a string with more than whitespace.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true string $value
	 */
	private static function filledText(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end filledText()

	/**
	 * The municipality of a client, or null when the client cannot be read or has none.
	 *
	 * @param string $clientId The client's id.
	 * @param string $schema   The client schema.
	 *
	 * @return string|null
	 */
	private function municipalityOfClient(string $clientId, string $schema): ?string {
		$client = $this->readClient(clientId: $clientId, schema: $schema);
		if ($client === null) {
			return null;
		}

		$municipality = $this->referenceId(value: ($client->getObject()['municipality'] ?? null));
		if (is_string($municipality) === true && trim($municipality) !== '') {
			return $municipality;
		}

		return null;
	}//end municipalityOfClient()

	/**
	 * Read the client object, logging and swallowing a failure.
	 *
	 * @param string $clientId The client's id.
	 * @param string $schema   The client's schema.
	 *
	 * @return object|null The client object, or null when it is gone or could not be read.
	 */
	private function readClient(string $clientId, string $schema): ?object {
		try {
			return $this->getObjectService()->find(
				id: $clientId,
				options: new ObjectFindOptions(register: $this->getRegisterId(), schema: $schema)
			);
		} catch (\Throwable $e) {
			$this->logger->info(
				'Pipelinq: the client of a new ticket could not be read; its municipality is not copied',
				['client' => $clientId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end readClient()

	/**
	 * The id of a reference that is either an id or an object carrying one.
	 *
	 * @param mixed $value The stored municipality value.
	 *
	 * @return mixed The id, or the value itself when it is not an array.
	 */
	private function referenceId(mixed $value): mixed {
		if (is_array($value) === true) {
			return ($value['id'] ?? ($value['@self']['id'] ?? null));
		}

		return $value;
	}//end referenceId()
}//end trait
