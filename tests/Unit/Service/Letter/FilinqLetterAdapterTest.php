<?php

/**
 * Unit tests for FilinqLetterAdapter.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Letter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/archive/2026-09-30-work-letter-from-filinq-template/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Letter;

use OCA\Pipelinq\Service\Letter\FilinqLetterAdapter;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The adapter asks filinq, and says so by name when filinq is not there.
 *
 * filinq is not installed in the test run, so its two services are stand-ins
 * with the method names and argument order of filinq's own
 * `Service\TemplateService::getTemplatesByNamespace()` /
 * `getTemplate()` and `Service\DocumentService::generateDocument()`
 * (filinq development, lib/Service/TemplateService.php:373,
 * lib/Service/DocumentService.php:168).
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
class FilinqLetterAdapterTest extends TestCase
{

    /**
     * Calls the stand-in services received.
     *
     * @var \ArrayObject<int, array<int, mixed>>
     */
    private \ArrayObject $calls;


    /**
     * A fresh call log per test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->calls = new \ArrayObject();

    }//end setUp()


    /**
     * An adapter over a container that knows filinq's services, or none.
     *
     * @param object|null $templates The TemplateService stand-in, or null for absent.
     * @param object|null $documents The DocumentService stand-in, or null for absent.
     * @param string|null $uid       The acting user, or null.
     * @param object|null $slugs     The TemplateSlugResolver stand-in, or null for absent.
     *
     * @return FilinqLetterAdapter
     */
    private function adapter(?object $templates, ?object $documents, ?string $uid='ann', ?object $slugs=null): FilinqLetterAdapter
    {
        $container = $this->createMock(originalClassName: ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($templates, $documents, $slugs): object {
                if ($id === 'OCA\Filinq\Service\TemplateSlugResolver' && $slugs !== null) {
                    return $slugs;
                }

                if ($id === 'OCA\Filinq\Service\TemplateService' && $templates !== null) {
                    return $templates;
                }

                if ($id === 'OCA\Filinq\Service\DocumentService' && $documents !== null) {
                    return $documents;
                }

                throw new RuntimeException('not registered: '.$id);
            }
        );

        $session = $this->createMock(originalClassName: IUserSession::class);
        $user    = null;
        if ($uid !== null) {
            $user = $this->createMock(originalClassName: IUser::class);
            $user->method('getUID')->willReturn($uid);
        }

        $session->method('getUser')->willReturn($user);

        return new FilinqLetterAdapter(
	container: $container,
	userSession: $session,
	logger: $this->createMock(originalClassName: LoggerInterface::class)
);

    }//end adapter()


    /**
     * A TemplateService stand-in that records the namespace it was asked for.
     *
     * @param array<int, array<string, mixed>> $rows The templates it holds.
     *
     * @return object
     */
    private function templates(array $rows): object
    {
        return new class($rows, $this->calls) {


            /**
             * @param array<int, array<string, mixed>> $rows  Templates.
             * @param \ArrayObject                    $calls Call log.
             */
            public function __construct(private array $rows, private \ArrayObject $calls)
            {
            }


            /**
             * @param string $namespace The namespace.
             *
             * @return array<int, array<string, mixed>>
             */
            public function getTemplatesByNamespace(string $namespace): array
            {
                $this->calls[] = ['getTemplatesByNamespace', $namespace];
                return array_values(array_filter($this->rows, static fn(array $r): bool => ($r['namespace'] ?? '') === $namespace));
            }


            /**
             * @param string $id The id.
             *
             * @return array<string, mixed>
             */
            public function getTemplate(string $id): array
            {
                foreach ($this->rows as $row) {
                    if ($row['id'] === $id) {
                        return $row;
                    }
                }

                throw new RuntimeException('Template not found', 404);
            }


        };

    }//end templates()


    /**
     * A DocumentService stand-in that records its arguments and answers $result.
     *
     * @param array<string, mixed> $result What generateDocument() returns.
     *
     * @return object
     */
    private function documents(array $result): object
    {
        return new class($result, $this->calls) {


            /**
             * @param array<string, mixed>          $result Answer.
             * @param \ArrayObject          $calls  Call log.
             */
            public function __construct(private array $result, private \ArrayObject $calls)
            {
            }


            /**
             * @param string                        $templateId Template.
             * @param array<int, array<string, mixed>> $dataRefs   Refs.
             * @param array<string, mixed>          $options    Options.
             *
             * @return array<string, mixed>
             */
            public function generateDocument(string $templateId, array $dataRefs, array $options=[]): array
            {
                $this->calls[] = ['generateDocument', $templateId, $dataRefs, $options];
                return $this->result;
            }


            /**
             * @param string                        $templateId Template.
             * @param array<int, array<string, mixed>> $dataRefs   Refs.
             * @param array<string, mixed>          $options    Options.
             *
             * @return array<string, mixed>
             */
            public function generateMergePreview(string $templateId, array $dataRefs, array $options=[]): array
            {
                $this->calls[] = ['generateMergePreview', $templateId, $dataRefs, $options];
                return $this->result;
            }


        };

    }//end documents()


    /**
     * Without filinq every call names the absence, and nothing is faked.
     *
     * @return void
     */
    public function testFilinqAbsentIsNamedNotFaked(): void
    {
        $adapter = $this->adapter(templates: null, documents: null);

        $this->assertStringStartsWith(prefix: 'filinq_unavailable', string: (string) $adapter->unavailableReason());

        try {
            $adapter->render('tpl-1', [], 'Letter');
            $this->fail(message: 'render() without filinq must throw');
        } catch (RuntimeException $e) {
            $this->assertStringStartsWith(prefix: 'filinq_unavailable', string: $e->getMessage());
        }

        $this->expectExceptionMessageMatches(regularExpression: '/^filinq_unavailable/');
        $adapter->listTemplates();

    }//end testFilinqAbsentIsNamedNotFaked()


    /**
     * Only half of filinq resolving is still absent.
     *
     * @return void
     */
    public function testHalfOfFilinqIsAbsent(): void
    {
        $adapter = $this->adapter(templates: $this->templates(rows: []), documents: null);

        $this->assertNotNull(actual: $adapter->unavailableReason());

    }//end testHalfOfFilinqIsAbsent()


    /**
     * The dialog lists pipelinq's templates by name, and no other app's.
     *
     * @return void
     */
    public function testListsPipelinqTemplatesByName(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(
                rows: [
                    ['id' => 't-2', 'name' => 'Welcome letter', 'namespace' => 'pipelinq'],
                    ['id' => 't-1', 'name' => 'Appointment letter', 'namespace' => 'pipelinq', 'description' => 'Invites to a visit'],
                    ['id' => 't-9', 'name' => 'Decision', 'namespace' => 'dossiq'],
                    ['name' => 'No id', 'namespace' => 'pipelinq'],
                ]
            ),
            documents: $this->documents(result: [])
        );

        $this->assertNull(actual: $adapter->unavailableReason());
        $this->assertSame(
            expected: [
                ['id' => 't-1', 'name' => 'Appointment letter', 'description' => 'Invites to a visit'],
                ['id' => 't-2', 'name' => 'Welcome letter', 'description' => ''],
            ],
            actual: $adapter->listTemplates()
        );
        $this->assertSame(expected: [['getTemplatesByNamespace', 'pipelinq']], actual: $this->calls->getArrayCopy());

    }//end testListsPipelinqTemplatesByName()


    /**
     * A template's slug is listed when filinq has one, so Send quote can pick the configured default.
     *
     * @return void
     */
    public function testListsTheSlugWhenTheTemplateHasOne(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(
                rows: [
                    ['id' => 't-1', 'name' => 'Offerte Zuidwaard', 'namespace' => 'pipelinq', 'slug' => 'quote-zuidwaard'],
                    ['id' => 't-2', 'name' => 'Quote', 'namespace' => 'pipelinq', 'slug' => ' '],
                ]
            ),
            documents: $this->documents(result: [])
        );

        $this->assertSame(
            expected: [
                ['id' => 't-1', 'name' => 'Offerte Zuidwaard', 'description' => '', 'slug' => 'quote-zuidwaard'],
                ['id' => 't-2', 'name' => 'Quote', 'description' => ''],
            ],
            actual: $adapter->listTemplates()
        );

    }//end testListsTheSlugWhenTheTemplateHasOne()


    /**
     * filinq answers OpenRegister entities, not arrays: their fields are read
     * through jsonSerialize(), so the templates are listed (Zuiddrecht's two
     * pipelinq templates read as none before).
     *
     * @return void
     */
    public function testListsTemplatesFilinqAnswersAsEntities(): void
    {
        $entity = static fn(array $data): \JsonSerializable => new class($data) implements \JsonSerializable {


            /**
             * @param array<string, mixed> $data The fields.
             */
            public function __construct(protected array $data)
            {
            }


            /**
             * @return array<string, mixed>
             */
            public function jsonSerialize(): array
            {
                return $this->data;
            }


        };

        $rows    = [
            $entity(['id' => 't-2', 'name' => 'Uitnodiging gesprek vergunning', 'namespace' => 'pipelinq']),
            $entity(['id' => 't-1', 'name' => 'Offerte', 'namespace' => 'pipelinq']),
        ];
        $service = new class($rows) {


            /**
             * @param list<\JsonSerializable> $rows Templates.
             */
            public function __construct(private array $rows)
            {
            }


            /**
             * @param string $namespace The namespace.
             *
             * @return list<\JsonSerializable>
             */
            public function getTemplatesByNamespace(string $namespace): array
            {
                return $this->rows;
            }


        };

        $adapter = $this->adapter(templates: $service, documents: $this->documents(result: []));

        $this->assertSame(
            expected: [
                ['id' => 't-1', 'name' => 'Offerte', 'description' => ''],
                ['id' => 't-2', 'name' => 'Uitnodiging gesprek vergunning', 'description' => ''],
            ],
            actual: $adapter->listTemplates()
        );

    }//end testListsTemplatesFilinqAnswersAsEntities()


    /**
     * A template of another app, or an unknown id, is not a pipelinq letter.
     *
     * @return void
     */
    public function testFindTemplateRefusesAnotherAppsTemplate(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(
                rows: [
                    ['id' => 't-1', 'name' => 'Appointment letter', 'namespace' => 'pipelinq'],
                    ['id' => 't-9', 'name' => 'Decision', 'namespace' => 'dossiq'],
                ]
            ),
            documents: $this->documents(result: [])
        );

        $this->assertSame(expected: 'Appointment letter', actual: $adapter->findTemplate('t-1')['name'] ?? null);
        $this->assertNull(actual: $adapter->findTemplate('t-9'));
        $this->assertNull(actual: $adapter->findTemplate('nope'));

    }//end testFindTemplateRefusesAnotherAppsTemplate()


    /**
     * A render hands filinq references and asks for a PDF in Files and back.
     *
     * @return void
     */
    public function testRenderPassesReferencesAndAsksForBoth(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(
                result: [
                    'content'  => '%PDF-1.7 letter',
                    'format'   => 'pdf',
                    'warnings' => ['Variable "client.salutation" is empty'],
                    'output'   => ['mode' => 'both', 'fileId' => 4711, 'path' => '/DocuDesk/Letter.pdf'],
                ]
            )
        );

        $refs   = [
            ['register' => '7', 'schema' => 'client', 'id' => 'c-1'],
            ['register' => '7', 'schema' => 'ticket', 'id' => 't-1'],
        ];
        $letter = $adapter->render('tpl-1', $refs, 'Appointment letter Bakkerij 2026-09-30');

        $this->assertSame(
            expected: [
                'content'  => '%PDF-1.7 letter',
                'fileId'   => 4711,
                'path'     => '/DocuDesk/Letter.pdf',
                'warnings' => ['Variable "client.salutation" is empty'],
            ],
            actual: $letter
        );
        $this->assertSame(
            expected: [
                'generateDocument',
                'tpl-1',
                $refs,
                [
                    'format'   => 'pdf',
                    'userId'   => 'ann',
                    'filename' => 'Appointment letter Bakkerij 2026-09-30',
                    'output'   => ['mode' => 'both'],
                ],
            ],
            actual: $this->calls[0]
        );

    }//end testRenderPassesReferencesAndAsksForBoth()


    /**
     * A download-only render asks filinq for the PDF back and no copy in Files.
     *
     * @return void
     */
    public function testADownloadOnlyRenderAsksForReturnOnly(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(result: ['content' => '%PDF-1.7 letter', 'output' => ['mode' => 'return']])
        );

        $adapter->render(templateId: 'tpl-1', dataRefs: [], filename: 'Letter', outputMode: 'return');

        $this->assertSame(expected: ['mode' => 'return'], actual: $this->calls[0][3]['output']);

    }//end testADownloadOnlyRenderAsksForReturnOnly()


    /**
     * Ad-hoc data (a quote's number, totals and lines) reaches filinq as its
     * `adHocData` option; without it the option is left out.
     *
     * @return void
     *
     * @spec openspec/changes/archive/2026-11-25-products-quote-from-lead/specs/product-catalog-quoting/spec.md#requirement-the-quote-shows-vat-per-rate-req-qslice-003
     */
    public function testAdHocDataReachesFilinq(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(result: ['content' => '%PDF-1.7 quote', 'output' => ['mode' => 'both']])
        );

        $data = ['quote' => ['number' => 'OFF-2026-0042'], 'totals' => ['totalInclVat' => 1755.0]];
        $adapter->render(templateId: 'tpl-q', dataRefs: [], filename: 'OFF-2026-0042', outputMode: 'both', adHocData: $data);
        $adapter->render(templateId: 'tpl-q', dataRefs: [], filename: 'OFF-2026-0043');

        $this->assertSame(expected: $data, actual: $this->calls[0][3]['adHocData']);
        $this->assertArrayNotHasKey(key: 'adHocData', array: $this->calls[1][3]);

    }//end testAdHocDataReachesFilinq()


    /**
     * A folder reaches filinq as output.targetPath; without one filinq picks
     * its own folder and the option is left out.
     *
     * @return void
     *
     * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
     */
    public function testAFolderReachesFilinq(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(result: ['content' => '%PDF-1.7 quote', 'output' => ['mode' => 'both']])
        );

        $data = ['quote' => ['number' => 'OFF-2026-0042']];
        $adapter->renderInto(
            templateId: 'tpl-q',
            dataRefs: [],
            output: ['filename' => 'OFF-2026-0042', 'adHocData' => $data, 'targetPath' => 'Pipelinq/Offertes/2026']
        );
        $adapter->renderInto(templateId: 'tpl-q', dataRefs: [], output: ['filename' => 'OFF-2026-0043', 'targetPath' => null]);

        $this->assertSame(expected: ['mode' => 'both', 'targetPath' => 'Pipelinq/Offertes/2026'], actual: $this->calls[0][3]['output']);
        $this->assertSame(expected: $data, actual: $this->calls[0][3]['adHocData']);
        $this->assertSame(expected: 'OFF-2026-0042', actual: $this->calls[0][3]['filename']);
        $this->assertSame(expected: ['mode' => 'both'], actual: $this->calls[1][3]['output']);
        $this->assertArrayNotHasKey(key: 'adHocData', array: $this->calls[1][3]);

    }//end testAFolderReachesFilinq()


    /**
     * A preview hands filinq the references and passes its fields on.
     *
     * @return void
     */
    public function testPreviewPassesTheFieldsOn(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(
                result: [
                    'html'     => '<p>Geachte heer De Jong,</p>',
                    'warnings' => [],
                    'fields'   => [
                        [
                            'path'   => 'aanhef',
                            'label'  => 'Aanhef',
                            'source' => 'op basis van het opgegeven geslacht',
                            'value'  => 'Geachte heer De Jong,',
                            'filled' => true,
                        ],
                    ],
                    'complete' => true,
                ]
            )
        );

        $refs    = [['register' => '7', 'schema' => 'client', 'id' => 'c-1']];
        $preview = $adapter->preview(templateId: 'tpl-1', dataRefs: $refs);

        $this->assertSame(expected: ['generateMergePreview', 'tpl-1', $refs, []], actual: $this->calls[0]);
        $this->assertSame(expected: '<p>Geachte heer De Jong,</p>', actual: $preview['html']);
        $this->assertSame(
            expected: [
                ['label' => 'Aanhef', 'value' => 'Geachte heer De Jong,', 'source' => 'op basis van het opgegeven geslacht', 'filled' => true],
            ],
            actual: $preview['fields']
        );
        $this->assertTrue(condition: $preview['complete']);

    }//end testPreviewPassesTheFieldsOn()


    /**
     * A field filinq could not fill is passed on as unfilled, labelled by its path, and an incomplete preview says so.
     *
     * @return void
     */
    public function testPreviewKeepsAnUnfilledFieldAndSaysWhenItIsIncomplete(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(
                result: [
                    'html'     => '<p></p>',
                    'warnings' => ['Geen adres', 42],
                    'fields'   => [['path' => 'adres.straat']],
                    'complete' => false,
                ]
            )
        );

        $preview = $adapter->preview(templateId: 'tpl-1', dataRefs: []);

        $this->assertSame(
            expected: [['label' => 'adres.straat', 'value' => '', 'source' => '', 'filled' => false]],
            actual: $preview['fields']
        );
        $this->assertFalse(condition: $preview['complete']);
        $this->assertSame(expected: ['Geen adres', '42'], actual: $preview['warnings']);

    }//end testPreviewKeepsAnUnfilledFieldAndSaysWhenItIsIncomplete()


    /**
     * A client's stated salutation reaches the preview as a filled Aanhef.
     *
     * Pipelinq hands filinq only the client's reference, so the salutation is
     * read from the stored record, and the Aanhef filinq fills from
     * `client.salutation` comes back unchanged and marked filled.
     *
     * @return void
     *
     * @spec openspec/specs/client-letters/spec.md#requirement-a-person-carries-the-salutation-they-asked-for
     */
    public function testAStatedSalutationFillsTheAanhef(): void
    {
        $adapter = $this->adapter(
            templates: $this->templates(rows: []),
            documents: $this->documents(
                result: [
                    'html'     => '<p>Geachte mevrouw De Vries,</p>',
                    'warnings' => [],
                    'fields'   => [
                        [
                            'path'   => 'client.salutation',
                            'label'  => 'Aanhef',
                            'source' => 'client.salutation',
                            'value'  => 'Geachte mevrouw De Vries',
                            'filled' => true,
                        ],
                    ],
                    'complete' => true,
                ]
            )
        );

        $sanne   = ['register' => 'pipelinq', 'schema' => 'client', 'id' => 'sanne-de-vries'];
        $preview = $adapter->preview(templateId: 'tpl-aanhef', dataRefs: [$sanne]);

        $this->assertSame(
            expected: ['generateMergePreview', 'tpl-aanhef', [$sanne], []],
            actual: $this->calls[0],
            message: 'Filinq gets the client reference, not a salutation pipelinq made up.'
        );
        $this->assertSame(
            expected: [
                ['label' => 'Aanhef', 'value' => 'Geachte mevrouw De Vries', 'source' => 'client.salutation', 'filled' => true],
            ],
            actual: $preview['fields']
        );
        $this->assertTrue(condition: $preview['complete']);
        $this->assertSame(expected: [], actual: $preview['warnings']);

    }//end testAStatedSalutationFillsTheAanhef()


    /**
     * A filinq without the merge preview is named, not faked.
     *
     * @return void
     */
    public function testPreviewWithoutTheMergePreviewIsNamed(): void
    {
        $documents = new class {


            /**
             * @return array<string, mixed>
             */
            public function generateDocument(): array
            {
                return [];
            }


        };
        $adapter   = $this->adapter(templates: $this->templates(rows: []), documents: $documents);

        $this->expectException(exception: \RuntimeException::class);
        $this->expectExceptionMessage(message: 'filinq_preview_unsupported');
        $adapter->preview(templateId: 'tpl-1', dataRefs: []);

    }//end testPreviewWithoutTheMergePreviewIsNamed()


    /**
     * No acting user, no letter: filinq files it in somebody's Files.
     *
     * @return void
     */
    public function testRenderWithoutAUserIsRefused(): void
    {
        $adapter = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: ['content' => 'x']), uid: null);

        $this->expectExceptionMessageMatches(regularExpression: '/^user_required/');
        $adapter->render('tpl-1', [], 'Letter');

    }//end testRenderWithoutAUserIsRefused()


    /**
     * An empty answer from filinq is a failure, not an empty PDF.
     *
     * @return void
     */
    public function testAnEmptyDocumentIsAFailure(): void
    {
        $adapter = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: ['content' => '']));

        $this->expectExceptionMessageMatches(regularExpression: '/^filinq_render_failed/');
        $adapter->render('tpl-1', [], 'Letter');

    }//end testAnEmptyDocumentIsAFailure()



    /**
     * A TemplateSlugResolver stand-in holding the Offerte template under its slug.
     *
     * @return object
     */
    private function slugs(): object
    {
        return new class($this->calls) {


            /**
             * @param \ArrayObject $calls Call log.
             */
            public function __construct(private \ArrayObject $calls)
            {
            }


            /**
             * @param string      $namespace The namespace.
             * @param string      $slug      The slug.
             * @param string|null $tenantId  The tenant.
             *
             * @return array<string, mixed>
             */
            public function resolve(string $namespace, string $slug, ?string $tenantId=null): array
            {
                $this->calls[] = ['resolve', $namespace, $slug];
                if ($namespace === 'pipelinq' && $slug === 'offerte') {
                    return ['id' => '4f1c0d6e-9b2a-4c3d-8e5f-6a7b8c9d0e1f', 'name' => 'Offerte', 'namespace' => 'pipelinq'];
                }

                throw new RuntimeException(message: 'No template found', code: 404);
            }


        };

    }//end slugs()


    /**
     * A template named by its slug is found in pipelinq's namespace through filinq's slug resolver.
     *
     * @spec openspec/specs/record-documents/spec.md#requirement-a-configured-record-type-has-a-document
     *
     * @return void
     */
    public function testFindTemplateResolvesASlugInPipelinqsNamespace(): void
    {
        $adapter = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: []), slugs: $this->slugs());

        $this->assertSame(
            expected: ['id' => '4f1c0d6e-9b2a-4c3d-8e5f-6a7b8c9d0e1f', 'name' => 'Offerte', 'description' => ''],
            actual: $adapter->findTemplate(templateId: 'offerte')
        );
        $this->assertSame(expected: [['resolve', 'pipelinq', 'offerte']], actual: $this->calls->getArrayCopy());

    }//end testFindTemplateResolvesASlugInPipelinqsNamespace()


    /**
     * An unknown slug, or no slug resolver, finds nothing.
     *
     * @return void
     */
    public function testAnUnknownSlugFindsNothing(): void
    {
        $withResolver    = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: []), slugs: $this->slugs());
        $withoutResolver = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: []));

        $this->assertNull(actual: $withResolver->findTemplate(templateId: 'unknown'));
        $this->assertNull(actual: $withoutResolver->findTemplate(templateId: 'offerte'));

    }//end testAnUnknownSlugFindsNothing()


    /**
     * The render hands filinq the lists the template reads beside the record.
     *
     * @return void
     */
    public function testRenderPassesListReferences(): void
    {
        $adapter  = $this->adapter(templates: $this->templates(rows: []), documents: $this->documents(result: ['content' => '%PDF-1.7']));
        $listRefs = [['register' => '7', 'schema' => 'salesQuoteLine', 'filter' => ['quote' => 'q-1'], 'as' => 'lines']];

        $adapter->render(templateId: 'tpl-1', dataRefs: [], filename: 'Offerte', outputMode: 'return', listRefs: $listRefs);

        $this->assertSame(expected: $listRefs, actual: $this->calls[0][3]['listRefs']);

    }//end testRenderPassesListReferences()


}//end class
