<?php

/**
 * TicketFileNames tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-reads-and-answers-the-conversation-on-one-organisation-ticket
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\TicketFileNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The names a portal message shows for the files attached to a ticket.
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\TicketFileNames::class)]
class TicketFileNamesTest extends TestCase {

	/**
	 * A file service double whose getFiles() answers the given list, or throws when null.
	 *
	 * @param array|null $files The stored files.
	 *
	 * @return object
	 */
	private function fileService(?array $files): object {
		return new class($files) {
			/**
			 * The ticket ids getFiles() was asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param array|null $files The stored files.
			 */
			public function __construct(private ?array $files) {
			}

			/**
			 * The files of one object.
			 *
			 * @param string $ticketId The ticket id.
			 *
			 * @return array
			 */
			public function getFiles(string $ticketId): array {
				$this->asked[] = $ticketId;
				if ($this->files === null) {
					throw new RuntimeException('file service down');
				}

				return $this->files;
			}
		};
	}//end fileService()

	/**
	 * The service over a container that answers the given file service.
	 *
	 * @param object               $fileService The file service double.
	 * @param LoggerInterface|null $logger      The logger.
	 *
	 * @return TicketFileNames
	 */
	private function names(object $fileService, ?LoggerInterface $logger=null): TicketFileNames {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')
			->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['OCA\\OpenRegister\\Service\\FileService'], $args) ?? $fileService));

		return new TicketFileNames(
			container: $container,
			logger: ($logger ?? $this->createMock(type: LoggerInterface::class))
		);
	}//end names()

	/**
	 * A file node with an id and a name.
	 *
	 * @param int    $id   The file id.
	 * @param string $name The file name.
	 *
	 * @return object
	 */
	private function node(int $id, string $name): object {
		return new class($id, $name) {
			/**
			 * Constructor.
			 *
			 * @param int    $id   The file id.
			 * @param string $name The file name.
			 */
			public function __construct(private int $id, private string $name) {
			}

			/**
			 * The file id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return $this->id;
			}

			/**
			 * The file name.
			 *
			 * @return string
			 */
			public function getName(): string {
				return $this->name;
			}
		};
	}//end node()

	/**
	 * The names come back in the order of the wanted ids, for file nodes and file arrays alike.
	 *
	 * @return void
	 */
	public function testNamesFollowTheWantedIdsAcrossNodesAndArrays(): void {
		$service = $this->fileService(
			files:
			[
				$this->node(id: 7, name: ' offerte.pdf '),
				['id' => 9, 'title' => 'foto.jpg', 'name' => 'ignored.jpg'],
				['id' => '11', 'name' => 'brief.docx'],
			]
		);

		$this->assertSame(
			expected: ['brief.docx', 'offerte.pdf', 'foto.jpg'],
			actual: $this->names(fileService: $service)->names(ticketId: 'ticket-1', ids: ['11', 7, ' 9 '])
		);
		$this->assertSame(expected: ['ticket-1'], actual: $service->asked);
	}//end testNamesFollowTheWantedIdsAcrossNodesAndArrays()

	/**
	 * An id asked twice is named once, and an id with no stored file is left out.
	 *
	 * @return void
	 */
	public function testDuplicateAndUnknownIdsAreDropped(): void {
		$service = $this->fileService(files: [['id' => 3, 'name' => 'a.txt']]);

		$this->assertSame(
			expected: ['a.txt'],
			actual: $this->names(fileService: $service)->names(ticketId: 't', ids: [3, '3', 4, '', '  ', null, ['x']])
		);
	}//end testDuplicateAndUnknownIdsAreDropped()

	/**
	 * Files without a usable id or name never produce a name.
	 *
	 * @return void
	 */
	public function testFilesWithoutIdOrNameAreSkipped(): void {
		$service = $this->fileService(
			files:
			[
				['id' => 1, 'name' => '   '],
				['id' => ['nested'], 'name' => 'bad-id.txt'],
				['id' => 2, 'name' => ['nested']],
				['name' => 'no-id.txt'],
				'not a file',
				$this->node(id: 5, name: 'kept.txt'),
			]
		);

		$this->assertSame(
			expected: ['kept.txt'],
			actual: $this->names(fileService: $service)->names(ticketId: 't', ids: [1, 2, 5])
		);
	}//end testFilesWithoutIdOrNameAreSkipped()

	/**
	 * No ticket id or no wanted ids means no lookup at all.
	 *
	 * @return void
	 */
	public function testNoTicketOrNoIdsReadsNothing(): void {
		$service = $this->fileService(files: [['id' => 1, 'name' => 'a.txt']]);
		$names   = $this->names(fileService: $service);

		$this->assertSame(expected: [], actual: $names->names(ticketId: '', ids: [1]));
		$this->assertSame(expected: [], actual: $names->names(ticketId: 't', ids: 'not a list'));
		$this->assertSame(expected: [], actual: $names->names(ticketId: 't', ids: []));
		$this->assertSame(expected: [], actual: $service->asked);
	}//end testNoTicketOrNoIdsReadsNothing()

	/**
	 * A failing file service is logged as a warning and yields no names.
	 *
	 * @return void
	 */
	public function testAFailingFileServiceIsLoggedAndYieldsNothing(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'Pipelinq portal: the files of a ticket could not be listed',
				['ticketId' => 'ticket-9', 'exception' => 'file service down']
			);

		$this->assertSame(
			expected: [],
			actual: $this->names(fileService: $this->fileService(files: null), logger: $logger)->names(ticketId: 'ticket-9', ids: [1])
		);
	}//end testAFailingFileServiceIsLoggedAndYieldsNothing()
}//end class
