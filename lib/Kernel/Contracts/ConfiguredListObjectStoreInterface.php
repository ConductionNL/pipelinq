<?php

/**
 * Contract of ListObjectStore with its configured schema slugs
 *
 * The store contract plus the schema-slug lookup ArticleUsageListener calls, so
 * that listener depends on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Contract of ListObjectStore with its configured schema slugs.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ConfiguredListObjectStoreInterface extends ListObjectStoreInterface {

	/**
	 * Resolve a schema slug from app config, falling back to a default.
	 *
	 * @param string $configKey App-config key holding an override.
	 * @param string $default The slug the register fragment declares.
	 *
	 * @return string Schema slug.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	public function schemaSlug(string $configKey, string $default): string;

	/**
	 * Fetch one object by UUID or slug.
	 *
	 * @param string $schemaSlug The schema to read from.
	 * @param string $id         Object UUID or slug.
	 *
	 * @return array<string, mixed>|null The payload, or null when it does not exist or OpenRegister is unreachable.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-mailing-list-carries-its-own-sender-identity-and-opt-in-mode
	 */
	public function find(string $schemaSlug, string $id): ?array;

	/**
	 * Delete one object.
	 *
	 * @param string $schemaSlug The schema the object belongs to.
	 * @param string $id         Object UUID.
	 *
	 * @return boolean True when the object was deleted.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-req-setup-pip-008-optional-demo-data-seed
	 */
	public function delete(string $schemaSlug, string $id): bool;
}//end interface
