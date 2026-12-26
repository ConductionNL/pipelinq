<?php

/**
 * Tests for ContractDocuments.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Portal\PortalContributionProvider;
use OCA\Pipelinq\Service\Portal\ContractDocuments;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The papers of one contract: OpenRegister's released files, shaped for portaliq.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-the-papers-of-its-contract-on-the-portal
 */
class ContractDocumentsTest extends TestCase {

	/**
	 * A file node as OpenRegister lists it.
	 *
	 * @param int    $id    The file id.
	 * @param string $name  The file name.
	 * @param int    $mtime The last change.
	 *
	 * @return object
	 */
	private function node(int $id, string $name, int $mtime): object {
		return new class($id, $name, $mtime) {
			/**
			 * @param int    $id    The id.
			 * @param string $name  The name.
			 * @param int    $mtime The last change.
			 */
			public function __construct(private int $id, private string $name, private int $mtime) {
			}

			/** @return int */
			public function getId(): int {
				return $this->id;
			}

			/** @return string */
			public function getName(): string {
				return $this->name;
			}

			/** @return int */
			public function getMTime(): int {
				return $this->mtime;
			}

			/** @return string */
			public function getMimetype(): string {
				return 'application/pdf';
			}

			/** @return int */
			public function getSize(): int {
				return 4100;
			}
		};
	}//end node()

	/**
	 * A container whose file service answers $files, and records what it was asked.
	 *
	 * @param mixed                    $files What getFiles answers, or a Throwable to throw.
	 * @param array<int, array<mixed>> $calls Filled with the getFiles arguments.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $files, array &$calls): ContainerInterface {
		$service = new class($files, $calls) {
			/**
			 * @param mixed                    $files The answer.
			 * @param array<int, array<mixed>> $calls The calls.
			 */
			public function __construct(private mixed $files, private array &$calls) {
			}

			/**
			 * @param string    $object          The object id.
			 * @param bool|null $sharedFilesOnly Only shared files.
			 *
			 * @return mixed
			 */
			public function getFiles(string $object, ?bool $sharedFilesOnly = false): mixed {
				$this->calls[] = [$object, $sharedFilesOnly];
				if ($this->files instanceof \Throwable) {
					throw $this->files;
				}

				return $this->files;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return $container;
	}//end container()

	/**
	 * Only the released files are asked for; each reads as portaliq's entry with its folder, oldest first.
	 *
	 * @return void
	 */
	public function testTheReleasedFilesReadAsEntriesOldestFirst(): void {
		$calls   = [];
		$mtime   = mktime(12, 0, 0, 11, 7, 2026);
		$files   = [
			$this->node(id: 22, name: 'SLA Zuiddrecht 2026.pdf', mtime: ($mtime + 60)),
			$this->node(id: 21, name: 'Contract CN-2026-014 getekend.pdf', mtime: $mtime),
			$this->node(id: 23, name: 'Verwerkersovereenkomst.pdf', mtime: ($mtime + 120)),
		];
		$entries = (new ContractDocuments(container: $this->container(files: $files, calls: $calls)))->forContract(contractId: 'con-1');

		$this->assertSame([['con-1', true]], $calls);
		$this->assertSame(['Contract CN-2026-014 getekend', 'SLA Zuiddrecht 2026', 'Verwerkersovereenkomst'], array_column($entries, 'title'));
		$this->assertSame(['Contracten', 'SLA', 'Privacy'], array_column($entries, 'group'));
		$this->assertSame(
			[
				'id'       => '21',
				'title'    => 'Contract CN-2026-014 getekend',
				'date'     => '2026-11-07',
				'mimeType' => 'application/pdf',
				'size'     => 4100,
				'kind'     => 'document',
				'group'    => 'Contracten',
				'file'     => ['register' => 'pipelinq', 'schema' => 'salesContract', 'id' => 'con-1', 'fileId' => '21'],
			],
			$entries[0]
		);
	}//end testTheReleasedFilesReadAsEntriesOldestFirst()

	/**
	 * A paper's folder follows the words of its title; a word inside another word does not count.
	 *
	 * @return void
	 */
	public function testAPapersFolderFollowsItsTitle(): void {
		$this->assertSame('SLA', ContractDocuments::groupOf(title: 'service-level-agreement'));
		$this->assertSame('SLA', ContractDocuments::groupOf(title: 'Dienstverleningsovereenkomst'));
		$this->assertSame('Privacy', ContractDocuments::groupOf(title: 'DPA_signed'));
		$this->assertSame('Privacy', ContractDocuments::groupOf(title: 'Processing agreement 2026'));
		$this->assertSame('Rapportages', ContractDocuments::groupOf(title: 'Maandrapportage november'));
		$this->assertSame('Rapportages', ContractDocuments::groupOf(title: 'Runbook backup'));
		$this->assertSame('Contracten', ContractDocuments::groupOf(title: 'Islands offerte'));
		$this->assertSame('Contracten', ContractDocuments::groupOf(title: ''));
	}//end testAPapersFolderFollowsItsTitle()

	/**
	 * A failing read, no OpenRegister, no id and anything but a file answer nothing.
	 *
	 * @return void
	 */
	public function testAFailureAnswersNothing(): void {
		$calls = [];
		$this->assertSame([], (new ContractDocuments(container: $this->container(files: new RuntimeException('no folder'), calls: $calls)))->forContract(contractId: 'con-1'));
		$this->assertSame([], (new ContractDocuments(container: $this->container(files: ['not a node'], calls: $calls)))->forContract(contractId: 'con-1'));
		$this->assertSame([], (new ContractDocuments())->forContract(contractId: 'con-1'));
		$this->assertSame([], (new ContractDocuments(container: $this->container(files: [], calls: $calls)))->forContract(contractId: ''));
		$this->assertSame([['con-1', true], ['con-1', true]], $calls);
	}//end testAFailureAnswersNothing()

	/**
	 * The organisation's contracts declare the provider, and the contracts page lists every contract's papers by folder.
	 *
	 * @return void
	 */
	public function testTheContractsPageListsThePapersOfEveryContract(): void {
		$manifest    = (new PortalContributionProvider())->getContribution(['audience' => 'client']);
		$collections = array_column($manifest['collections'], null, 'id');
		$pages       = array_column($manifest['pages'], null, 'id');

		$this->assertSame(['label' => 'Documenten', 'provider' => 'contractDocuments'], $collections['clientContracts']['documents']);
		$this->assertSame(
			[
				['type' => 'collection', 'collection' => 'clientContracts'],
				['type' => 'detail', 'collection' => 'clientContracts', 'timeline' => false],
				[
					'type' => 'documents',
					'collection' => 'clientContracts',
					'label' => 'Documenten',
					'eachRecord' => true,
					'together' => true,
					'groupBy' => 'group',
				],
			],
			$pages['contracts']['blocks']
		);
		$this->assertSame([], (new PortalContributionProvider())->contractDocuments(contractId: 'con-1'));

		$calls    = [];
		$provider = new PortalContributionProvider(
			contracts: new ContractDocuments(container: $this->container(files: [$this->node(id: 5, name: 'SLA.pdf', mtime: 0)], calls: $calls))
		);
		$this->assertSame(['SLA'], array_column($provider->contractDocuments(contractId: 'con-9'), 'title'));
		$this->assertSame([['con-9', true]], $calls);
	}//end testTheContractsPageListsThePapersOfEveryContract()
	/**
	 * A dot-file keeps its whole name as title; a nameless file, one whose getters fail and an object that is no file are left out.
	 *
	 * @return void
	 */
	public function testOddFilesReadOrAreLeftOut(): void {
		$failing = new class() {
			/** @return int */
			public function getId(): int {
				throw new RuntimeException('gone');
			}

			/** @return string */
			public function getMimetype(): string {
				return 'text/plain';
			}
		};
		$calls   = [];
		$files   = [
			$this->node(id: 31, name: '.env', mtime: 0),
			$this->node(id: 32, name: '', mtime: 0),
			$failing,
			new \stdClass(),
		];
		$entries = (new ContractDocuments(container: $this->container(files: $files, calls: $calls)))->forContract(contractId: 'con-1');

		$this->assertSame(['.env'], array_column($entries, 'title'));
		$this->assertSame('Contracten', $entries[0]['group']);
	}//end testOddFilesReadOrAreLeftOut()
}//end class
