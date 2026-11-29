<?php

/**
 * Unit tests for BillingHoursMigrationService and its repair step.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BillingHours
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/billing-hours-live-in-humaniq/specs/time-entry-core/spec.md#REQ-TEC-033
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\BillingHours;

use OCA\Pipelinq\Repair\BookBillingLinesInHumaniq;
use OCA\Pipelinq\Service\BillingHoursMigrationService;
use OCA\Pipelinq\Service\HumaniqTimeEntryClient;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Runs the booking against an in-memory register and an in-memory humaniq.
 */
final class BillingHoursMigrationServiceTest extends TestCase {

	/**
	 * The billing lines, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $lines = [];

	/**
	 * humaniq's entries, keyed by the billing line they book.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $entries = [];

	/**
	 * Every booking request humaniq received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $requests = [];

	/**
	 * The users humaniq refuses as no employee.
	 *
	 * @var list<string>
	 */
	private array $notEmployees = [];

	/**
	 * Whether a save throws.
	 *
	 * @var bool
	 */
	private bool $saveFails = false;

	/**
	 * The service under test.
	 *
	 * @param string $event   The humaniq event class.
	 * @param string $schema  The configured billing line schema.
	 * @param bool   $hasOr   Whether OpenRegister is installed.
	 *
	 * @return BillingHoursMigrationService The service.
	 */
	private function service(
		string $event = FakeTimeEntryRequestedEvent::class,
		string $schema = 'billingTimeEntry',
		bool $hasOr = true
	): BillingHoursMigrationService {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(fn (FakeTimeEntryRequestedEvent $e) => $this->answer(event: $e));

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'pipelinq',
				'timeEntry_schema' => $schema,
				default => $default,
			}
		);

		$objects = new class($this) {

			/**
			 * Constructor.
			 *
			 * @param BillingHoursMigrationServiceTest $test The test holding the rows.
			 */
			public function __construct(private BillingHoursMigrationServiceTest $test) {
			}//end __construct()

			/**
			 * Every row.
			 *
			 * @param array<string, mixed> $config The filters.
			 *
			 * @return list<array<string, mixed>> The rows.
			 */
			public function findAll(array $config): array {
				return $this->test->rows(config: $config);
			}//end findAll()

			/**
			 * Store a row.
			 *
			 * @param array<string, mixed> $object  The row.
			 * @param object               $options The save options.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function saveObject(array $object, object $options): array {
				return $this->test->save(object: $object, uuid: (string)$options->uuid);
			}//end saveObject()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $hasOr): object {
				if ($hasOr === false) {
					throw new RuntimeException('no OpenRegister');
				}

				return $objects;
			}
		);

		return new BillingHoursMigrationService(
			humaniq: new HumaniqTimeEntryClient(dispatcher: $dispatcher, bookEvent: $event),
			container: $container,
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * The rows the fake register holds.
	 *
	 * @param array<string, mixed> $config The filters.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	public function rows(array $config): array {
		$this->assertSame(expected: ['register' => 'pipelinq', 'schema' => 'billingTimeEntry'], actual: $config['filters']);
		return array_values($this->lines);
	}//end rows()

	/**
	 * Store a row in the fake register.
	 *
	 * @param array<string, mixed> $object The row.
	 * @param string               $uuid   Its id.
	 *
	 * @return array<string, mixed> The row.
	 */
	public function save(array $object, string $uuid): array {
		if ($this->saveFails === true) {
			throw new RuntimeException('save refused');
		}

		$this->lines[$uuid] = $object;
		return $object;
	}//end save()

	/**
	 * The fake humaniq: one entry per billing line, refusals for non-employees.
	 *
	 * @param FakeTimeEntryRequestedEvent $event The booking.
	 *
	 * @return void
	 */
	private function answer(FakeTimeEntryRequestedEvent $event): void {
		$request = $event->request;
		$this->requests[] = $request;
		if (in_array($request['user'], $this->notEmployees, true) === true) {
			$event->refuse('no-employee', 'Geen medewerker.');
			return;
		}

		$ref = $request['domainObjectRef'];
		$created = isset($this->entries[$ref]) === false;
		if ($created === true) {
			$this->entries[$ref] = ['id' => 'te-'.$ref] + $request;
		}

		$event->setAnswer(['entry' => $this->entries[$ref], 'created' => $created]);
	}//end answer()

	/**
	 * A billing line.
	 *
	 * @param string               $id    Its id.
	 * @param array<string, mixed> $extra Fields over the defaults.
	 *
	 * @return void
	 */
	private function line(string $id, array $extra = []): void {
		$this->lines[$id] = $extra + [
			'id' => $id,
			'title' => 'Advies '.$id,
			'hours' => 4,
			'date' => '2026-11-02',
			'user' => 'jan',
			'client' => 'c-1',
			'status' => 'approved',
		];
	}//end line()

	/**
	 * A line without a booking gets one, keeps its own hours, and names it.
	 *
	 * @return void
	 */
	public function testALineWithoutABookingGetsOne(): void {
		$this->line(id: 'l-1', extra: ['description' => 'Werk aan het plan']);

		$result = $this->service()->run();

		$this->assertSame(expected: ['status' => 'done', 'booked' => 1, 'alreadyLinked' => 0, 'incomplete' => 0, 'refused' => 0], actual: $result);
		$this->assertSame(
			expected: [
				'user' => 'jan',
				'date' => '2026-11-02',
				'hours' => 4.0,
				'description' => 'Werk aan het plan',
				'domainObjectType' => 'pipelinq:billingTimeEntry',
				'domainObjectRef' => 'l-1',
				'origin' => 'migration',
			],
			actual: $this->requests[0]
		);
		$this->assertSame(expected: 'te-l-1', actual: $this->lines['l-1']['timeEntry']);
		$this->assertSame(expected: 4, actual: $this->lines['l-1']['hours']);
		$this->assertSame(expected: 'jan', actual: $this->lines['l-1']['user']);
		$this->assertSame(expected: 'approved', actual: $this->lines['l-1']['status']);
	}//end testALineWithoutABookingGetsOne()

	/**
	 * A second run books nothing and changes no line.
	 *
	 * @return void
	 */
	public function testASecondRunChangesNothing(): void {
		$this->line(id: 'l-1');
		$this->line(id: 'l-2', extra: ['hours' => '1.5', 'date' => '2026-11-03T09:00:00+01:00']);
		$this->service()->run();
		$after = $this->lines;
		$this->requests = [];

		$result = $this->service()->run();

		$this->assertSame(expected: ['status' => 'done', 'booked' => 0, 'alreadyLinked' => 2, 'incomplete' => 0, 'refused' => 0], actual: $result);
		$this->assertSame(expected: [], actual: $this->requests);
		$this->assertSame(expected: $after, actual: $this->lines);
		$this->assertCount(expectedCount: 2, haystack: $this->entries);
		$this->assertSame(expected: '2026-11-03', actual: $this->entries['l-2']['date']);
		$this->assertSame(expected: 1.5, actual: $this->entries['l-2']['hours']);
	}//end testASecondRunChangesNothing()

	/**
	 * The title stands in for a missing description; a line without user, date or hours is left alone.
	 *
	 * @return void
	 */
	public function testIncompleteLinesAreLeftAlone(): void {
		$this->line(id: 'l-1');
		$this->line(id: 'l-2', extra: ['user' => '']);
		$this->line(id: 'l-3', extra: ['hours' => null]);
		$this->line(id: 'l-4', extra: ['date' => '']);
		$this->lines['x'] = ['title' => 'no id', 'hours' => 1, 'date' => '2026-11-02', 'user' => 'jan'];

		$result = $this->service()->run();

		$this->assertSame(expected: ['status' => 'done', 'booked' => 1, 'alreadyLinked' => 0, 'incomplete' => 4, 'refused' => 0], actual: $result);
		$this->assertSame(expected: 'Advies l-1', actual: $this->requests[0]['description']);
		$this->assertArrayNotHasKey(key: 'timeEntry', array: $this->lines['l-2']);
	}//end testIncompleteLinesAreLeftAlone()

	/**
	 * A refusal keeps the line as it was and is counted; the next run retries it.
	 *
	 * @return void
	 */
	public function testARefusedLineKeepsItsOwnHours(): void {
		$this->line(id: 'l-1');
		$this->line(id: 'l-2', extra: ['user' => 'extern']);
		$this->notEmployees = ['extern'];

		$result = $this->service()->run();

		$this->assertSame(expected: ['status' => 'refusals', 'booked' => 1, 'alreadyLinked' => 0, 'incomplete' => 0, 'refused' => 1], actual: $result);
		$this->assertArrayNotHasKey(key: 'timeEntry', array: $this->lines['l-2']);

		$this->notEmployees = [];
		$this->assertSame(expected: 1, actual: $this->service()->run()['booked']);
		$this->assertSame(expected: 'te-l-2', actual: $this->lines['l-2']['timeEntry']);
	}//end testARefusedLineKeepsItsOwnHours()

	/**
	 * A link that could not be saved is counted and linked on the next run, without a second entry.
	 *
	 * @return void
	 */
	public function testAFailedLinkIsRetriedWithoutASecondEntry(): void {
		$this->line(id: 'l-1');
		$this->saveFails = true;

		$this->assertSame(expected: 'refusals', actual: $this->service()->run()['status']);
		$this->assertArrayNotHasKey(key: 'timeEntry', array: $this->lines['l-1']);

		$this->saveFails = false;
		$this->assertSame(expected: 1, actual: $this->service()->run()['booked']);
		$this->assertSame(expected: 'te-l-1', actual: $this->lines['l-1']['timeEntry']);
		$this->assertCount(expectedCount: 1, haystack: $this->entries);
	}//end testAFailedLinkIsRetriedWithoutASecondEntry()

	/**
	 * Without humaniq, without OpenRegister or without the schema setting nothing is read or written.
	 *
	 * @return void
	 */
	public function testNothingHappensWithoutItsParts(): void {
		$this->line(id: 'l-1');
		$before = $this->lines;

		$this->assertSame(expected: 'humaniq-missing', actual: $this->service(event: 'OCA\\Humaniq\\Event\\NoSuchEvent')->run()['status']);
		$this->assertSame(expected: 'store-unavailable', actual: $this->service(schema: '')->run()['status']);
		$this->assertSame(expected: 'store-unavailable', actual: $this->service(hasOr: false)->run()['status']);
		$this->assertSame(expected: [], actual: $this->requests);
		$this->assertSame(expected: $before, actual: $this->lines);
	}//end testNothingHappensWithoutItsParts()

	/**
	 * The repair step reports the counts and never fails the upgrade.
	 *
	 * @return void
	 */
	public function testTheRepairStepReportsAndNeverThrows(): void {
		$this->line(id: 'l-1');
		$output = $this->createMock(originalClassName: IOutput::class);
		$report = 'Billing lines in humaniq done: 1 booked, 0 already linked, 0 without user/date/hours, 0 refused';
		$output->expects($this->once())->method('info')->with($report);
		$step = new BookBillingLinesInHumaniq(migration: $this->service(), logger: $this->createMock(originalClassName: LoggerInterface::class));
		$this->assertSame(expected: 'Book pipelinq billing lines as humaniq time entries', actual: $step->getName());
		$step->run($output);

		$failing = $this->createMock(originalClassName: BillingHoursMigrationService::class);
		$failing->method('run')->willThrowException(new RuntimeException('boom'));
		$warned = $this->createMock(originalClassName: IOutput::class);
		$warned->expects($this->once())->method('warning')->with('Booking billing lines in humaniq failed; they keep their own hours: boom');
		(new BookBillingLinesInHumaniq(migration: $failing, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run($warned);
	}//end testTheRepairStepReportsAndNeverThrows()
}//end class
