<?php

/**
 * Contract of WebFormFinder
 *
 * The public surface of WebFormFinder that other components call, so they depend
 * on this contract instead of the implementation.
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

use RuntimeException;

/**
 * Contract of WebFormFinder.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface WebFormFinderInterface {

	/**
	 * The status a form takes submits in.
	 *
	 * @var string
	 */
	public const PUBLISHED = 'published';

	/**
	 * The published form a website names with its `source`, or null.
	 *
	 * @param string $key The form's key.
	 *
	 * @return array<string, mixed>|null The form body with its `id`, or null when none is published.
	 *
	 * @throws RuntimeException When the register or webForm schema is not configured.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function publishedByKey(string $key): ?array;

	/**
	 * Every published form on a key.
	 *
	 * @param string $key The form's key.
	 *
	 * @return array<int, array<string, mixed>> The forms, each with its `id`.
	 *
	 * @throws RuntimeException When the register or webForm schema is not configured.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function allPublishedByKey(string $key): array;

	/**
	 * Every published form, at most a fixed list limit.
	 *
	 * @return array<int, array<string, mixed>> The forms, each with its `id`.
	 *
	 * @throws RuntimeException When the register or webForm schema is not configured.
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-the-intake-forms-list-shows-each-forms-submits-this-month-and-whether-it-needs-a-check
	 */
	public function allPublished(): array;

	/**
	 * The writes a form declares: its `writes`, or one write from `destination` and `mapping`.
	 *
	 * @param array<string, mixed> $form The form body.
	 *
	 * @return array<int, array<string, mixed>> The writes: `{ as, register, schema, mapping }`.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function writesOf(array $form): array;

	/**
	 * The published form bound to a Nextcloud Forms form, or null.
	 *
	 * @param int $formsFormId The Nextcloud Forms form id.
	 *
	 * @return array<string, mixed>|null The form body with its `id`, or null when none is bound.
	 *
	 * @throws RuntimeException When the register or webForm schema is not configured.
	 *
	 * @spec openspec/specs/public-intake-forms/spec.md#requirement-a-public-pipelinq-form-names-its-destination-and-is-checked-when-published
	 */
	public function publishedByFormsFormId(int $formsFormId): ?array;

	/**
	 * The configured webForm schema id, or an empty string.
	 *
	 * @return string The schema id.
	 *
	 * @spec openspec/specs/website-enquiry-intake/spec.md#requirement-a-website-form-submits-into-the-destination-it-names
	 */
	public function schemaId(): string;
}//end interface
