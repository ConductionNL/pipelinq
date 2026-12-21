<?php

/**
 * FilinqLetterAdapter: pipelinq's side of a letter made by filinq.
 *
 * The filinq app owns document generation for the fleet (hydra ADR-075), so this class
 * holds no rendering of its own. It resolves filinq's TemplateService and
 * DocumentService through {@see FleetAppId}, because the id and the namespace
 * both moved when docudesk became filinq, and it hands filinq references to
 * the client, the contact person and the ticket, never copies of their values.
 * filinq reads them again under its own checks.
 *
 * Absence is an error here, not a fallback: when filinq cannot be resolved,
 * every method that needs it throws `filinq_unavailable`. No placeholder PDF
 * is ever returned.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Letter
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Letter;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\FilinqLetterAdapterInterface;
use OCA\Pipelinq\Support\FleetAppId;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Lists pipelinq's letter templates in filinq and has filinq render one.
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
class FilinqLetterAdapter implements FilinqLetterAdapterInterface
{

    /**
     * The template namespace pipelinq's letters live under in filinq.
     *
     * @var string
     */
    public const TEMPLATE_NAMESPACE = 'pipelinq';

    /**
     * filinq's template service, below its app namespace root.
     *
     * @var string
     */
    private const TEMPLATE_SERVICE = 'Service\TemplateService';

    /**
     * filinq's document generation service, below its app namespace root.
     *
     * @var string
     */
    private const DOCUMENT_SERVICE = 'Service\DocumentService';

    /**
     * filinq's template slug resolver, below its app namespace root.
     *
     * @var string
     */
    private const SLUG_RESOLVER = 'Service\TemplateSlugResolver';

    /**
     * Constructor.
     *
     * @param ContainerInterface $container   Resolves filinq's services across the rename.
     * @param IUserSession       $userSession The acting user; filinq files the copy in their Files.
     * @param LoggerInterface    $logger      Logger.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly IUserSession $userSession,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()

    /**
     * Why filinq cannot make a letter on this instance, or null when it can.
     *
     * @return string|null The reason, or null when both services resolve.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-without-filinq-no-letter-is-offered-or-faked-req-wlt-003
     */
    public function unavailableReason(): ?string
    {
        if ($this->templateService() === null || $this->documentService() === null) {
            return 'filinq_unavailable: filinq is not installed or not enabled on this instance';
        }

        return null;

    }//end unavailableReason()

    /**
     * The letter templates that belong to pipelinq, as id, name and description.
     *
     * @return list<array{id: string, name: string, description: string, slug?: string}> The templates, by name.
     *
     * @throws RuntimeException When filinq is absent or refuses the listing.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    public function listTemplates(): array
    {
        $service = $this->requireService(service: $this->templateService());

        try {
            $rows = (array) $service->getTemplatesByNamespace(self::TEMPLATE_NAMESPACE);
        } catch (Throwable $e) {
            $this->logger->error(
                'Pipelinq: filinq refused the letter template listing',
                ['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
            );
            throw new RuntimeException('filinq_failed: '.$e->getMessage(), 0, $e);
        }

        $templates = [];
        foreach ($rows as $row) {
            $template = $this->summarise(row: self::rowOf(row: $row));
            if ($template !== null) {
                $templates[] = $template;
            }
        }

        usort($templates, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $templates;

    }//end listTemplates()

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
    public function findTemplate(string $templateId): ?array
    {
        $service = $this->requireService(service: $this->templateService());

        try {
            $row = self::rowOf(row: $service->getTemplate($templateId));
        } catch (Throwable $e) {
            // A configured template may name its stable slug ("offerte") rather
            // than this install's id; filinq resolves it in pipelinq's namespace.
            return $this->findTemplateBySlug(slug: $templateId);
        }

        if (($row['namespace'] ?? '') !== self::TEMPLATE_NAMESPACE) {
            return null;
        }

        return $this->summarise(row: $row);

    }//end findTemplate()

    /**
     * Have filinq fill a template and return the PDF; outputMode 'both' keeps a copy in the user's Files.
     *
     * @param string                                                  $templateId The filinq template id.
     * @param list<array{register: string, schema: string, id: string}> $dataRefs   The records the letter reads.
     * @param string                                                  $filename   The file name, without extension.
     * @param string                                                  $outputMode 'both' keeps a copy in the user's Files, 'return' only returns it.
     * @param list<array<string, mixed>>                              $listRefs   Lists the template reads beside the records
     *                                                                            (filinq listRefs: register, schema, filter, as, order).
     * @param array<string, mixed>                                    $adHocData  Values the template reads beside the records
     *                                                                            (filinq adHocData, merged on top of them).
     *
     * @return array{content: string, fileId: int|null, path: string|null, warnings: list<string>} The letter.
     *
     * @throws RuntimeException When filinq is absent, no user acts, or the render fails.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    public function render(
        string $templateId,
        array $dataRefs,
        string $filename,
        string $outputMode='both',
        array $listRefs=[],
        array $adHocData=[]
    ): array
    {
        return $this->renderedLetter(
            letter: ['templateId' => $templateId, 'dataRefs' => $dataRefs],
            output: [
                'filename'  => $filename,
                'mode'      => $outputMode,
                'listRefs'  => $listRefs,
                'adHocData' => $adHocData,
            ]
        );

    }//end render()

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
    #[Override]
    public function renderInto(string $templateId, array $dataRefs, array $output): array
    {
        return $this->renderedLetter(
            letter: ['templateId' => $templateId, 'dataRefs' => $dataRefs],
            output: [
                'filename'   => (string) $output['filename'],
                'mode'       => 'both',
                'listRefs'   => [],
                'adHocData'  => ($output['adHocData'] ?? []),
                'targetPath' => ($output['targetPath'] ?? null),
            ]
        );

    }//end renderInto()

    /**
     * Render a letter through filinq for the acting user.
     *
     * @param array{templateId: string, dataRefs: array<mixed>}             $letter The template and the data references.
     * @param array{filename: string, mode: string, listRefs: array<mixed>, adHocData: array<string, mixed>} $output The output:
     *        filename, mode, list
     *                                                                              references.
     *
     * @return array{content: string, fileId: int|null, path: string|null, warnings: list<string>} The letter.
     */
    private function renderedLetter(array $letter, array $output): array
    {
        $service = $this->requireService(service: $this->documentService());
        $options = $this->letterOptions(userId: $this->actingUserId(), output: $output);
        $result  = $this->generateLetter(service: $service, letter: $letter + ['options' => $options]);

        return $this->letterFrom(result: $result);

    }//end renderedLetter()

    /**
     * The acting user's id; a letter is filed in that user's Files.
     *
     * @return string The user id.
     *
     * @throws RuntimeException When no user acts.
     */
    private function actingUserId(): string
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            throw new RuntimeException('user_required: a letter is filed in the acting user\'s Files');
        }

        return $user->getUID();

    }//end actingUserId()

    /**
     * The generateDocument options for a PDF letter.
     *
     * @param string              $userId The acting user's id.
     * @param array<string, mixed> $output File name, output mode, folder (targetPath), lists read (listRefs) and ad-hoc data (adHocData).
     *
     * @return array<string, mixed> The options.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
     */
    private function letterOptions(string $userId, array $output): array
    {
        $destination = ['mode' => $output['mode']];
        if (($output['targetPath'] ?? null) !== null && $output['targetPath'] !== '') {
            $destination['targetPath'] = $output['targetPath'];
        }

        return [
            'format'   => 'pdf',
            'userId'   => $userId,
            'filename' => $output['filename'],
            'output'   => $destination,
        ] + $this->listOptions(listRefs: $output['listRefs']) + self::adHocOptions(adHocData: ($output['adHocData'] ?? []));

    }//end letterOptions()

    /**
     * Have filinq generate the letter, wrapping a refusal.
     *
     * @param object                                                                        $service The filinq service.
     * @param array{templateId: string, dataRefs: list<array<string, mixed>>, options: array<string, mixed>} $letter  The letter.
     *
     * @return array<mixed> The raw generateDocument result.
     *
     * @throws RuntimeException When the render fails.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    private function generateLetter(object $service, array $letter): array
    {
        try {
            return (array) $service->generateDocument($letter['templateId'], $letter['dataRefs'], $letter['options']);
        } catch (Throwable $e) {
            $this->logger->error(
                'Pipelinq: filinq refused a letter render',
                ['app' => AppIdentity::APP_ID, 'templateId' => $letter['templateId'], 'exception' => $e->getMessage()]
            );
            throw new RuntimeException('filinq_render_failed: '.$e->getMessage(), 0, $e);
        }

    }//end generateLetter()

    /**
     * The letter from a generateDocument result.
     *
     * @param array<mixed> $result The raw generateDocument result.
     *
     * @return array{content: string, fileId: int|null, path: string|null, warnings: list<string>} The letter.
     *
     * @throws RuntimeException When filinq returned no document.
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    private function letterFrom(array $result): array
    {
        $content = (string) ($result['content'] ?? '');
        if ($content === '') {
            throw new RuntimeException('filinq_render_failed: filinq returned no document');
        }

        $output = (array) ($result['output'] ?? []);

        return [
            'content'  => $content,
            'fileId'   => $this->outputFileId(output: $output),
            'path'     => $this->outputPath(output: $output),
            'warnings' => array_values(array_map('strval', (array) ($result['warnings'] ?? []))),
        ];

    }//end letterFrom()

    /**
     * The id of the file filinq kept, when it kept one.
     *
     * @param array<mixed> $output The generateDocument output block.
     *
     * @return int|null
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    private function outputFileId(array $output): int|null
    {
        $fileId = null;
        if (is_numeric($output['fileId'] ?? null) === true) {
            $fileId = (int) $output['fileId'];
        }

        return $fileId;

    }//end outputFileId()

    /**
     * The path of the file filinq kept, when it kept one.
     *
     * @param array<mixed> $output The generateDocument output block.
     *
     * @return string|null
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
     */
    private function outputPath(array $output): string|null
    {
        $path = null;
        if (isset($output['path']) === true) {
            $path = (string) $output['path'];
        }

        return $path;

    }//end outputPath()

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
    public function preview(string $templateId, array $dataRefs): array
    {
        $result = $this->mergePreview(templateId: $templateId, dataRefs: $dataRefs);

        return [
            'html'     => (string) ($result['html'] ?? ''),
            'fields'   => self::previewFields(result: $result),
            'complete' => (bool) ($result['complete'] ?? false),
            'warnings' => array_values(array_map('strval', (array) ($result['warnings'] ?? []))),
        ];

    }//end preview()

    /**
     * Ask filinq for the merge preview, refusing in the adapter's own words when it cannot.
     *
     * @param string                                                    $templateId The filinq template id.
     * @param list<array{register: string, schema: string, id: string}> $dataRefs   The records the letter reads.
     *
     * @return array<string, mixed> What filinq answered.
     *
     * @throws RuntimeException When filinq is absent, cannot preview, or the preview fails.
     */
    private function mergePreview(string $templateId, array $dataRefs): array
    {
        $service = $this->requireService(service: $this->documentService());
        if (method_exists($service, 'generateMergePreview') === false) {
            throw new RuntimeException('filinq_preview_unsupported: this filinq has no merge preview');
        }

        try {
            return (array) $service->generateMergePreview($templateId, $dataRefs, []);
        } catch (Throwable $e) {
            throw $this->previewRefused(templateId: $templateId, failure: $e);
        }

    }//end mergePreview()

    /**
     * Log a refused preview and make the exception that names it.
     *
     * @param string    $templateId The filinq template id.
     * @param Throwable $failure    What filinq threw.
     *
     * @return RuntimeException The refusal.
     */
    private function previewRefused(string $templateId, Throwable $failure): RuntimeException
    {
        $this->logger->error(
            'Pipelinq: filinq refused a letter preview',
            ['app' => AppIdentity::APP_ID, 'templateId' => $templateId, 'exception' => $failure->getMessage()]
        );
        return new RuntimeException('filinq_preview_failed: '.$failure->getMessage(), 0, $failure);

    }//end previewRefused()

    /**
     * The merge fields of a preview, each with a label, value, source and whether it was filled.
     *
     * @param array<string, mixed> $result What filinq answered.
     *
     * @return list<array<string, string|bool>> The fields.
     */
    private static function previewFields(array $result): array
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
    private static function rowOf(mixed $row): array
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
     */
    private function summarise(array $row): ?array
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

    /**
     * The `listRefs` render option, or none when there are no lists.
     *
     * @param list<array<string, mixed>> $listRefs The lists.
     *
     * @return array<string, list<array<string, mixed>>> The option.
     */
    private function listOptions(array $listRefs): array
    {
        if ($listRefs === []) {
            return [];
        }

        return ['listRefs' => $listRefs];

    }//end listOptions()


    /**
     * The `adHocData` render option, or none when there is nothing to add.
     *
     * @param array<string, mixed> $adHocData Values the template reads beside the records.
     *
     * @return array<string, array<string, mixed>> The option.
     *
     * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-the-quote-shows-vat-per-rate-req-qslice-003
     */
    private static function adHocOptions(array $adHocData): array
    {
        if ($adHocData === []) {
            return [];
        }

        return ['adHocData' => $adHocData];

    }//end adHocOptions()

    /**
     * One of pipelinq's templates by its slug, or null when filinq has none.
     *
     * @param string $slug The template's slug.
     *
     * @return array{id: string, name: string, description: string, slug?: string}|null The template.
     *
     * @spec openspec/specs/record-documents/spec.md#requirement-a-configured-record-type-has-a-document
     */
    private function findTemplateBySlug(string $slug): ?array
    {
        $resolver = FleetAppId::getService(container: $this->container, canonical: 'filinq', relative: self::SLUG_RESOLVER);
        if ($resolver === null) {
            return null;
        }

        try {
            $row = self::rowOf(row: $resolver->resolve(self::TEMPLATE_NAMESPACE, $slug));
        } catch (Throwable $e) {
            return null;
        }

        if (($row['namespace'] ?? self::TEMPLATE_NAMESPACE) !== self::TEMPLATE_NAMESPACE) {
            return null;
        }

        return $this->summarise(row: $row);

    }//end findTemplateBySlug()

    /**
     * The service, or the named refusal when filinq did not resolve.
     *
     * @param object|null $service The resolved service.
     *
     * @return object The service.
     *
     * @throws RuntimeException When the service is absent.
     */
    private function requireService(?object $service): object
    {
        if ($service === null) {
            throw new RuntimeException((string) $this->unavailableReason());
        }

        return $service;

    }//end requireService()

    /**
     * filinq's TemplateService, or null.
     *
     * @return object|null The service.
     */
    private function templateService(): ?object
    {
        return FleetAppId::getService(container: $this->container, canonical: 'filinq', relative: self::TEMPLATE_SERVICE);

    }//end templateService()

    /**
     * filinq's DocumentService, or null.
     *
     * @return object|null The service.
     */
    private function documentService(): ?object
    {
        return FleetAppId::getService(container: $this->container, canonical: 'filinq', relative: self::DOCUMENT_SERVICE);

    }//end documentService()

}//end class
