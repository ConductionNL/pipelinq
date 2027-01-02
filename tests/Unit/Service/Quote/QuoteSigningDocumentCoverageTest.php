<?php

/**
 * Coverage tests for QuoteSigningDocument's file handling.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Finding the quote's PDF, copying it for signing and storing the signed copy.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteSigningDocument::class)]
#[UsesClass(\OCA\Pipelinq\Service\Ticket\TicketUploads::class)]
class QuoteSigningDocumentCoverageTest extends TestCase {

	/**
	 * Container mock.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Root folder mock.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $rootFolder;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fake file service: files per object id, and the files added.
	 *
	 * @var object
	 */
	private object $fileService;

	/**
	 * Set up mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container   = $this->createMock(ContainerInterface::class);
		$this->rootFolder  = $this->createMock(IRootFolder::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->fileService = new class {
			/** @var array<string, mixed> */
			public array $files = [];
			/** @var array<int, array<string, mixed>> */
			public array $added = [];
			public bool $failAdd = false;

			/**
			 * @param string $id Object id.
			 *
			 * @return mixed
			 */
			public function getFiles(string $id): mixed {
				return $this->files[$id] ?? [];
			}

			/**
			 * @param FileTarget $target The object.
			 * @param FileUpload $upload The file.
			 *
			 * @return void
			 */
			public function addFile(FileTarget $target, FileUpload $upload): void {
				$args = ['objectEntity' => $target->object, 'registerId' => $target->registerId, 'fileName' => $upload->fileName, 'content' => $upload->content, 'share' => $upload->share, 'tags' => $upload->tags];
				if ($this->failAdd === true) {
					throw new RuntimeException('disk full');
				}

				$this->added[] = $args;
			}
		};
		$this->container->method('get')->willReturn($this->fileService);
	}//end setUp()

	/**
	 * A File mock with a name and content.
	 *
	 * @param string $name    Name.
	 * @param string $content Content.
	 *
	 * @return File&MockObject
	 */
	private function file(string $name, string $content = 'bytes'): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getContent')->willReturn($content);

		return $file;
	}//end file()

	/**
	 * The service.
	 *
	 * @return QuoteSigningDocument
	 */
	private function service(): QuoteSigningDocument {
		return new QuoteSigningDocument(container: $this->container, rootFolder: $this->rootFolder, logger: $this->logger);
	}//end service()

	/**
	 * A home folder whose signing folder exists (or not) and accepts a new file.
	 *
	 * @param bool $exists Whether the signing folder already exists.
	 *
	 * @return Folder&MockObject The signing folder.
	 */
	private function signingFolder(bool $exists): Folder&MockObject {
		$signing = $this->createMock(Folder::class);
		$signing->method('getNonExistingName')->willReturnCallback(static fn (string $n): string => 'copy-' . $n);
		$home = $this->createMock(Folder::class);
		$home->expects($this->once())->method('nodeExists')->with(QuoteSigningDocument::FOLDER)->willReturn($exists);
		if ($exists === true) {
			$home->method('get')->willReturn($signing);
			$home->expects($this->never())->method('newFolder');
		} else {
			$home->expects($this->once())->method('newFolder')->with(QuoteSigningDocument::FOLDER)->willReturn($signing);
		}

		$this->rootFolder->expects($this->once())->method('getUserFolder')->with('alice')->willReturn($home);

		return $signing;
	}//end signingFolder()

	/**
	 * The quote's PDF with the number wins over other PDFs and non-PDF files, and lands in an existing folder.
	 *
	 * @return void
	 */
	public function testCopiesTheNumberedPdfOnTheQuote(): void {
		$this->fileService->files['q1'] = [
			$this->file('notes.txt'),
			'not-a-file',
			$this->file('Other.PDF', 'other'),
			$this->file('Offerte OFF-7.pdf', 'pdf-bytes'),
		];
		$signing = $this->signingFolder(exists: true);
		$copy    = $this->createMock(File::class);
		$signing->expects($this->once())->method('newFile')->with('copy-Offerte OFF-7.pdf', 'pdf-bytes')->willReturn($copy);

		$this->assertSame($copy, $this->service()->copyForSigning(quoteId: 'q1', leadId: 'l1', number: 'OFF-7', uid: 'alice'));
	}//end testCopiesTheNumberedPdfOnTheQuote()

	/**
	 * Without a numbered PDF the first PDF on the quote is taken; a missing folder is made.
	 *
	 * @return void
	 */
	public function testTakesAnyPdfOnTheQuoteAndMakesTheFolder(): void {
		$this->fileService->files['q1'] = [$this->file('a.pdf', 'A'), $this->file('b.pdf', 'B')];
		$signing = $this->signingFolder(exists: false);
		$copy    = $this->createMock(File::class);
		$signing->expects($this->once())->method('newFile')->with('copy-a.pdf', 'A')->willReturn($copy);

		$this->assertSame($copy, $this->service()->copyForSigning(quoteId: 'q1', leadId: '', number: '', uid: 'alice'));
	}//end testTakesAnyPdfOnTheQuoteAndMakesTheFolder()

	/**
	 * A signing path that is a file, not a folder, is replaced by a new folder.
	 *
	 * @return void
	 */
	public function testAFileInTheFoldersPlaceMakesANewFolder(): void {
		$this->fileService->files['q1'] = [$this->file('a.pdf', 'A')];
		$signing = $this->createMock(Folder::class);
		$signing->method('getNonExistingName')->willReturnArgument(0);
		$copy = $this->createMock(File::class);
		$signing->method('newFile')->willReturn($copy);
		$home = $this->createMock(Folder::class);
		$home->method('nodeExists')->willReturn(true);
		$home->method('get')->willReturn($this->createMock(File::class));
		$home->expects($this->once())->method('newFolder')->willReturn($signing);
		$this->rootFolder->method('getUserFolder')->willReturn($home);

		$this->assertSame($copy, $this->service()->copyForSigning(quoteId: 'q1', leadId: '', number: '', uid: 'alice'));
	}//end testAFileInTheFoldersPlaceMakesANewFolder()

	/**
	 * With no PDF on the quote, the lead's numbered PDF is used; the lead's un-numbered PDFs are not.
	 *
	 * @return void
	 */
	public function testFallsBackToTheLeadsNumberedPdf(): void {
		$this->fileService->files['l1'] = [$this->file('random.pdf', 'R'), $this->file('OFF-9 signed.pdf', 'L')];
		$signing = $this->signingFolder(exists: true);
		$copy    = $this->createMock(File::class);
		$signing->expects($this->once())->method('newFile')->with('copy-OFF-9 signed.pdf', 'L')->willReturn($copy);

		$this->assertSame($copy, $this->service()->copyForSigning(quoteId: 'q1', leadId: 'l1', number: 'OFF-9', uid: 'alice'));
	}//end testFallsBackToTheLeadsNumberedPdf()

	/**
	 * The lead's PDFs without the number do not count: no PDF, no copy.
	 *
	 * @return void
	 */
	public function testNoPdfGivesNull(): void {
		$this->fileService->files['l1'] = [$this->file('random.pdf')];
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->assertNull($this->service()->copyForSigning(quoteId: 'q1', leadId: 'l1', number: 'OFF-9', uid: 'alice'));
	}//end testNoPdfGivesNull()

	/**
	 * Files that cannot be read are logged and give no PDF.
	 *
	 * @return void
	 */
	public function testUnreadableFilesGiveNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no openregister'));
		$this->logger->expects($this->once())->method('warning');

		$service = new QuoteSigningDocument(container: $container, rootFolder: $this->rootFolder, logger: $this->logger);
		$this->assertNull($service->copyForSigning(quoteId: 'q1', leadId: '', number: 'X', uid: 'alice'));
	}//end testUnreadableFilesGiveNull()

	/**
	 * The signed copy is stored under its original name, made free among the quote's files.
	 *
	 * @return void
	 */
	public function testStoresTheSignedCopyUnderAFreeName(): void {
		$this->rootFolder->expects($this->once())->method('getFirstNodeById')->with(301)->willReturn($this->file('Offerte OFF-7 (2).pdf', 'signed'));
		$this->fileService->files['q1'] = [$this->file('Offerte OFF-7.pdf'), 'junk'];

		$name = $this->service()->storeSigned(quoteId: 'q1', registerId: 'r1', fileRef: '301:signed:abc');

		$this->assertSame('Offerte OFF-7 (2).pdf', $name);
		$this->assertCount(1, $this->fileService->added);
		$this->assertSame('q1', $this->fileService->added[0]['objectEntity']);
		$this->assertSame('r1', $this->fileService->added[0]['registerId']);
		$this->assertSame('Offerte OFF-7 (2).pdf', $this->fileService->added[0]['fileName']);
		$this->assertSame('signed', $this->fileService->added[0]['content']);
		$this->assertFalse($this->fileService->added[0]['share']);
	}//end testStoresTheSignedCopyUnderAFreeName()

	/**
	 * A store failure is logged and gives ''.
	 *
	 * @return void
	 */
	public function testAStoreFailureGivesEmpty(): void {
		$this->rootFolder->method('getFirstNodeById')->willReturn($this->file('x.pdf'));
		$this->fileService->failAdd = true;
		$this->logger->expects($this->once())->method('error');

		$this->assertSame('', $this->service()->storeSigned(quoteId: 'q1', registerId: 'r1', fileRef: '301'));
	}//end testAStoreFailureGivesEmpty()

	/**
	 * A bad reference, a lookup error or a non-file node gives '' without touching the file service.
	 *
	 * @return void
	 */
	public function testAnUnreadableSignedCopyGivesEmpty(): void {
		$this->rootFolder->method('getFirstNodeById')->willReturnCallback(
			function (int $id) {
				if ($id === 1) {
					throw new RuntimeException('gone');
				}

				return $this->createMock(Folder::class);
			}
		);
		$this->container->expects($this->never())->method('get');

		$service = $this->service();
		$this->assertSame('', $service->storeSigned(quoteId: 'q1', registerId: 'r1', fileRef: 'nope'));
		$this->assertSame('', $service->storeSigned(quoteId: 'q1', registerId: 'r1', fileRef: '1'));
		$this->assertSame('', $service->storeSigned(quoteId: 'q1', registerId: 'r1', fileRef: '2'));
	}//end testAnUnreadableSignedCopyGivesEmpty()
}//end class
