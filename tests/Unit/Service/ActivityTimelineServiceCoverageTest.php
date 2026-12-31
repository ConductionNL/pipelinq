<?php

/**
 * Coverage tests for ActivityTimelineService date bounds, worklog totals and worklog saves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/activity-timeline/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Service\ActivityItemNormalizer;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\Pipelinq\Service\ActivityTimelineReader;
use OCA\Pipelinq\Service\ActivityTimelineService;
use OCA\Pipelinq\Service\NotesService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use OCP\IDateTimeFormatter;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Date bounds on the timeline, worklog durations and the shapes a worklog save answers.
 */
#[CoversClass(\OCA\Pipelinq\Service\ActivityTimelineService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ActivityTimelineReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\ActivityItemNormalizer::class)]
#[UsesClass(\OCA\Pipelinq\Service\DateBounds::class)]
#[UsesClass(\OCA\Pipelinq\Service\PageRequest::class)]
#[UsesClass(\OCA\Pipelinq\Service\TimelineEntity::class)]
#[UsesClass(\OCA\Pipelinq\Service\TimelineFilter::class)]
#[UsesClass(\OCA\Pipelinq\Service\TimelinePages::class)]
#[UsesClass(\OCA\Pipelinq\Service\TimelineRun::class)]
#[UsesClass(\OCA\Pipelinq\Service\TimelineSource::class)]
#[UsesClass(\OCA\Pipelinq\Service\ActivityOrigin::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\NonEmptyString::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
class ActivityTimelineServiceCoverageTest extends TestCase {

	/**
	 * What the fake ticket service answers on save.
	 *
	 * @var mixed
	 */
	private mixed $saveResult = null;

	/**
	 * Objects the fake object service answers, keyed by schema id.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private array $rows = [];

	/**
	 * The filters every findAll call received.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $queries = [];

	/**
	 * OpenRegister's email link reader as the container answers it, or null
	 * for an OpenRegister without one.
	 *
	 * @var object|null
	 */
	private ?object $emailReader = null;

	/**
	 * The configured register id.
	 *
	 * @var string
	 */
	private string $registerId = 'reg-1';

	/**
	 * Build the service over fakes.
	 *
	 * @param array<int,array<string,mixed>> $notes The notes the notes service answers.
	 *
	 * @return ActivityTimelineService
	 */
	private function makeService(array $notes=[]): ActivityTimelineService {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default='') => match ($key) {
				'register' => $this->registerId,
				'task_schema' => 'task-s',
				'contact_schema' => 'contact-s',
				'message_schema' => 'message-s',
				'booking_schema' => 'booking-s',
				'service_schema' => 'service-s',
				default => $default,
			}
		);

		$tickets = $this->createMock(originalClassName: TicketService::class);
		$tickets->method('getSchemaId')->willReturn('ticket-s');
		$tickets->method('save')->willReturnCallback(fn (): mixed => $this->saveResult);

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $params): array {
				$filters = $params['filters'];
				$this->queries[] = $filters;
				$rows = $this->rows[$filters['schema']] ?? [];
				return array_values(
					array_filter(
						$rows,
						static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if ($key === 'register' || $key === 'schema') {
									continue;
								}

								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);

		$service = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$service->method('getObject')->willReturn(['name' => 'Locatiebezoek']);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id) use ($service): ?ObjectEntityInterface {
				if ($id === 'svc-1') {
					return $service;
				}

				return null;
			}
		);

		$notesService = $this->createMock(originalClassName: NotesService::class);
		$notesService->method('getNotes')->willReturnCallback(
			static function (string $type, string $id) use ($notes): array {
				if ($type === 'openregister' && $id === 'client-1') {
					return $notes;
				}

				return [];
			}
		);

		$fatma = $this->createMock(originalClassName: IUser::class);
		$fatma->method('getDisplayName')->willReturn('Fatma Yildiz');
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnMap([['fatma', $fatma], ['gone', null]]);

		$reader = $this->emailReader;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturnCallback(
			static fn (string $id): bool => $reader !== null && $id === 'OCA\\OpenRegister\\Contract\\EmailLinkReaderInterface'
		);
		$container->method('get')->willReturnCallback(static fn (): ?object => $reader);

		$formatter = $this->createMock(originalClassName: IDateTimeFormatter::class);
		$formatter->method('formatDateTime')->willReturn('8 oktober 2026 om 14:00');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ActivityTimelineService(
			appConfig: $config,
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: $logger,
			ticketService: $tickets,
			reader: new ActivityTimelineReader(
				appConfig: $config,
				objectService: $objects,
				notesService: $notesService,
				container: $container,
				logger: $logger,
			),
			itemNormalizer: new ActivityItemNormalizer(userManager: $users, dateTimeFormatter: $formatter),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end makeService()

	/**
	 * Three client contact moments on different days.
	 *
	 * @return void
	 */
	private function seedInteractions(): void {
		$this->rows['ticket-s'] = [
			['id' => 't-early', 'ticketType' => 'interaction', 'client' => 'client-1', 'title' => 'Early', 'occurredAt' => '2026-01-05T10:00:00+00:00'],
			['id' => 't-late', 'ticketType' => 'interaction', 'client' => 'client-1', 'title' => 'Late', 'occurredAt' => '2026-03-05T10:00:00+00:00'],
			['id' => 't-bad', 'ticketType' => 'interaction', 'client' => 'client-1', 'title' => 'Bad', 'occurredAt' => 'not a date'],
		];
	}//end seedInteractions()

	/**
	 * The ids of the interaction items in a timeline result.
	 *
	 * @param array<string,mixed> $result The timeline result.
	 *
	 * @return array<int,string>
	 */
	private static function ids(array $result): array {
		$ids = array_column($result['items'], 'id');
		sort($ids);
		return $ids;
	}//end ids()

	/**
	 * Only a lower bound keeps items on or after it; an unparseable item date is dropped.
	 *
	 * @return void
	 */
	public function testFromOnlyKeepsLaterItemsAndDropsUnparseableDates(): void {
		$this->seedInteractions();
		$result = $this->makeService()->getTimeline('client', 'client-1', ['from' => '2026-02-01', 'types' => ['interaction']]);

		self::assertSame(['t-late'], self::ids($result));
	}//end testFromOnlyKeepsLaterItemsAndDropsUnparseableDates()

	/**
	 * Only an upper bound keeps items on or before it.
	 *
	 * @return void
	 */
	public function testToOnlyKeepsEarlierItems(): void {
		$this->seedInteractions();
		$result = $this->makeService()->getTimeline('client', 'client-1', ['to' => '2026-02-01', 'types' => ['interaction']]);

		self::assertSame(['t-early'], self::ids($result));
	}//end testToOnlyKeepsEarlierItems()

	/**
	 * A lead is matched on its email and calendar links only.
	 *
	 * @return void
	 */
	public function testLeadQueriesItsEmailAndCalendarLinks(): void {
		$params = $this->makeService()->resolveEntityQueryParams('lead', 'lead-9');

		self::assertSame(
			[
				'emailLink' => ['linkedEntityType' => 'lead', 'linkedEntityId' => 'lead-9'],
				'calendarLink' => ['linkedEntityType' => 'lead', 'linkedEntityId' => 'lead-9'],
			],
			$params
		);
	}//end testLeadQueriesItsEmailAndCalendarLinks()

	/**
	 * A client is matched on its contact moments and tasks as well as its links.
	 *
	 * @return void
	 */
	public function testClientQueriesItsInteractionsTasksAndLinks(): void {
		$params = $this->makeService()->resolveEntityQueryParams('client', 'c-1');

		self::assertSame(expected: ['interaction', 'task', 'emailLink', 'calendarLink'], actual: array_keys(array: $params));
		self::assertSame(expected: 'c-1', actual: $params['interaction']['client']);
		self::assertSame(expected: ['clientId' => 'c-1'], actual: $params['task']);
		self::assertSame(expected: ['linkedEntityType' => 'client', 'linkedEntityId' => 'c-1'], actual: $params['calendarLink']);
	}//end testClientQueriesItsInteractionsTasksAndLinks()

	/**
	 * A request is matched through its parent ticket, and an unknown type matches nothing.
	 *
	 * @return void
	 */
	public function testRequestQueriesByParentTicketAndUnknownTypeNothing(): void {
		$service = $this->makeService();
		$params  = $service->resolveEntityQueryParams('request', 'r-2');

		self::assertSame(expected: 'r-2', actual: $params['interaction']['parentTicket']);
		self::assertSame(expected: ['requestId' => 'r-2'], actual: $params['task']);
		self::assertSame(expected: ['linkedEntityType' => 'request', 'linkedEntityId' => 'r-2'], actual: $params['emailLink']);
		self::assertSame(expected: ['emailLink', 'calendarLink'], actual: array_keys(array: $service->resolveEntityQueryParams('contact', 'k-3')));
		self::assertSame(expected: [], actual: $service->resolveEntityQueryParams('invoice', 'x'));
	}//end testRequestQueriesByParentTicketAndUnknownTypeNothing()

	/**
	 * Worklog durations add up; an unparseable or empty duration counts as zero.
	 *
	 * @return void
	 */
	public function testWorklogTotalsDurationsIgnoringBadOnes(): void {
		$base = ['ticketType' => TicketService::TYPE_CONTACTMOMENT, 'channel' => 'worklog', 'client' => 'client-1'];
		$this->rows['ticket-s'] = [
			$base + ['id' => 'w-1', 'duration' => 'PT2H', 'occurredAt' => '2026-01-01T09:00:00+00:00'],
			$base + ['id' => 'w-2', 'duration' => 'PT5S', 'occurredAt' => '2026-01-02T09:00:00+00:00'],
			$base + ['id' => 'w-3', 'duration' => 'two hours', 'occurredAt' => '2026-01-03T09:00:00+00:00'],
			$base + ['id' => 'w-4', 'occurredAt' => '2026-01-04T09:00:00+00:00'],
		];

		$result = $this->makeService()->getWorklog('client', 'client-1', []);

		self::assertSame('PT2H5S', $result['totalDuration']);
		self::assertSame(['w-4', 'w-3', 'w-2', 'w-1'], array_column($result['items'], 'id'));
	}//end testWorklogTotalsDurationsIgnoringBadOnes()


	/**
	 * A save answering an object without getObject is read through its public properties.
	 *
	 * @return void
	 */
	public function testCreateWorklogReadsAPlainObjectSaveResult(): void {
		$saved = new \stdClass();
		$saved->id = 'w-obj';
		$saved->description = 'Offerte besproken';
		$this->saveResult = $saved;

		$item = $this->makeService()->createWorklog('request', 'req-1', []);

		self::assertSame('w-obj', $item['id']);
		self::assertSame('Offerte besproken', $item['description']);
		self::assertSame('request', $item['entityType']);
	}//end testCreateWorklogReadsAPlainObjectSaveResult()

}//end class
