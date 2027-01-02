<?php

/**
 * Unit tests for ActivityTimelineReader's queries and linked-item reads.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Service\ActivityTimelineReader;
use OCA\Pipelinq\Service\NotesService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Normalising query rows, and reading linked emails, events and notes.
 */
#[CoversClass(\OCA\Pipelinq\Service\ActivityTimelineReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
class ActivityTimelineReaderTest extends TestCase {

	/**
	 * The email link reader the reader resolves from the container.
	 */
	private const EMAIL_READER = 'OCA\\OpenRegister\\Contract\\EmailLinkReaderInterface';

	/**
	 * The calendar leaf the reader resolves from the container.
	 */
	private const CALENDAR_LEAF = 'OCA\\OpenRegister\\Service\\CalendarLinkService';

	/**
	 * Mock object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Mock notes service.
	 *
	 * @var NotesService&MockObject
	 */
	private NotesService&MockObject $notes;

	/**
	 * Mock container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->notes = $this->createMock(NotesService::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The reader under test.
	 *
	 * @param array<string, string> $config The app config values.
	 *
	 * @return ActivityTimelineReader
	 */
	private function reader(array $config = []): ActivityTimelineReader {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new ActivityTimelineReader(
			appConfig: $appConfig,
			objectService: $this->objects,
			notesService: $this->notes,
			container: $this->container,
			logger: $this->logger,
		);
	}//end reader()

	/**
	 * A query scopes to register and schema, caps the page, and normalises every row shape.
	 *
	 * @return void
	 */
	public function testAQueryNormalisesEveryRowShape(): void {
		$entity = new class () {
			/**
			 * The payload.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['title' => 'T'];
			}//end getObject()

			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'u-1';
			}//end getUuid()
		};
		$withId = new class () {
			/**
			 * A payload that already has an id.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return ['id' => 'own'];
			}//end getObject()

			/**
			 * Never used.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'ignored';
			}//end getUuid()
		};
		$plain = new class () {
			/**
			 * A public field.
			 *
			 * @var string
			 */
			public string $name = 'plain';
		};

		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'r', 'schema' => 's', 'client' => 'c-1'], 'limit' => 500])
			->willReturn([['id' => 'a'], 'scalar', $entity, $withId, $plain]);

		$this->assertSame(
			[['id' => 'a'], ['title' => 'T', 'id' => 'u-1'], ['id' => 'own'], ['name' => 'plain']],
			$this->reader()->query(registerId: 'r', schemaId: 's', filters: ['client' => 'c-1'])
		);
	}//end testAQueryNormalisesEveryRowShape()

	/**
	 * A failed query is logged with its schema and reads as empty.
	 *
	 * @return void
	 */
	public function testAFailedQueryIsLoggedAndEmpty(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')
			->with('ActivityTimelineReader: failed to query schema', ['exception' => 'down', 'schemaId' => 's']);

		$this->assertSame([], $this->reader()->query(registerId: 'r', schemaId: 's', filters: []));
	}//end testAFailedQueryIsLoggedAndEmpty()

	/**
	 * Notes are read for the openregister object.
	 *
	 * @return void
	 */
	public function testNotesAreReadForTheObject(): void {
		$this->notes->expects($this->once())->method('getNotes')
			->with('openregister', 'e-1')
			->willReturn([['message' => 'hi']]);

		$this->assertSame([['message' => 'hi']], $this->reader()->notes(entityId: 'e-1'));
	}//end testNotesAreReadForTheObject()

	/**
	 * Without an email reader there are no linked emails.
	 *
	 * @return void
	 */
	public function testNoEmailReaderMeansNoEmails(): void {
		$this->container->expects($this->once())->method('get')->with(self::EMAIL_READER)->willThrowException(
			new class ('not in the container') extends RuntimeException implements NotFoundExceptionInterface {
			}
		);
		$this->logger->expects($this->never())->method('error');

		$this->assertSame([], $this->reader()->linkedEmails(entityId: 'e-1'));
	}//end testNoEmailReaderMeansNoEmails()

	/**
	 * Linked emails keep only array items, reindexed.
	 *
	 * @return void
	 */
	public function testLinkedEmailsKeepOnlyArrays(): void {
		$reader = new class () {
			/**
			 * Arguments of the last call.
			 *
			 * @var array<int, mixed>
			 */
			public array $args = [];

			/**
			 * A page of linked emails.
			 *
			 * @param string $objectUuid The object.
			 * @param int    $limit      The page size.
			 *
			 * @return array<string, mixed>
			 */
			public function getLinkedEmails(string $objectUuid, int $limit): array {
				$this->args = [$objectUuid, $limit];
				return ['items' => ['junk', ['subject' => 'A'], null, ['subject' => 'B']]];
			}//end getLinkedEmails()
		};
		// Nextcloud's app container answers has() false for another app's alias.
		$this->container->method('has')->willReturn(false);
		$this->container->method('get')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([self::EMAIL_READER], array_slice($args, 0, count([self::EMAIL_READER]))) ?? $reader));

		$this->assertSame([['subject' => 'A'], ['subject' => 'B']], $this->reader()->linkedEmails(entityId: 'e-1'));
		$this->assertSame(['e-1', 200], $reader->args);
	}//end testLinkedEmailsKeepOnlyArrays()

	/**
	 * A failing email reader is logged and reads as empty.
	 *
	 * @return void
	 */
	public function testAFailingEmailReaderIsLogged(): void {
		$this->container->method('get')->willReturn(
			new class () {
				/**
				 * A read that fails.
				 *
				 * @param string $objectUuid The object.
				 * @param int    $limit      The page size.
				 *
				 * @return array<string, mixed>
				 */
				public function getLinkedEmails(string $objectUuid, int $limit): array {
					throw new RuntimeException('gone');
				}//end getLinkedEmails()
			}
		);
		$this->logger->expects($this->once())->method('error')
			->with('ActivityTimelineReader: failed to read linked emails', ['exception' => 'gone']);

		$this->assertSame([], $this->reader()->linkedEmails(entityId: 'e-1'));
	}//end testAFailingEmailReaderIsLogged()

	/**
	 * A calendar leaf without the method, or answering a non-array, gives no events.
	 *
	 * @return void
	 */
	public function testAnUnusableCalendarLeafGivesNoEvents(): void {
		$this->container->method('has')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame([self::CALENDAR_LEAF], array_slice($args, 0, count([self::CALENDAR_LEAF]))) ?? true));
		$this->container->method('get')->willReturnOnConsecutiveCalls(
			new class () {
			},
			new class () {
				/**
				 * Not a list.
				 *
				 * @param string $objectUuid The object.
				 *
				 * @return string
				 */
				public function getLinkedEvents(string $objectUuid): string {
					return 'nope';
				}//end getLinkedEvents()
			}
		);

		$this->assertSame([], $this->reader()->linkedEvents(entityId: 'e-1'));
		$this->assertSame([], $this->reader()->linkedEvents(entityId: 'e-1'));
	}//end testAnUnusableCalendarLeafGivesNoEvents()

	/**
	 * A failing calendar leaf is logged and reads as empty.
	 *
	 * @return void
	 */
	public function testAFailingCalendarLeafIsLogged(): void {
		$this->container->method('has')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')
			->with('ActivityTimelineReader: failed to read linked calendar events', ['exception' => 'boom']);

		$this->assertSame([], $this->reader()->linkedEvents(entityId: 'e-1'));
	}//end testAFailingCalendarLeafIsLogged()

	/**
	 * Each booking carries its service's name, read once per service; a service
	 * that fails to read or has no name gives null.
	 *
	 * @return void
	 */
	public function testBookingsCarryTheirServiceNames(): void {
		$this->objects->method('findAll')->willReturn(
			[
				['id' => 'b1', 'serviceId' => 's-gone'],
				['id' => 'b2', 'serviceId' => 's-blank'],
				['id' => 'b3', 'serviceId' => 's-intake'],
				['id' => 'b4', 'serviceId' => 's-gone'],
			]
		);
		$asked = [];
		$this->objects->method('find')->willReturnCallback(
			static function (int|string $id) use (&$asked): ?ObjectEntity {
				$asked[] = $id;
				if ($id === 's-gone') {
					throw new RuntimeException('deleted');
				}

				$names  = ['s-intake' => 'Intake', 's-blank' => ''];
				$entity = new ObjectEntity();
				$entity->setObject(['name' => $names[$id]]);
				return $entity;
			}
		);

		$bookings = $this->reader(config: ['booking_schema' => 'bk', 'service_schema' => 'sv'])
			->bookings(entityType: 'client', entityId: 'c-1', registerId: 'r');

		$this->assertSame([null, null, 'Intake', null], array_column($bookings, 'serviceName'));
		$this->assertSame(['s-gone', 's-blank', 's-intake'], $asked);
	}//end testBookingsCarryTheirServiceNames()
}//end class
