<?php

/**
 * Tests for ReleasedObjectFiles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-downloads-the-papers-of-its-own-contract-on-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\ReleasedObjectFiles;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The papers of one contract: OpenRegister's released files, shaped for portaliq.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-downloads-the-papers-of-its-own-contract-on-the-portal
 */
class ReleasedObjectFilesTest extends TestCase {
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
				return 2350;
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
			public function getFiles(string $object, ?bool $sharedFilesOnly=false): mixed {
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
	 * Only the shared files are asked for; each reads as portaliq's entry, oldest first.
	 *
	 * @return void
	 */
	public function testTheReleasedFilesReadAsEntriesOldestFirst(): void {
		$calls   = [];
		$mtime   = mktime(12, 0, 0, 11, 7, 2026);
		$files   = [
			$this->node(id: 12, name: 'Contract CN-2026-014.pdf', mtime: ($mtime + 86400)),
			$this->node(id: 11, name: 'Getekende verwerkersovereenkomst.pdf', mtime: $mtime),
		];
		$entries = (new ReleasedObjectFiles(container: $this->container(files: $files, calls: $calls)))->forObject(schema: 'salesContract', objectId: 'con-1');

		$this->assertSame([['con-1', true]], $calls);
		$this->assertSame(['Getekende verwerkersovereenkomst', 'Contract CN-2026-014'], array_column($entries, 'title'));
		$this->assertSame(
			[
				'id' => '11',
				'title' => 'Getekende verwerkersovereenkomst',
				'kind' => 'document',
				'date' => '2026-11-07',
				'file' => ['register' => 'pipelinq', 'schema' => 'salesContract', 'id' => 'con-1', 'fileId' => '11'],
				'mimeType' => 'application/pdf',
				'size' => 2350,
			],
			$entries[0]
		);
	}//end testTheReleasedFilesReadAsEntriesOldestFirst()

	/**
	 * A failing read, no OpenRegister, no id and anything but a file answer nothing.
	 *
	 * @return void
	 */
	public function testAFailureAnswersNothing(): void {
		$calls = [];
		$this->assertSame([], (new ReleasedObjectFiles(container: $this->container(files: new RuntimeException('no folder'), calls: $calls)))->forObject(schema: 'salesContract', objectId: 'con-1'));
		$this->assertSame([], (new ReleasedObjectFiles(container: $this->container(files: ['not a node'], calls: $calls)))->forObject(schema: 'salesContract', objectId: 'con-1'));
		$this->assertSame([], (new ReleasedObjectFiles())->forObject(schema: 'salesContract', objectId: 'con-1'));
		$this->assertSame([], (new ReleasedObjectFiles(container: $this->container(files: [], calls: $calls)))->forObject(schema: 'salesContract', objectId: ''));
	}//end testAFailureAnswersNothing()

	/**
	 * A dot-file keeps its whole name as title; a nameless file and one whose getters fail are left out.
	 *
	 * @return void
	 */
	public function testOddFilesAreTitledOrLeftOut(): void {
		$calls    = [];
		$dotFile  = $this->node(id: 21, name: '.pdf', mtime: mktime(12, 0, 0, 11, 7, 2026));
		$nameless = $this->node(id: 22, name: '', mtime: mktime(12, 0, 0, 11, 7, 2026));
		$broken   = new class {
			public function getId(): int {
				throw new RuntimeException('node gone');
			}

			public function getMimetype(): string {
				return 'application/pdf';
			}
		};

		$entries = (new ReleasedObjectFiles(container: $this->container(files: [$dotFile, $nameless, $broken], calls: $calls)))->forObject(schema: 'salesContract', objectId: 'con-1');

		$this->assertCount(1, $entries);
		$this->assertSame('21', $entries[0]['id']);
		$this->assertSame('.pdf', $entries[0]['title']);
	}//end testOddFilesAreTitledOrLeftOut()
}//end class
