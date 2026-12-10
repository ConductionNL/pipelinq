<?php

/**
 * Unit tests for PortalRequestAttachments.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestServiceInterface;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Portal\PortalRequestAttachments;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A client's file lands on their own request, and only a document, image or
 * plain text within the limits does.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */
class PortalRequestAttachmentsTest extends TestCase {

	/**
	 * A minimal valid PDF.
	 *
	 * @var string
	 */
	private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

	/**
	 * The signed-in account.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNT = ['@self' => ['id' => 'acct-1'], 'linkedContactId' => 'contact-own'];

	/**
	 * The calls OpenRegister's file service received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * The tickets saved, as [id, data].
	 *
	 * @var array<int, array{0: string|null, 1: array<string, mixed>}>
	 */
	private array $saved = [];

	/**
	 * Temp files to remove.
	 *
	 * @var array<int, string>
	 */
	private array $temp = [];

	/**
	 * Remove the temp files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->temp as $path) {
			@unlink($path);
		}
	}//end tearDown()

	/**
	 * A visible request with no attachment stores a PDF on the ticket, tagged,
	 * unshared, and adds its id to the ticket's attachmentIds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAPdfIsStoredOnTheOwnRequestAndNamedOnTheTicket(): void {
		$pdf    = $this->upload(name: 'meterstand.pdf', content: self::PDF);
		$result = $this->build(ticket: ['subject' => 'Lekkage'])->attach(self::ACCOUNT, 'req-own', $pdf);

		$this->assertSame(expected: ['id' => '501', 'name' => 'meterstand.pdf', 'size' => strlen(self::PDF), 'attachmentCount' => 1], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $this->stored);
		$this->assertSame(expected: 'req-own', actual: $this->stored[0]['objectEntity']);
		$this->assertSame(expected: '28', actual: $this->stored[0]['registerId']);
		$this->assertSame(expected: 'meterstand.pdf', actual: $this->stored[0]['fileName']);
		$this->assertSame(expected: self::PDF, actual: $this->stored[0]['content']);
		$this->assertFalse(condition: $this->stored[0]['share']);
		$this->assertSame(expected: [], actual: $this->stored[0]['tags']);
		$this->assertSame(expected: 'req-own', actual: $this->saved[0][0]);
		$this->assertSame(expected: ['501'], actual: $this->saved[0][1]['attachmentIds']);
		$this->assertSame(expected: 'Lekkage', actual: $this->saved[0][1]['subject']);
	}//end testAPdfIsStoredOnTheOwnRequestAndNamedOnTheTicket()

	/**
	 * A request the account may not see is "not found", and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAnotherClientsRequestIsNotFoundAndNothingIsStored(): void {
		$this->assertRefused(
			code: 'notFound',
			status: 404,
			call: fn () => $this->build(ticket: ['subject' => 'x'], visible: false)
				->attach(self::ACCOUNT, 'req-other', $this->upload(name: 'a.pdf', content: self::PDF))
		);
	}//end testAnotherClientsRequestIsNotFoundAndNothingIsStored()

	/**
	 * A script named `.pdf`, an HTML page and an unknown extension are refused
	 * on their content or name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAFileThatIsNotADocumentImageOrTextIsRefused(): void {
		$cases = [
			['factuur.pdf', "#!/bin/sh\nrm -rf /\n"],
			['pagina.html', '<html><script>alert(1)</script></html>'],
			['setup.exe', self::PDF],
		];
		foreach ($cases as [$name, $content]) {
			$this->assertRefused(
				code: 'fileTypeNotAllowed',
				status: 415,
				call: fn () => $this->build(ticket: [])->attach(self::ACCOUNT, 'req-own', $this->upload(name: $name, content: $content))
			);
		}
	}//end testAFileThatIsNotADocumentImageOrTextIsRefused()

	/**
	 * A file over 25 MB, one PHP cut off for its size, no file and an empty
	 * file are refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAFileTooLargeMissingOrEmptyIsRefused(): void {
		$big = $this->upload(name: 'groot.pdf', content: self::PDF . str_repeat('0', PortalRequestAttachments::MAX_BYTES));
		$this->assertRefused(code: 'fileTooLarge', status: 413, call: fn () => $this->build(ticket: [])->attach(self::ACCOUNT, 'req-own', $big));
		$this->assertRefused(
			code: 'fileTooLarge',
			status: 413,
			call: fn () => $this->build(ticket: [])
				->attach(self::ACCOUNT, 'req-own', ['name' => 'x.pdf', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0])
		);
		$this->assertRefused(code: 'missingFile', status: 400, call: fn () => $this->build(ticket: [])->attach(self::ACCOUNT, 'req-own', []));
		$empty = $this->upload(name: 'leeg.txt', content: '');
		$this->assertRefused(code: 'emptyFile', status: 400, call: fn () => $this->build(ticket: [])->attach(self::ACCOUNT, 'req-own', $empty));
	}//end testAFileTooLargeMissingOrEmptyIsRefused()

	/**
	 * A request already carrying ten files takes no eleventh.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testTheEleventhFileIsRefused(): void {
		$ticket = ['attachmentIds' => array_map('strval', range(1, PortalRequestAttachments::MAX_FILES))];
		$pdf = $this->upload(name: 'a.pdf', content: self::PDF);
		$this->assertRefused(code: 'tooManyFiles', status: 422, call: fn () => $this->build(ticket: $ticket)->attach(self::ACCOUNT, 'req-own', $pdf));
	}//end testTheEleventhFileIsRefused()

	/**
	 * When OpenRegister cannot store the file, the client is told, and the
	 * ticket is not changed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testAStoreFailureLeavesTheTicketAsItWas(): void {
		$this->assertRefused(
			code: 'attachFailed',
			status: 500,
			call: fn () => $this->build(ticket: [], storeFails: true)->attach(self::ACCOUNT, 'req-own', $this->upload(name: 'a.pdf', content: self::PDF))
		);
	}//end testAStoreFailureLeavesTheTicketAsItWas()

	/**
	 * A client's file never replaces one already on the request: a name the
	 * ticket carries (whatever its case) gets the first free number.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testANameAlreadyOnTheRequestGetsANumber(): void {
		$pdf    = $this->upload(name: 'besluit.pdf', content: self::PDF);
		$result = $this->build(ticket: [], onTicket: ['Besluit.pdf', 'besluit (2).pdf'])->attach(self::ACCOUNT, 'req-own', $pdf);

		$this->assertSame(expected: 'besluit (3).pdf', actual: $result['name']);
		$this->assertSame(expected: 'besluit (3).pdf', actual: $this->stored[0]['fileName']);
		$this->assertSame(expected: 'foto.png', actual: PortalRequestAttachments::freeName(name: 'foto.png', taken: ['besluit.pdf']));
		$this->assertSame(expected: 'README (2)', actual: PortalRequestAttachments::freeName(name: 'README', taken: ['readme']));
	}//end testANameAlreadyOnTheRequestGetsANumber()

	/**
	 * A file listed as a row is read by its title, else its name.
	 *
	 * @return void
	 */
	public function testAFileListedAsARowIsReadByTitleThenName(): void {
		$pdf    = $this->upload(name: 'besluit.pdf', content: self::PDF);
		$result = $this->build(ticket: [], onTicket: [['title' => 'besluit.pdf', 'name' => 'x.pdf'], ['name' => 'besluit (2).pdf']])
			->attach(self::ACCOUNT, 'req-own', $pdf);

		$this->assertSame(expected: 'besluit (3).pdf', actual: $result['name']);
	}//end testAFileListedAsARowIsReadByTitleThenName()

	/**
	 * The stored name has no path, no control characters and no trailing dots,
	 * and keeps its extension when shortened.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public function testTheStoredNameIsSafe(): void {
		$this->assertSame(expected: 'passwd.txt', actual: PortalRequestAttachments::safeName(name: '../../etc/passwd.txt'));
		$this->assertSame(expected: 'brief.pdf', actual: PortalRequestAttachments::safeName(name: 'C:\\Users\\henk\\brief.pdf'));
		$this->assertSame(expected: 'ab.pdf', actual: PortalRequestAttachments::safeName(name: "a\x00b.pdf"));
		$this->assertSame(expected: 'bijlage', actual: PortalRequestAttachments::safeName(name: ' .. '));
		$long = PortalRequestAttachments::safeName(name: str_repeat('a', 300) . '.pdf');
		$this->assertSame(expected: 200, actual: mb_strlen($long));
		$this->assertStringEndsWith(suffix: '.pdf', string: $long);
	}//end testTheStoredNameIsSafe()

	/**
	 * A reply's file is checked as a request's file is: the safe name and the
	 * content of a PDF, a refusal for anything else; nothing stored or saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function testAFileIsCheckedWithoutStoringIt(): void {
		$service = $this->build(ticket: []);

		$this->assertSame(
			expected: ['brief.pdf', self::PDF],
			actual: $service->checkedFile(upload: $this->upload(name: '../../brief.pdf', content: self::PDF))
		);
		$this->assertSame(expected: [], actual: $this->stored);

		$this->assertRefused(
			code: 'fileTypeNotAllowed',
			status: 415,
			call: fn () => $service->checkedFile(upload: $this->upload(name: 'setup.exe', content: self::PDF))
		);
	}//end testAFileIsCheckedWithoutStoringIt()

	/**
	 * A checked file is stored on the ticket named, unshared, under a free name;
	 * the ticket itself is not saved here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function testACheckedFileIsStoredOnTheNamedTicket(): void {
		$result = $this->build(ticket: [], onTicket: ['foto.jpg'])->storeOn(ticketId: 'reply-1', register: '28', name: 'foto.jpg', content: 'bytes');

		$this->assertSame(expected: ['501', 'foto (2).jpg'], actual: $result);
		$this->assertSame(expected: 'reply-1', actual: $this->stored[0]['objectEntity']);
		$this->assertSame(expected: '28', actual: $this->stored[0]['registerId']);
		$this->assertFalse(condition: $this->stored[0]['share']);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testACheckedFileIsStoredOnTheNamedTicket()

	/**
	 * Build the service over a ticket.
	 *
	 * @param array<string, mixed> $ticket     The ticket the reader holds.
	 * @param bool                 $visible    Whether the account may see it.
	 * @param bool                 $storeFails Whether OpenRegister's file service throws.
	 * @param array<int, mixed>    $onTicket   The names of the files already on the ticket (or rows as arrays).
	 *
	 * @return PortalRequestAttachments
	 */
	private function build(array $ticket, bool $visible = true, bool $storeFails = false, array $onTicket = []): PortalRequestAttachments {
		$this->stored = [];
		$this->saved = [];

		$requests = $this->createMock(originalClassName: PortalRequestServiceInterface::class);
		$detail = null;
		if ($visible === true) {
			$detail = ['id' => 'req-own'];
		}

		$requests->method('getDetailForAccount')->willReturn($detail);

		$reader = $this->createMock(originalClassName: MainRegisterReader::class);
		$reader->method('find')->willReturn($ticket + ['@self' => ['id' => 'req-own', 'register' => '28']]);
		$reader->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id = null): array {
				$this->saved[] = [$id, $data];
				return $data;
			}
		);

		$test = $this;
		$fileService = new class($test, $storeFails, $onTicket) {
			/**
			 * @param PortalRequestAttachmentsTest $test  The test, which records the calls.
			 * @param bool                         $fails Whether to throw.
			 * @param array<int, mixed>            $names The names (or file rows) already on the object.
			 */
			public function __construct(private PortalRequestAttachmentsTest $test, private bool $fails, private array $names) {
			}

			/**
			 * OpenRegister's file listing: nodes with a name.
			 *
			 * @param string $object The object id.
			 *
			 * @return array<int, object|array<string, string>> The files.
			 */
			public function getFiles(string $object): array {
				return array_map(
					static function (string|array $name): object|array {
						if (is_array($name) === true) {
							return $name;
						}

						return new class($name) {
							/**
							 * @param string $name The name.
							 */
							public function __construct(private string $name) {
							}

							/**
							 * @return string The name.
							 */
							public function getName(): string {
								return $this->name;
							}
						};
					},
					$this->names
				);
			}

			/**
			 * OpenRegister's published addFile contract.
			 *
			 * @param string        $objectEntity The object id.
			 * @param string        $registerId   The register the object lives in.
			 * @param string        $fileName     The name.
			 * @param string        $content      The content.
			 * @param bool          $share        Whether to share.
			 * @param array<string> $tags         The tags.
			 *
			 * @return object The file.
			 */
			public function addFile(string $objectEntity, string $registerId, string $fileName, string $content, bool $share, array $tags): object {
				if ($this->fails === true) {
					throw new RuntimeException('disk full');
				}

				$this->test->record(call: compact('objectEntity', 'registerId', 'fileName', 'content', 'share', 'tags'));
				return new class {
					/**
					 * @return int The file id.
					 */
					public function getId(): int {
						return 501;
					}
				};
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\\OpenRegister\\Service\\FileService')->willReturn($fileService);

		return new PortalRequestAttachments(
			requests: $requests,
			reader: $reader,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end build()

	/**
	 * Record one call to the file service.
	 *
	 * @param array<string, mixed> $call The arguments.
	 *
	 * @return void
	 */
	public function record(array $call): void {
		$this->stored[] = $call;
	}//end record()

	/**
	 * An upload descriptor over a temp file with this content.
	 *
	 * @param string $name    The browser's file name.
	 * @param string $content The content.
	 *
	 * @return array<string, mixed>
	 */
	private function upload(string $name, string $content): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'pqatt');
		file_put_contents($path, $content);
		$this->temp[] = $path;
		return ['name' => $name, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
	}//end upload()

	/**
	 * Assert the call is refused with this code and status, and stores and saves nothing.
	 *
	 * @param string   $code   The error code.
	 * @param int      $status The HTTP status.
	 * @param callable $call   The call.
	 *
	 * @return void
	 */
	private function assertRefused(string $code, int $status, callable $call): void {
		try {
			$call();
			$this->fail(message: 'Expected a refusal ' . $code);
		} catch (PortalException $e) {
			$this->assertSame(expected: $code, actual: $e->getErrorCode());
			$this->assertSame(expected: $status, actual: $e->getStatus());
		}

		$this->assertSame(expected: [], actual: $this->stored);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end assertRefused()
}//end class
