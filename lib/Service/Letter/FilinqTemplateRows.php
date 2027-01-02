<?php

/**
 * Pipelinq FilinqTemplateRows.
 *
 * Reads the rows filinq answers: template rows, their summaries and preview fields.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Letter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Letter;

/**
 * Stateless reader of filinq's answers; used only by FilinqLetterAdapter.
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
final class FilinqTemplateRows
{

    /**
     * The merge fields of a preview, each with a label, value, source and whether it was filled.
     *
     * @param array<string, mixed> $result What filinq answered.
     *
     * @return list<array<string, string|bool>> The fields.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    public function previewFields(array $result): array
    {
        $fields = [];
        foreach ((array) ($result['fields'] ?? []) as $field) {
            $field    = (array) $field;
            $fields[] = [
                'label'  => (string) ($field['label'] ?? ($field['path'] ?? '')),
                'value'  => (string) ($field['value'] ?? ''),
                'source' => (string) ($field['source'] ?? ''),
                'filled' => (bool) ($field['filled'] ?? false),
            ];
        }

        return $fields;

    }//end previewFields()

    /**
     * A template row as an array.
     *
     * Filinq answers OpenRegister ObjectEntity objects for a namespace listing.
     * Cast with (array), such an entity shows its protected properties under
     * mangled keys, so `id` and `name` read empty and every template was
     * dropped: the letter dialog said there were no templates while filinq
     * held two (Zuiddrecht set, board PqComposeLetter). A serialisable row is
     * read through jsonSerialize().
     *
     * @param mixed $row The row filinq answered.
     *
     * @return array<string, mixed> The row.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    public function rowOf(mixed $row): array
    {
        if ($row instanceof \JsonSerializable) {
            return (array) $row->jsonSerialize();
        }

        return (array) $row;

    }//end rowOf()

    /**
     * Reduce a filinq template object to what the dialog shows.
     *
     * @param array<string, mixed> $row The template object.
     *
     * @return array{id: string, name: string, description: string, slug?: string}|null The summary, or null without an id.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    public function summarise(array $row): ?array
    {
        $self = (array) ($row['@self'] ?? []);
        $id   = (string) ($row['id'] ?? ($self['id'] ?? ($row['uuid'] ?? '')));
        if ($id === '') {
            return null;
        }

        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            $name = $id;
        }

        $summary = [
            'id'          => $id,
            'name'        => $name,
            'description' => (string) ($row['description'] ?? ''),
        ];

        // The slug lets Send quote pick the configured default template.
        $slug = trim((string) ($row['slug'] ?? ''));
        if ($slug !== '') {
            $summary['slug'] = $slug;
        }

        return $summary;

    }//end summarise()

}//end class
