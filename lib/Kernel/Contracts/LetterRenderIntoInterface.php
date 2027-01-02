<?php

/**
 * LetterRenderIntoInterface
 *
 * Having filinq fill a template into the user's Files.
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
 * Having filinq fill a template into the user's Files.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface LetterRenderIntoInterface {

	/**
	 * Have filinq fill a template, return the PDF and keep a copy in the
	 * user's Files, in the given folder when one is named.
	 *
	 * @param string                                                  $templateId The filinq template id.
	 * @param list<array{register: string, schema: string, id: string}> $dataRefs   The records the letter reads.
	 * @param array<string, mixed>                                    $output     filename, targetPath (folder in Files; null = filinq's)
	 *                                                                           and adHocData (the values the template reads).
	 *
	 * @return array{content: string, fileId: int|null, path: string|null, warnings: list<string>} The letter.
	 *
	 * @throws RuntimeException When filinq is absent, no user acts, or the render fails.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
	 */
	public function renderInto(string $templateId, array $dataRefs, array $output): array;
}//end interface
