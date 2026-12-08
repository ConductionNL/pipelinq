<?php

/**
 * Pipelinq ClientCustomFieldServiceInterface.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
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
 * @spec exclude Structural contract, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

use OCA\Pipelinq\Service\ClientFields\ClientCustomFieldException;

/**
 * Contract of ClientCustomFieldService.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ClientCustomFieldServiceInterface {

	/**
	 * The stored custom client fields.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function fields(): array;

	/**
	 * Add a field to the client schema and the list.
	 *
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return array<string, mixed> The field as stored.
	 *
	 * @throws ClientCustomFieldException When refused (400, 409) or the schema cannot be saved (503).
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function add(array $data): array;

	/**
	 * Edit a field; its key stays.
	 *
	 * @param string               $key  The field's key.
	 * @param array<string, mixed> $data The submitted field.
	 *
	 * @return array<string, mixed> The field as stored.
	 *
	 * @throws ClientCustomFieldException When unknown (404), refused (400) or the schema cannot be saved (503).
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
	 */
	public function update(string $key, array $data): array;

	/**
	 * How many clients have a value in a field.
	 *
	 * @param string $key The field's key.
	 *
	 * @return integer
	 *
	 * @throws ClientCustomFieldException When unknown (404) or OpenRegister is missing (503).
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function usage(string $key): int;

	/**
	 * Delete a field and queue the clearing of its values.
	 *
	 * @param string $key    The field's key.
	 * @param string $userId The administrator deleting it.
	 *
	 * @return array{key: string, purge: string}
	 *
	 * @throws ClientCustomFieldException When unknown (404) or the schema cannot be saved (503).
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function remove(string $key, string $userId): array;

	/**
	 * Empty a deleted field on every client.
	 *
	 * @param string $key The deleted field's key.
	 *
	 * @return integer How many clients were cleared.
	 *
	 * @spec openspec/changes/custom-client-fields-admin/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
	 */
	public function purge(string $key): int;
}//end interface
