<?php

/**
 * Pipelinq ContractDocuments.
 *
 * The papers an organisation may open on one of its contracts.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The papers an organisation may open on one of its contracts: the files on
 * the contract that Conduction released (published in OpenRegister, which is
 * a share), such as the signed contract, the service level agreement and the
 * processing agreement. An unreleased working file on the same contract is
 * never listed. Portaliq calls this only after it proved the contract is the
 * organisation's, never sends the `file` reference to the browser and streams
 * only an entry this returned.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
 */
final class ContractDocuments {

	/**
	 * OpenRegister's file service, resolved by name at run time.
	 *
	 * @var string
	 */
	private const FILE_SERVICE = 'OCA\\OpenRegister\\Service\\FileService';

	/**
	 * The register and schema the contracts live in.
	 *
	 * @var string
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * The contract schema.
	 *
	 * @var string
	 */
	private const SCHEMA = 'salesContract';

	/**
	 * The folder a paper is shown in (board conduction/PtDocuments 'Mappen'),
	 * by the words its file name holds, in this order; the first match wins
	 * and any other paper is the contract's own.
	 *
	 * @var array<string, list<string>>
	 */
	private const GROUP_WORDS = [
		'SLA'         => ['sla', 'service level', 'servicelevel', 'dienstverleningsovereenkomst'],
		'Privacy'     => ['verwerkersovereenkomst', 'verwerkingsovereenkomst', 'processing agreement', 'dpa', 'privacy'],
		'Rapportages' => ['rapport', 'report', 'runbook', 'overzicht'],
	];

	/**
	 * The folder of a paper that matches no other folder.
	 *
	 * @var string
	 */
	private const DEFAULT_GROUP = 'Contracten';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Hands out OpenRegister's file service.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {
	}//end __construct()

	/**
	 * The released files on one contract, oldest first, each as portaliq's
	 * documents entry `{id, title, kind, group, date, file, mimeType, size}`.
	 * Empty when OpenRegister is not there, the contract has no folder or a
	 * read fails.
	 *
	 * @param string $contractId The contract, already proven to be the organisation's.
	 *
	 * @return list<array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
	 */
	public function forContract(string $contractId): array {
		$entries = [];
		foreach ($this->files(contractId: $contractId) as $file) {
			$entry = $this->entryOf(file: $file, contractId: $contractId);
			if ($entry !== null) {
				$entries[] = $entry;
			}
		}

		usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);

		return $entries;
	}//end forContract()

	/**
	 * The released files OpenRegister holds on the contract; none without
	 * OpenRegister, without an id or when the read fails.
	 *
	 * @param string $contractId The contract.
	 *
	 * @return array<mixed> The listed nodes.
	 */
	private function files(string $contractId): array {
		if ($contractId === '' || $this->container === null) {
			return [];
		}

		try {
			return (array) $this->container->get(self::FILE_SERVICE)->getFiles(object: $contractId, sharedFilesOnly: true);
		} catch (Throwable) {
			return [];
		}
	}//end files()

	/**
	 * The folder a paper belongs in, by the words of its title.
	 *
	 * @param string $title The paper's title.
	 *
	 * @return string The folder name.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
	 */
	public static function groupOf(string $title): string {
		$words = ' '.mb_strtolower(str_replace(['_', '-', '.'], ' ', $title)).' ';
		foreach (self::GROUP_WORDS as $group => $needles) {
			foreach ($needles as $needle) {
				// A short word (sla, dpa) counts only at a word's start, so "Islands" is no SLA; a longer
				// one also inside a Dutch compound ("Maandrapportage").
				$prefix = ' ';
				if (strlen($needle) > 3) {
					$prefix = '';
				}

				if (str_contains($words, $prefix.$needle) === true) {
					return $group;
				}
			}
		}

		return self::DEFAULT_GROUP;
	}//end groupOf()

	/**
	 * One file as a documents entry; null for anything but a named file.
	 *
	 * @param mixed  $file       A node OpenRegister listed.
	 * @param string $contractId The contract.
	 *
	 * @return array<string, mixed>|null The entry.
	 */
	private function entryOf(mixed $file, string $contractId): ?array {
		$facts = self::factsOf(file: $file);
		if ($facts === null) {
			return null;
		}

		return $facts + [
			'kind'  => 'document',
			'group' => self::groupOf(title: $facts['title']),
			'file'  => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'id' => $contractId, 'fileId' => $facts['id']],
		];
	}//end entryOf()

	/**
	 * A file's facts, titled by its name without the extension and dated by
	 * its last change; null for anything but a named file.
	 *
	 * @param mixed $file A node OpenRegister listed.
	 *
	 * @return array{id: string, title: string, date: string, mimeType: string, size: int}|null The facts.
	 */
	private static function factsOf(mixed $file): ?array {
		if (is_object($file) === false || method_exists($file, 'getMimetype') === false) {
			return null;
		}

		$node = self::readNode(file: $file);
		if ($node === null) {
			return null;
		}

		$title = pathinfo($node['name'], PATHINFO_FILENAME);
		if ($title === '') {
			$title = $node['name'];
		}

		return ['id' => $node['id'], 'title' => $title, 'date' => date('Y-m-d', $node['mtime']), 'mimeType' => $node['mimeType'], 'size' => $node['size']];
	}//end factsOf()

	/**
	 * A node's own fields; null when a getter fails or it has no id or name.
	 *
	 * @param object $file The node.
	 *
	 * @return array{id: string, name: string, mtime: int, mimeType: string, size: int}|null The fields.
	 */
	private static function readNode(object $file): ?array {
		try {
			$node = self::nodeFields(file: $file);
		} catch (Throwable) {
			return null;
		}

		if ($node['id'] === '' || $node['name'] === '') {
			return null;
		}

		return $node;
	}//end readNode()

	/**
	 * A node's own fields, read through its getters.
	 *
	 * @param object $file The node.
	 *
	 * @return array{id: string, name: string, mtime: int, mimeType: string, size: int} The fields.
	 */
	private static function nodeFields(object $file): array {
		return [
			'id'       => (string) $file->getId(),
			'name'     => (string) $file->getName(),
			'mtime'    => (int) $file->getMTime(),
			'mimeType' => (string) $file->getMimetype(),
			'size'     => (int) $file->getSize(),
		];
	}//end nodeFields()
}//end class
