<?php

/**
 * Pipelinq TicketFileNames.
 *
 * Reads the names of the files a portal client attached to a ticket, so the
 * conversation can show "schermafbeelding.png" under the post it came with
 * (board conduction/PtTicket). Only the names of the ids the ticket itself
 * lists in `attachmentIds` are read; file ids, paths and contents stay back.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The names of a ticket's own attachments, in the order the ticket lists them.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */
class TicketFileNames {

	/**
	 * OpenRegister's file service, resolved by name at run time.
	 *
	 * @var string
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's file service.
	 * @param LoggerInterface    $logger    Logs a listing that could not be read.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The names of the listed attachments that are stored on the ticket.
	 *
	 * An id the ticket lists but OpenRegister does not hold on that ticket is
	 * left out, so a file of another object never lends its name.
	 *
	 * @param string $ticketId The ticket the files are stored on.
	 * @param mixed  $ids      The ticket's `attachmentIds`.
	 *
	 * @return list<string> The names, in the ticket's order.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
	 */
	public function names(string $ticketId, mixed $ids): array {
		$wanted = $this->idsOf(ids: $ids);
		if ($ticketId === '' || $wanted === []) {
			return [];
		}

		$stored = $this->storedNames(ticketId: $ticketId);
		$names  = [];
		foreach ($wanted as $id) {
			if (($stored[$id] ?? '') !== '') {
				$names[] = $stored[$id];
			}
		}

		return $names;
	}//end names()

	/**
	 * The ids a ticket lists, as non-empty strings, each once.
	 *
	 * @param mixed $ids The ticket's `attachmentIds`.
	 *
	 * @return list<string> The ids.
	 */
	private function idsOf(mixed $ids): array {
		if (is_array($ids) === false) {
			return [];
		}

		$out = [];
		foreach ($ids as $id) {
			if (is_scalar($id) === true && trim((string)$id) !== '') {
				$out[] = trim((string)$id);
			}
		}

		return array_values(array_unique($out));
	}//end idsOf()

	/**
	 * The files OpenRegister holds on a ticket, as id to name.
	 *
	 * @param string $ticketId The ticket.
	 *
	 * @return array<string, string> The names by file id; [] when the listing fails.
	 */
	private function storedNames(string $ticketId): array {
		try {
			$files = (array)$this->container->get(self::FILE_SERVICE)->getFiles($ticketId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq portal: the files of a ticket could not be listed',
				['ticketId' => $ticketId, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return $this->namesById(files: $files);
	}//end storedNames()

	/**
	 * The listing as id to name, leaving out entries without either.
	 *
	 * @param array<mixed> $files The listing.
	 *
	 * @return array<string, string> The names by file id.
	 */
	private function namesById(array $files): array {
		$names = [];
		foreach ($files as $file) {
			[$id, $name] = $this->idAndName(file: $file);
			if ($id !== '' && $name !== '') {
				$names[$id] = $name;
			}
		}

		return $names;
	}//end namesById()

	/**
	 * A listed file's id and name: a file node, or an array with `id` and `title` or `name`.
	 *
	 * @param mixed $file One entry of the listing.
	 *
	 * @return array{0: string, 1: string} The id and the name, '' when absent.
	 */
	private function idAndName(mixed $file): array {
		if (is_object($file) === true
			&& method_exists($file, 'getId') === true
			&& method_exists($file, 'getName') === true
		) {
			return [(string)$file->getId(), trim((string)$file->getName())];
		}

		if (is_array($file) === false) {
			return ['', ''];
		}

		return $this->arrayIdAndName(file: $file);
	}//end idAndName()

	/**
	 * A listed file given as an array: its `id` and its `title` or `name`.
	 *
	 * @param array<mixed> $file One entry of the listing.
	 *
	 * @return array{0: string, 1: string} The id and the name, '' when either is no scalar.
	 */
	private function arrayIdAndName(array $file): array {
		$name = ($file['title'] ?? ($file['name'] ?? ''));
		if (is_scalar($name) === false || is_scalar($file['id'] ?? null) === false) {
			return ['', ''];
		}

		return [(string)$file['id'], trim((string)$name)];
	}//end arrayIdAndName()
}//end class
