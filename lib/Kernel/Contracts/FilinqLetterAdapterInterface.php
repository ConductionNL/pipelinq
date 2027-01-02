<?php

/**
 * Contract of FilinqLetterAdapter
 *
 * The public surface of FilinqLetterAdapter that other components call, so they depend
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

use OCA\Pipelinq\Service\Letter\LetterRenderRequest;

use RuntimeException;

/**
 * Contract of FilinqLetterAdapter.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface FilinqLetterAdapterInterface extends LetterTemplateLookupInterface, LetterRenderIntoInterface {


	/**
	 * The letter templates that belong to pipelinq, as id, name and description.
	 *
	 * @return list<array{id: string, name: string, description: string, slug?: string}> The templates, by name.
	 *
	 * @throws RuntimeException When filinq is absent or refuses the listing.
	 *
	 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
	 */
	public function listTemplates(): array;

	/**
	 * Have filinq preview a template for these records and name the fields it fills.
	 *
	 * @param string                                                  $templateId The filinq template id.
	 * @param list<array{register: string, schema: string, id: string}> $dataRefs   The records the letter reads.
	 *
	 * @return array{html: string, fields: list<array<string, string|bool>>, complete: bool, warnings: list<string>}
	 *
	 * @throws RuntimeException When filinq is absent, cannot preview, or the preview fails.
	 *
	 * @spec openspec/specs/client-letters/spec.md
	 */
	public function preview(string $templateId, array $dataRefs): array;

	/**
	 * Have filinq fill a template and return the PDF; outputMode 'both' keeps a copy in the user's Files.
	 *
	 * @param LetterRenderRequest $request The template, the records it reads, the file name and the output mode.
	 *
	 * @return array{content: string, fileId: int|null, path: string|null, warnings: list<string>} The letter.
	 *
	 * @throws RuntimeException When filinq is absent, no user acts, or the render fails.
	 *
	 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
	 */
	public function render(LetterRenderRequest $request): array;


}//end interface
