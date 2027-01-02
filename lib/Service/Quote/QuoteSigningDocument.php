<?php

/**
 * Pipelinq QuoteSigningDocument.
 *
 * The files a quote's signing works with: the quote's PDF, found among the
 * files on the quote or on its lead, copied into the sender's own Files so
 * filinq can sign it (filinq signs only a document its initiator holds); and
 * the signed copy filinq hands back, stored with the quote.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Pipelinq\Service\Ticket\TicketUploads;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds a quote's PDF for signing and files the signed copy with the quote.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */
class QuoteSigningDocument {

	/**
	 * OpenRegister's file service, looked up when needed (OpenRegister owns object files).
	 *
	 * @var string
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * The folder in the sender's Files that holds the copies sent for signing.
	 *
	 * @var string
	 */
	public const FOLDER = 'Pipelinq/Ondertekening';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  Resolves OpenRegister's file service.
	 * @param IRootFolder        $rootFolder The Nextcloud file tree.
	 * @param LoggerInterface    $logger     Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The quote's PDF, copied into the user's Files, ready for filinq.
	 *
	 * The PDF is the first `.pdf` file on the quote, else on its lead, whose
	 * name holds the quote number; without a number, the first PDF on the quote.
	 *
	 * @param string $quoteId The quote.
	 * @param string $leadId  The quote's lead.
	 * @param string $number  The quote number.
	 * @param string $uid     The user who sends the quote for signing.
	 *
	 * @return File|null The copy in the user's Files, or null when the quote has no PDF.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function copyForSigning(string $quoteId, string $leadId, string $number, string $uid): ?File {
		$pdf = $this->quotePdf(quoteId: $quoteId, quote: ['lead' => $leadId, 'number' => $number]);
		if ($pdf === null) {
			return null;
		}

		$folder = $this->folder(uid: $uid);
		$name   = $folder->getNonExistingName($pdf->getName());

		return $folder->newFile($name, $pdf->getContent());
	}//end copyForSigning()

	/**
	 * The quote's PDF: the first `.pdf` file on the quote, else on its lead,
	 * whose name holds the quote number; without a number, the first PDF on the quote.
	 *
	 * @param string               $quoteId The quote.
	 * @param array<string, mixed> $quote   The quote's data: its `lead` and `number`, each optional.
	 *
	 * @return File|null The PDF, or null when the quote has none.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function quotePdf(string $quoteId, array $quote): ?File {
		$leadId = (string)($quote['lead'] ?? '');
		$number = (string)($quote['number'] ?? '');
		$pdf    = $this->findPdf(objectId: $quoteId, number: $number, anyPdf: true);
		if ($pdf === null && $leadId !== '' && $number !== '') {
			$pdf = $this->findPdf(objectId: $leadId, number: $number, anyPdf: false);
		}

		return $pdf;
	}//end quotePdf()

	/**
	 * Store filinq's signed copy with the quote, under a name no file on the quote has yet.
	 *
	 * @param string $quoteId    The quote.
	 * @param string $registerId The register the quote lives in.
	 * @param string $fileRef    filinq's reference to the signed copy (a Nextcloud file id).
	 *
	 * @return string The stored file's name, or '' when the signed copy could not be read or stored.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TicketUploads::freeName is a pure stateless helper.
	 */
	public function storeSigned(string $quoteId, string $registerId, string $fileRef): string {
		$signed = $this->fileById(fileRef: $fileRef);
		if ($signed === null) {
			return '';
		}

		try {
			$files = $this->container->get(self::FILE_SERVICE);
			$taken = self::names(files: $files->getFiles($quoteId));
			$name  = TicketUploads::freeName(name: self::originalName(name: $signed->getName()), taken: $taken);
			$files->addFile(
				target: new FileTarget(object: $quoteId, registerId: $registerId),
				upload: new FileUpload(fileName: $name, content: $signed->getContent(), share: false)
			);
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: the signed copy of a quote could not be stored', ['quote' => $quoteId, 'exception' => $e->getMessage()]);

			return '';
		}

		return $name;
	}//end storeSigned()

	/**
	 * The first PDF on an object whose name holds the number (or any PDF, when allowed).
	 *
	 * @param string $objectId The object whose files are searched.
	 * @param string $number   The quote number.
	 * @param bool   $anyPdf   Take any PDF when none holds the number.
	 *
	 * @return File|null
	 */
	private function findPdf(string $objectId, string $number, bool $anyPdf): ?File {
		$pdfs = $this->pdfsOf(objectId: $objectId);
		foreach ($pdfs as $pdf) {
			if ($number !== '' && str_contains($pdf->getName(), $number) === true) {
				return $pdf;
			}
		}

		if ($anyPdf === true) {
			return ($pdfs[0] ?? null);
		}

		return null;
	}//end findPdf()

	/**
	 * The PDF files attached to a record, none when the files could not be read.
	 *
	 * @param string $objectId The record.
	 *
	 * @return array<int, File>
	 */
	private function pdfsOf(string $objectId): array {
		$files = $this->filesOf(objectId: $objectId);
		if ($files === null) {
			return [];
		}

		return array_values(
			array_filter(
				$files,
				static fn (mixed $file): bool => $file instanceof File && str_ends_with(strtolower($file->getName()), '.pdf')
			)
		);
	}//end pdfsOf()

	/**
	 * The files attached to a record, or null when they could not be read.
	 *
	 * @param string $objectId The record.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private function filesOf(string $objectId): ?array {
		try {
			return (array) $this->container->get(self::FILE_SERVICE)->getFiles($objectId);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: the files of a record could not be read for signing', ['object' => $objectId, 'exception' => $e->getMessage()]);

			return null;
		}
	}//end filesOf()

	/**
	 * The user's signing folder, made when it is not there yet.
	 *
	 * @param string $uid The user.
	 *
	 * @return Folder
	 */
	private function folder(string $uid): Folder {
		$home = $this->rootFolder->getUserFolder($uid);
		if ($home->nodeExists(self::FOLDER) === true) {
			$node = $home->get(self::FOLDER);
			if ($node instanceof Folder) {
				return $node;
			}
		}

		return $home->newFolder(self::FOLDER);
	}//end folder()

	/**
	 * The file behind filinq's reference, wherever it lives.
	 *
	 * Filinq writes the signed bytes over the document and refers to that
	 * version as `<fileId>:signed:<tag>`; a bare file id is read as well.
	 *
	 * @param string $fileRef The reference.
	 *
	 * @return File|null
	 */
	private function fileById(string $fileRef): ?File {
		$fileId = self::fileIdOf(fileRef: $fileRef);
		if ($fileId === null) {
			return null;
		}

		try {
			$node = $this->rootFolder->getFirstNodeById($fileId);
		} catch (Throwable $e) {
			$node = null;
		}

		if ($node instanceof File) {
			return $node;
		}

		return null;
	}//end fileById()

	/**
	 * The name without the ` (2)` Nextcloud adds to a second copy in the signing folder.
	 *
	 * @param string $name The copy's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public static function originalName(string $name): string {
		return (string) preg_replace('/ \(\d+\)(\.[^.]+)$/', '$1', $name);
	}//end originalName()

	/**
	 * The file id in filinq's reference: `<fileId>:signed:<tag>` or a bare id.
	 *
	 * @param string $fileRef The reference.
	 *
	 * @return integer|null The file id, or null when the reference holds none.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public static function fileIdOf(string $fileRef): ?int {
		if (preg_match('/^(\d+)(?::signed:[0-9a-f]+)?$/', trim($fileRef), $match) !== 1) {
			return null;
		}

		return (int) $match[1];
	}//end fileIdOf()

	/**
	 * The names of the files already on the record.
	 *
	 * @param mixed $files What FileService::getFiles returned.
	 *
	 * @return array<int, string>
	 */
	private static function names(mixed $files): array {
		$names = [];
		foreach ((array) $files as $file) {
			if (is_object($file) === true && method_exists($file, 'getName') === true) {
				$names[] = (string) $file->getName();
			}
		}

		return $names;
	}//end names()
}//end class
