<?php

/**
 * LetterRenderRequest: what filinq is asked to fill a template with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Letter
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Letter;

/**
 * A request to have filinq fill a template and return the PDF.
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
final class LetterRenderRequest
{
    /**
     * Constructor.
     *
     * @param string                                                    $templateId The filinq template id.
     * @param list<array{register: string, schema: string, id: string}> $dataRefs   The records the letter reads.
     * @param string                                                    $filename   The file name, without extension.
     * @param string                                                    $outputMode 'both' keeps a copy in the user's Files, 'return' only returns it.
     * @param list<array<string, mixed>>                                $listRefs   Lists the template reads beside the records (filinq listRefs).
     * @param array<string, mixed>                                      $adHocData  Values the template reads beside the records (filinq adHocData).
     */
    public function __construct(
        public readonly string $templateId,
        public readonly array $dataRefs,
        public readonly string $filename,
        public readonly string $outputMode='both',
        public readonly array $listRefs=[],
        public readonly array $adHocData=[],
    ) {

    }//end __construct()
}//end class
