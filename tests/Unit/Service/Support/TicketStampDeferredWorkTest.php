<?php

/**
 * Behavioural tests for the deferred-work paths of the ticket stamping traits.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Listener\DeferredObjectWork;
use OCA\Pipelinq\Service\Support\TicketFirstResponseWork;
use OCA\Pipelinq\Service\Support\TicketSatisfactionWork;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The satisfaction rating and the first answer are written on the ticket once, from the deferred queue.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\TicketSatisfactionWork::class)]
#[CoversClass(\OCA\Pipelinq\Service\Support\TicketFirstResponseWork::class)]
#[CoversClass(\OCA\Pipelinq\Service\Support\StampsTicketOnce::class)]
class TicketStampDeferredWorkTest extends TestCase {

	/**
	 * The object service: find answers the ticket, saveObject is recorded.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The objects passed to saveObject, with their options.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: mixed}>
	 */
	private array $saves = [];

	/**
	 * The ids passed to find.
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $finds = [];

	/**
	 * Set up the object service and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, $options): ObjectEntityInterface {
				$this->saves[] = [$object, $options];
				return $this->ticket(data: $object);
			}
		);
	}//end setUp()

	/**
	 * A stored ticket with this data.
	 *
	 * @param array<string, mixed> $data The ticket data.
	 *
	 * @return ObjectEntityInterface&MockObject
	 */
	private function ticket(array $data): ObjectEntityInterface {
		$ticket = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$ticket->method('getObject')->willReturn($data);
		return $ticket;
	}//end ticket()

	/**
	 * Let find answer this ticket, null, or throw.
	 *
	 * @param mixed $answer The ticket data, null, or a Throwable.
	 *
	 * @return void
	 */
	private function findAnswers(mixed $answer): void {
		$this->objects->method('find')->willReturnCallback(
			function (string $id, $options) use ($answer): ?ObjectEntityInterface {
				$this->finds[] = [$id, $options];
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return ($answer === null) ? null : $this->ticket(data: $answer);
			}
		);
	}//end findAnswers()

	/**
	 * App config answering register, ticket schema and their values.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The ticket schema id.
	 *
	 * @return IAppConfig&MockObject
	 */
	private function config(string $register = 'reg-1', string $schema = 'ticket-1'): IAppConfig {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => $register,
				'ticket_schema' => $schema,
				default => $default,
			}
		);
		return $config;
	}//end config()

	/**
	 * A host of the satisfaction work.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return object
	 */
	private function satisfaction(IAppConfig $config): object {
		return new class($config, $this->objects, $this->logger) implements DeferredObjectWork {
			use TicketSatisfactionWork;

			private const FIELD       = 'satisfaction';
			private const HANDLER_KEY = 'ticketSatisfaction';

			/**
			 * @param IAppConfig      $appConfig     The app config.
			 * @param ObjectService   $objectService The object service.
			 * @param LoggerInterface $logger        The logger.
			 */
			private object $registerResolver;

			public function __construct(private IAppConfig $appConfig, private ObjectService $objectService, private LoggerInterface $logger) {
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $appConfig);
			}
		};
	}//end satisfaction()

	/**
	 * A host of the first-response work.
	 *
	 * @param IAppConfig $config The app config.
	 *
	 * @return object
	 */
	private function firstResponse(IAppConfig $config): object {
		return new class($config, $this->objects, $this->logger) implements DeferredObjectWork {
			use TicketFirstResponseWork;

			private const FIELD       = 'firstResponseAt';
			private const HANDLER_KEY = 'ticketFirstResponse';

			/**
			 * @param IAppConfig      $appConfig     The app config.
			 * @param ObjectService   $objectService The object service.
			 * @param LoggerInterface $logger        The logger.
			 */
			private object $registerResolver;

			public function __construct(private IAppConfig $appConfig, private ObjectService $objectService, private LoggerInterface $logger) {
				$this->registerResolver = new ConfigRegisterResolver(appConfig: $appConfig);
			}
		};
	}//end firstResponse()

	/**
	 * A rating is written on the ticket rounded to one decimal, in the configured register and ticket schema.
	 *
	 * @return void
	 */
	public function testARatingIsWrittenOnTheTicket(): void {
		$this->findAnswers(answer: ['title' => 'Storing']);

		$this->satisfaction(config: $this->config())->runDeferredWork(['uuid' => 't-1', 'rating' => '4.26']);

		$this->assertSame(expected: 't-1', actual: $this->finds[0][0]);
		$this->assertSame(expected: 'reg-1', actual: $this->finds[0][1]->register);
		$this->assertSame(expected: 'ticket-1', actual: $this->finds[0][1]->schema);
		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		[$object, $options] = $this->saves[0];
		$this->assertSame(expected: ['title' => 'Storing', 'satisfaction' => 4.3], actual: $object);
		$this->assertSame(expected: 't-1', actual: $options->uuid);
		$this->assertSame(expected: 'reg-1', actual: $options->target->register);
		$this->assertSame(expected: 'ticket-1', actual: $options->target->schema);
	}//end testARatingIsWrittenOnTheTicket()

	/**
	 * The same rating is not written twice; a different one replaces it.
	 *
	 * @return void
	 */
	public function testTheSameRatingIsNotWrittenTwice(): void {
		$this->findAnswers(answer: ['satisfaction' => 4.0]);
		$host = $this->satisfaction(config: $this->config());

		$host->runDeferredWork(['uuid' => 't-1', 'rating' => 4]);
		$this->assertSame(expected: [], actual: $this->saves);

		$host->runDeferredWork(['uuid' => 't-1', 'rating' => 2]);
		$this->assertSame(expected: 2.0, actual: $this->saves[0][0]['satisfaction']);
	}//end testTheSameRatingIsNotWrittenTwice()

	/**
	 * An entry without a ticket or a numeric rating, or an app without register or ticket schema, reads nothing.
	 *
	 * @return void
	 */
	public function testAnIncompleteRatingEntryDoesNothing(): void {
		$this->objects->expects($this->never())->method('find');

		$this->satisfaction(config: $this->config())->runDeferredWork(['rating' => 4]);
		$this->satisfaction(config: $this->config())->runDeferredWork(['uuid' => 't-1', 'rating' => 'good']);
		$this->satisfaction(config: $this->config())->runDeferredWork(['uuid' => 't-1']);
		$this->satisfaction(config: $this->config(register: ''))->runDeferredWork(['uuid' => 't-1', 'rating' => 4]);
		$this->satisfaction(config: $this->config(schema: ''))->runDeferredWork(['uuid' => 't-1', 'rating' => 4]);

		$this->assertSame(expected: [], actual: $this->saves);
	}//end testAnIncompleteRatingEntryDoesNothing()

	/**
	 * A rating about a record that is no ticket finds nothing and writes nothing.
	 *
	 * @return void
	 */
	public function testARatingForNoTicketWritesNothing(): void {
		$this->findAnswers(answer: null);

		$this->satisfaction(config: $this->config())->runDeferredWork(['uuid' => 'not-a-ticket', 'rating' => 5]);

		$this->assertCount(expectedCount: 1, haystack: $this->finds);
		$this->assertSame(expected: [], actual: $this->saves);
	}//end testARatingForNoTicketWritesNothing()

	/**
	 * A failing read or save is logged as a warning with the ticket and the reason.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedWithTheTicket(): void {
		$this->findAnswers(answer: new RuntimeException('register down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'TicketSatisfactionListener: the rating could not be written on the ticket',
			['uuid' => 't-1', 'exception' => 'register down']
		);

		$this->satisfaction(config: $this->config())->runDeferredWork(['uuid' => 't-1', 'rating' => 3]);

		$this->assertSame(expected: [], actual: $this->saves);
	}//end testAFailureIsLoggedWithTheTicket()

	/**
	 * The first answer's moment is written on the ticket, in the schema the entry names.
	 *
	 * @return void
	 */
	public function testTheFirstAnswerIsWrittenOnTheTicket(): void {
		$this->findAnswers(answer: ['title' => 'Vraag', 'firstResponseAt' => '']);

		$this->firstResponse(config: $this->config())->runDeferredWork(['uuid' => 't-2', 'schema' => 'ticket-9', 'at' => '2026-12-26T09:40:00+00:00']);

		$this->assertSame(expected: 'ticket-9', actual: $this->finds[0][1]->schema);
		[$object, $options] = $this->saves[0];
		$this->assertSame(expected: ['title' => 'Vraag', 'firstResponseAt' => '2026-12-26T09:40:00+00:00'], actual: $object);
		$this->assertSame(expected: 't-2', actual: $options->uuid);
		$this->assertSame(expected: 'ticket-9', actual: $options->target->schema);
	}//end testTheFirstAnswerIsWrittenOnTheTicket()

	/**
	 * A ticket that already has a first answer keeps it.
	 *
	 * @return void
	 */
	public function testAnEarlierFirstAnswerIsKept(): void {
		$this->findAnswers(answer: ['firstResponseAt' => '2026-12-01T08:00:00+00:00']);

		$this->firstResponse(config: $this->config())->runDeferredWork(['uuid' => 't-2', 'schema' => 'ticket-9', 'at' => '2026-12-26T09:40:00+00:00']);

		$this->assertSame(expected: [], actual: $this->saves);
	}//end testAnEarlierFirstAnswerIsKept()

	/**
	 * An entry without ticket, schema or moment, or an app without register, reads nothing.
	 *
	 * @return void
	 */
	public function testAnIncompleteFirstAnswerEntryDoesNothing(): void {
		$this->objects->expects($this->never())->method('find');
		$full = ['uuid' => 't-2', 'schema' => 'ticket-9', 'at' => '2026-12-26T09:40:00+00:00'];

		foreach (['uuid', 'schema', 'at'] as $missing) {
			$entry = $full;
			unset($entry[$missing]);
			$this->firstResponse(config: $this->config())->runDeferredWork($entry);
		}

		$this->firstResponse(config: $this->config(register: ''))->runDeferredWork($full);

		$this->assertSame(expected: [], actual: $this->saves);
	}//end testAnIncompleteFirstAnswerEntryDoesNothing()

	/**
	 * A failing save of the first answer is logged in its own words.
	 *
	 * @return void
	 */
	public function testAFailingFirstAnswerSaveIsLogged(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturn($this->ticket(data: []));
		$objects->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$this->objects = $objects;
		$this->logger->expects($this->once())->method('warning')->with(
			'TicketFirstResponseListener: the first answer could not be written on the ticket',
			['uuid' => 't-2', 'exception' => 'locked']
		);

		$this->firstResponse(config: $this->config())->runDeferredWork(['uuid' => 't-2', 'schema' => 'ticket-9', 'at' => '2026-12-26T09:40:00+00:00']);
	}//end testAFailingFirstAnswerSaveIsLogged()
}//end class
