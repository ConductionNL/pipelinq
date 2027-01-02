<?php

/**
 * LetterTemplateLookupInterface
 *
 * Finding one of pipelinq's filinq letter templates, and whether filinq is there at all.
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
 * Finding one of pipelinq's filinq letter templates, and whether filinq is there at all.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface LetterTemplateLookupInterface {

	/**
	 * One of pipelinq's templates by id, or null when filinq has none by that
	 * id in the pipelinq namespace.
	 *
	 * A template of another app is answered as absent, so this endpoint cannot
	 * be used to render another app's documents.
	 *
	 * @param string $templateId The filinq template id.
	 *
	 * @return array{id: string, name: string, description: string, slug?: string}|null The template.
	 *
	 * @throws RuntimeException When filinq is absent.
	 *
	 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
	 */
	public function findTemplate(string $templateId): ?array;

	/**
	 * Why filinq cannot make a letter on this instance, or null when it can.
	 *
	 * @return string|null The reason, or null when both services resolve.
	 *
	 * @spec openspec/specs/client-letters/spec.md#requirement-without-filinq-no-letter-is-offered-or-faked-req-wlt-003
	 */
	public function unavailableReason(): ?string;
}//end interface
