<?php

/**
 * Pipelinq PortalRequestAttachments.
 *
 * A client attaches a file to a request they filed in the portal. The file is
 * stored on the request ticket itself, in OpenRegister's file store, so the
 * handler finds it with the ticket's other files, and its id is added to the
 * ticket's `attachmentIds`. A client can only attach to a request they may
 * see; at most 25 MB a file and ten files a request, and only documents,
 * images and plain text, checked on the file's content as well as its name.
 * A name already on the ticket gets a number, so no file is ever replaced.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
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

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalRequestAttachmentsInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestServiceInterface;
use OCP\AppFramework\Http;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use finfo;
use Throwable;

/**
 * Stores a portal client's file on their own request.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
 */
class PortalRequestAttachments implements PortalRequestAttachmentsInterface {

	/**
	 * Largest file a client may attach, in bytes (25 MB).
	 *
	 * @var int
	 */
	public const MAX_BYTES = (25 * 1024 * 1024);

	/**
	 * Most files one request may carry.
	 *
	 * @var int
	 */
	public const MAX_FILES = 10;

	/**
	 * Longest file name kept, in characters.
	 *
	 * @var int
	 */
	private const MAX_NAME_LENGTH = 200;

	/**
	 * The schema a request lives in.
	 *
	 * @var string
	 */
	private const SCHEMA = 'ticket';

	/**
	 * OpenRegister's file service, resolved by name at run time.
	 *
	 * @var string
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * What a file's name may say it is, and what its content must then be.
	 *
	 * The content is detected, never taken from the browser: a script renamed
	 * to `.pdf` is refused because its content is not a PDF. Office files are
	 * zip or OLE containers, which is what a detector reads them as.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const ALLOWED = [
		'pdf' => ['application/pdf'],
		'png' => ['image/png'],
		'jpg' => ['image/jpeg'],
		'jpeg' => ['image/jpeg'],
		'gif' => ['image/gif'],
		'webp' => ['image/webp'],
		'heic' => ['image/heic', 'image/heif'],
		'txt' => ['text/plain'],
		'csv' => ['text/plain', 'text/csv'],
		'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
		'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
		'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
		'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
		'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
		'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
		'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
		'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
	];

	/**
	 * Constructor.
	 *
	 * @param PortalRequestServiceInterface $requests  Which requests the account may see.
	 * @param MainRegisterReader            $reader    The main-register reader/writer.
	 * @param ContainerInterface            $container Resolves OpenRegister's file service.
	 * @param LoggerInterface               $logger    The logger.
	 */
	public function __construct(
		private PortalRequestServiceInterface $requests,
		private MainRegisterReader $reader,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Attach one uploaded file to a request the account may see.
	 *
	 * @param array<string, mixed> $account   The authenticated portal account.
	 * @param string               $requestId The request (ticket) id.
	 * @param array<string, mixed> $upload    PHP's upload descriptor `{name, tmp_name, error, size}`.
	 *
	 * @return array{id: string, name: string, size: int, attachmentCount: int} The stored attachment.
	 *
	 * @throws PortalException When the request is not visible or the file is refused.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	#[Override]
	public function attach(array $account, string $requestId, array $upload): array {
		$ticket = $this->visibleTicket(account: $account, requestId: $requestId);
		$ids    = $this->attachmentIds(ticket: $ticket);
		if (count($ids) >= self::MAX_FILES) {
			throw new PortalException(
				Http::STATUS_UNPROCESSABLE_ENTITY,
				'tooManyFiles',
				sprintf('Een aanvraag kan maximaal %d bijlagen hebben.', self::MAX_FILES)
			);
		}

		[$name, $content] = $this->checkedFile(upload: $upload);

		$register        = (string)($ticket['@self']['register'] ?? '');
		[$fileId, $name] = $this->store(target: [$requestId, $register], name: $name, content: $content);

		$ids[] = $fileId;
		$ticket['attachmentIds'] = $ids;
		$this->reader->save(self::SCHEMA, $ticket, $requestId);

		return ['id' => $fileId, 'name' => $name, 'size' => strlen($content), 'attachmentCount' => count($ids)];
	}//end attach()

	/**
	 * An uploaded file that may be stored: its safe name and its content.
	 * The same checks as a file on a request: it arrived whole, it is not
	 * empty or too large, and it is a document, image or plain text.
	 *
	 * @param array<string, mixed> $upload PHP's upload descriptor `{name, tmp_name, error, size}`.
	 *
	 * @return array{0: string, 1: string} The safe name and the content.
	 *
	 * @throws PortalException When no file arrived or it is refused.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function checkedFile(array $upload): array {
		$content = $this->content(upload: $upload);
		$name    = self::safeName(name: (string)($upload['name'] ?? ''));
		$this->assertAllowed(name: $name, content: $content);

		return [$name, $content];
	}//end checkedFile()

	/**
	 * Store a checked file on a ticket, under a name no file on it has yet.
	 *
	 * @param string $ticketId The ticket id.
	 * @param string $register The register the ticket lives in.
	 * @param string $name     The safe file name.
	 * @param string $content  The content.
	 *
	 * @return array{0: string, 1: string} The stored file's id and name.
	 *
	 * @throws PortalException When it could not be stored.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
	 */
	public function storeOn(string $ticketId, string $register, string $name, string $content): array {
		return $this->store(target: [$ticketId, $register], name: $name, content: $content);
	}//end storeOn()

	/**
	 * A file name that is safe to store: no path, no control characters, not too long.
	 *
	 * @param string $name The name the browser sent.
	 *
	 * @return string The name to store, `bijlage` when nothing is left.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public static function safeName(string $name): string {
		$name = str_replace('\\', '/', $name);
		$name = basename($name);
		$name = (string)preg_replace('/[\x00-\x1F\x7F]+/u', '', $name);
		$name = trim($name, " .\t");
		if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
			$extension = pathinfo($name, PATHINFO_EXTENSION);
			$keep      = (self::MAX_NAME_LENGTH - mb_strlen($extension) - 1);
			$name      = (mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, $keep) . '.' . $extension);
		}

		if ($name === '') {
			return 'bijlage';
		}

		return $name;
	}//end safeName()

	/**
	 * The name itself when no file on the request has it yet, else the first
	 * free `name (2).ext`, `name (3).ext`, ... OpenRegister replaces a file of
	 * the same name, so a client must never land on a name already taken:
	 * that could be a document the handler put on the request.
	 *
	 * @param string             $name  The safe name.
	 * @param array<int, string> $taken The names of the request's files.
	 *
	 * @return string A name no file on the request has.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-files-a-request-in-the-portal-and-follows-it
	 */
	public static function freeName(string $name, array $taken): string {
		$taken = array_map('mb_strtolower', $taken);
		if (in_array(mb_strtolower($name), $taken, true) === false) {
			return $name;
		}

		$extension = pathinfo($name, PATHINFO_EXTENSION);
		$base      = pathinfo($name, PATHINFO_FILENAME);
		$suffix    = '';
		if ($extension !== '') {
			$suffix = '.' . $extension;
		}

		$number = 2;
		do {
			$candidate = $base . ' (' . $number . ')' . $suffix;
			$number++;
		} while (in_array(mb_strtolower($candidate), $taken, true) === true);

		return $candidate;
	}//end freeName()

	/**
	 * The ticket, when it is a request the account may see.
	 *
	 * @param array<string, mixed> $account   The account.
	 * @param string               $requestId The request id.
	 *
	 * @return array<string, mixed> The ticket.
	 *
	 * @throws PortalException When it is not visible to the account.
	 */
	private function visibleTicket(array $account, string $requestId): array {
		$visible = $this->requests->getDetailForAccount(account: $account, requestId: $requestId, exposeAssigneeName: false);
		$ticket  = null;
		if ($visible !== null) {
			$ticket = $this->reader->find(self::SCHEMA, $requestId);
		}

		if ($ticket === null) {
			throw new PortalException(Http::STATUS_NOT_FOUND, 'notFound', 'Niet gevonden.');
		}

		return $ticket;
	}//end visibleTicket()

	/**
	 * The ticket's attachment ids.
	 *
	 * @param array<string, mixed> $ticket The ticket.
	 *
	 * @return array<int, string> The ids.
	 */
	private function attachmentIds(array $ticket): array {
		$ids = [];
		foreach ((array)($ticket['attachmentIds'] ?? []) as $id) {
			if (is_scalar($id) === true && (string)$id !== '') {
				$ids[] = (string)$id;
			}
		}

		return $ids;
	}//end attachmentIds()

	/**
	 * The uploaded file's content, when an upload arrived whole and within the size limit.
	 *
	 * @param array<string, mixed> $upload The upload descriptor.
	 *
	 * @return string The content.
	 *
	 * @throws PortalException When no file arrived or it is too large.
	 */
	private function content(array $upload): string {
		$path = $this->uploadedPath(upload: $upload);
		$size = (int)filesize($path);
		if ($size > self::MAX_BYTES) {
			throw self::tooLarge(bytes: $size);
		}

		$content = (string)file_get_contents($path);
		if ($content === '') {
			throw new PortalException(Http::STATUS_BAD_REQUEST, 'emptyFile', 'Dit bestand is leeg.');
		}

		return $content;
	}//end content()

	/**
	 * The path of an upload that arrived whole.
	 *
	 * @param array<string, mixed> $upload The upload descriptor.
	 *
	 * @return string The readable temporary path.
	 *
	 * @throws PortalException When the upload was over PHP's size limit or no file arrived.
	 */
	private function uploadedPath(array $upload): string {
		$error = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
		if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) === true) {
			throw self::tooLarge(bytes: (int)($upload['size'] ?? 0));
		}

		$path = (string)($upload['tmp_name'] ?? '');
		if ($error !== UPLOAD_ERR_OK || $path === '' || is_readable($path) === false) {
			throw new PortalException(Http::STATUS_BAD_REQUEST, 'missingFile', 'Kies een bestand.');
		}

		return $path;
	}//end uploadedPath()

	/**
	 * Refuse a file whose name or content is not a document, image or plain text.
	 *
	 * @param string $name    The safe file name.
	 * @param string $content The content.
	 *
	 * @return void
	 *
	 * @throws PortalException When the file is not allowed.
	 */
	private function assertAllowed(string $name, string $content): void {
		$extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
		$allowed   = (self::ALLOWED[$extension] ?? []);
		$detected  = strtolower((string)(new finfo(FILEINFO_MIME_TYPE))->buffer($content));
		if (in_array($detected, array_map('strtolower', $allowed), true) === true) {
			return;
		}

		throw new PortalException(
			Http::STATUS_UNSUPPORTED_MEDIA_TYPE,
			'fileTypeNotAllowed',
			'Dit soort bestand kan niet worden toegevoegd. Kies een pdf, een afbeelding, een tekstbestand of een kantoordocument.'
		);
	}//end assertAllowed()

	/**
	 * Store the file on the ticket in OpenRegister's file store, under a name
	 * no file on the ticket has yet.
	 *
	 * Tags are not set: OpenRegister cannot create a tag for a caller without
	 * a Nextcloud user, which a portal client is not.
	 *
	 * @param array{0: string, 1: string} $target  The ticket id and the register it lives in.
	 * @param string                      $name    The file name.
	 * @param string                      $content The content.
	 *
	 * @return array{0: string, 1: string} The stored file's id and name.
	 *
	 * @throws PortalException When it could not be stored.
	 */
	private function store(array $target, string $name, string $content): array {
		[$requestId, $register] = $target;
		$fileId = '';
		try {
			[$fileId, $name] = $this->addFile(requestId: $requestId, register: $register, name: $name, content: $content);
		} catch (Throwable $e) {
			$this->logger->error(
				'Pipelinq portal: an attachment could not be stored',
				['requestId' => $requestId, 'exception' => $e->getMessage()]
			);
		}

		if ($fileId === '' || $fileId === '0') {
			throw new PortalException(
				Http::STATUS_INTERNAL_SERVER_ERROR,
				'attachFailed',
				'Het bestand kon niet worden opgeslagen. Probeer het later opnieuw.'
			);
		}

		return [$fileId, $name];
	}//end store()

	/**
	 * Add the file to the ticket under a free name.
	 *
	 * @param string $requestId The ticket id.
	 * @param string $register  The register it lives in.
	 * @param string $name      The file name.
	 * @param string $content   The content.
	 *
	 * @return array{0: string, 1: string} The stored file's id and the name it got.
	 */
	private function addFile(string $requestId, string $register, string $name, string $content): array {
		$files = $this->container->get(self::FILE_SERVICE);
		$name  = self::freeName(name: $name, taken: $this->namesOn(files: $files->getFiles($requestId)));
		$file  = $files->addFile(
			objectEntity: $requestId,
			registerId: $register,
			fileName: $name,
			content: $content,
			share: false,
			tags: []
		);

		return [(string)$file->getId(), $name];
	}//end addFile()

	/**
	 * The names of the files OpenRegister lists on an object.
	 *
	 * @param mixed $files The listing: file nodes, or arrays with a `title` or `name`.
	 *
	 * @return array<int, string> The names.
	 */
	private function namesOn(mixed $files): array {
		$names = [];
		foreach ((array)$files as $file) {
			if (is_object($file) === true && method_exists($file, 'getName') === true) {
				$names[] = (string)$file->getName();
				continue;
			}

			if (is_array($file) === true) {
				$names[] = (string)($file['title'] ?? $file['name'] ?? '');
			}
		}

		return $names;
	}//end namesOn()

	/**
	 * The too-large refusal, naming the file's size.
	 *
	 * @param int $bytes The file's size, 0 or less when the server cut the upload off unread.
	 *
	 * @return PortalException The refusal.
	 */
	private static function tooLarge(int $bytes): PortalException {
		$message = 'Bestand mag maximaal 25 MB zijn.';
		if ($bytes > self::MAX_BYTES) {
			$message .= sprintf(' Dit bestand is %d MB.', (int)ceil((float)$bytes / 1048576.0));
		}

		return new PortalException(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, 'fileTooLarge', $message);
	}//end tooLarge()
}//end class
