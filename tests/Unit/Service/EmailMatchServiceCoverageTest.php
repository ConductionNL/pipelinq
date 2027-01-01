<?php

/**
 * EmailMatchService: linking one message to a ticket, the per-user run, and the
 * settings and status read back from the app config.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/email-calendar-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\EmailMatchService;
use OCA\Pipelinq\Service\MailMessageKey;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The service with an in-memory app config, a queued Mail database and fake OpenRegister services.
 */
#[CoversClass(\OCA\Pipelinq\Service\EmailMatchService::class)]
#[UsesClass(\OCA\Pipelinq\Service\MailMessageReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\MailMessageKey::class)]
#[UsesClass(\OCA\Pipelinq\Service\FetchedMailMessage::class)]
#[UsesClass(\OCA\Pipelinq\Service\MessageLinkRun::class)]
#[UsesClass(\OCA\Pipelinq\Service\EmailLeaf::class)]
#[UsesClass(\OCA\Pipelinq\Service\LinkedEmails::class)]
#[UsesClass(\OCA\Pipelinq\Service\EmailRowMatcher::class)]
#[UsesTrait(\OCA\Pipelinq\Util\AnyPayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ObjectToPlainArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdOf::class)]
#[UsesTrait(\OCA\Pipelinq\Util\RowIdentity::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class EmailMatchServiceCoverageTest extends TestCase {

	/**
	 * The app config values, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Keys whose read throws once, after this many reads succeeded.
	 *
	 * @var array<string, int>
	 */
	private array $throwOnRead = [];

	/**
	 * Values written to the app config, in order.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $written = [];

	/**
	 * Row lists the Mail database answers, one per query.
	 *
	 * @var list<list<array<string, mixed>>>
	 */
	private array $results = [];

	/**
	 * The linkEmail() calls: object uuid, schema id, message id, uid.
	 *
	 * @var list<array{0: string, 1: int, 2: string, 3: string}>
	 */
	private array $linked = [];

	/**
	 * Linked-email rows the leaf already holds, by object uuid.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $existing = [];

	/**
	 * Whether linkEmail() throws.
	 *
	 * @var bool
	 */
	private bool $linkFails = false;

	/**
	 * Whether the container has OpenRegister's services.
	 *
	 * @var bool
	 */
	private bool $openRegister = true;

	/**
	 * Warnings logged.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * Configure the register and schemas.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->config = [
			'register'            => '5',
			'contact_schema'      => '7',
			'client_schema'       => '8',
			'organization_schema' => '9',
			'ticket_schema'       => '11',
		];
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return EmailMatchService
	 */
	private function service(): EmailMatchService {
		$objectService = new class {
			/**
			 * One contact for jan@example.com.
			 *
			 * @param array<string, mixed> $config The listing config.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config): array {
				if (($config['filters']['schema'] ?? '') === '7' && ($config['filters']['email'] ?? '') === 'jan@example.com') {
					return [['@self' => ['id' => 'c-1'], 'email' => 'jan@example.com']];
				}

				return [];
			}
		};
		$test        = $this;
		$linkService = new class($test) {
			/**
			 * Constructor.
			 *
			 * @param EmailMatchServiceCoverageTest $test The test recording the calls.
			 */
			public function __construct(private EmailMatchServiceCoverageTest $test) {
			}

			/**
			 * Record a link.
			 *
			 * @param mixed ...$args The target and message.
			 *
			 * @return void
			 */
			public function linkEmail(...$args): void {
				$this->test->recordLink(target: $args['target'], message: $args['message']);
			}

			/**
			 * The rows the leaf holds for an object.
			 *
			 * @param string   $uuid   The object.
			 * @param int|null $offset Ignored.
			 * @param int      $limit  Ignored.
			 *
			 * @return array<string, mixed>
			 */
			public function getLinkedEmails(string $uuid, ?int $offset, int $limit): array {
				return ['items' => $this->test->existingFor(uuid: $uuid)];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $name) use ($objectService, $linkService) {
				if ($this->openRegister === true && $name === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($this->openRegister === true && $name === 'OCA\\OpenRegister\\Service\\EmailLinkService') {
					return $linkService;
				}

				throw new RuntimeException('unknown service: ' . $name);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default=''): string {
				if (isset($this->throwOnRead[$key]) === true) {
					$this->throwOnRead[$key]--;
					if ($this->throwOnRead[$key] === -1) {
						throw new RuntimeException('config down');
					}
				}

				return ($this->config[$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[]    = [$key, $value];
				$this->config[$key] = $value;
				return true;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context=[]): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new EmailMatchService(container: $container, appConfig: $appConfig, db: $this->mailDb(), logger: $logger);
	}//end service()

	/**
	 * Record one linkEmail() call.
	 *
	 * @param object $target  The link target.
	 * @param object $message The message ref.
	 *
	 * @return void
	 */
	public function recordLink(object $target, object $message): void {
		$this->linked[] = [$target->objectUuid, $target->schemaId(), $message->messageId, $message->uidForMatch() ?? ''];
		if ($this->linkFails === true) {
			throw new RuntimeException('leaf down');
		}
	}//end recordLink()

	/**
	 * The linked-email rows held for an object.
	 *
	 * @param string $uuid The object.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function existingFor(string $uuid): array {
		return ($this->existing[$uuid] ?? []);
	}//end existingFor()

	/**
	 * A Mail database answering each query with the next queued row list.
	 *
	 * @return IDBConnection
	 */
	private function mailDb(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function (): IQueryBuilder {
				$rows   = (array_shift($this->results) ?? []);
				$result = $this->createMock(IResult::class);
				$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
				$qb = $this->createMock(IQueryBuilder::class);
				foreach (['select', 'from', 'join', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $method) {
					$qb->method($method)->willReturnSelf();
				}

				$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
				$qb->method('executeQuery')->willReturn($result);
				return $qb;
			}
		);
		return $db;
	}//end mailDb()

	/**
	 * A ticket link takes its entity type from the schema key and is counted once.
	 *
	 * @return void
	 */
	public function testLinkMessageToLinksTheTicket(): void {
		$count = $this->service()->linkMessageTo(
			message: new MailMessageKey(mailAccountId: 3, mailMessageId: 44),
			uid: 'imap-9',
			objectId: 'ticket-1',
			schemaKey: 'ticket_schema',
		);

		self::assertSame(1, $count);
		self::assertSame([['ticket-1', 11, '44', 'imap-9']], $this->linked);
	}//end testLinkMessageToLinksTheTicket()

	/**
	 * A message the leaf already links to the ticket is linked again but not counted.
	 *
	 * @return void
	 */
	public function testLinkMessageToDoesNotCountAnExistingLink(): void {
		$this->existing['ticket-1'] = [
			['id' => 3, 'mailAccountId' => 3, 'mailMessageId' => 43],
			['id' => 4, 'mailAccountId' => 3, 'mailMessageId' => 44],
		];

		$count = $this->service()->linkMessageTo(
			message: new MailMessageKey(mailAccountId: 3, mailMessageId: 44),
			uid: 'imap-9',
			objectId: 'ticket-1',
			schemaKey: 'ticket_schema',
		);

		self::assertSame(0, $count);
		self::assertCount(1, $this->linked);
	}//end testLinkMessageToDoesNotCountAnExistingLink()

	/**
	 * No link without OpenRegister, a register, an object id or a configured schema.
	 *
	 * @return void
	 */
	public function testLinkMessageToRefusesWhatCannotBeLinked(): void {
		$message = new MailMessageKey(mailAccountId: 3, mailMessageId: 44);

		self::assertSame(0, $this->service()->linkMessageTo(message: $message, uid: 'u', objectId: '  ', schemaKey: 'ticket_schema'));
		self::assertSame(0, $this->service()->linkMessageTo(message: $message, uid: 'u', objectId: 't', schemaKey: 'queue_schema'));

		$this->config['register'] = '';
		self::assertSame(0, $this->service()->linkMessageTo(message: $message, uid: 'u', objectId: 't', schemaKey: 'ticket_schema'));

		$this->config['register'] = '5';
		$this->openRegister       = false;
		self::assertSame(0, $this->service()->linkMessageTo(message: $message, uid: 'u', objectId: 't', schemaKey: 'ticket_schema'));

		self::assertSame([], $this->linked);
		self::assertStringContainsString('"register" is not configured', $this->warnings[0][0]);
	}//end testLinkMessageToRefusesWhatCannotBeLinked()

	/**
	 * A failing leaf call is logged with the entity and message, and not counted.
	 *
	 * @return void
	 */
	public function testLinkMessageToLogsAFailingLeaf(): void {
		$this->linkFails = true;

		$count = $this->service()->linkMessageTo(
			message: new MailMessageKey(mailAccountId: 3, mailMessageId: 44),
			uid: 'imap-9',
			objectId: 'ticket-1',
			schemaKey: 'ticket_schema',
		);

		self::assertSame(0, $count);
		self::assertSame(
			[['Pipelinq: email leaf linkEmail failed', ['entityType' => 'ticket', 'entityId' => 'ticket-1', 'messageId' => 44]]],
			$this->warnings
		);
	}//end testLinkMessageToLogsAFailingLeaf()

	/**
	 * A run on an owned account links each message, skips a failing one, and advances the cursor.
	 *
	 * @return void
	 */
	public function testRunForUserScansLinksAndAdvancesTheCursor(): void {
		$this->config['email_match_settings.alice'] = json_encode(['account' => 3, 'enabled' => true, 'cursor' => 9]);
		$this->results = [
			// ListAccounts: the account is the user's second.
			[['id' => 2, 'email' => 'a@x.nl', 'name' => 'A'], ['id' => 3, 'email' => 'b@x.nl', 'name' => 'B']],
			// ListInbound.
			[['id' => 10], ['id' => 12]],
			// Message 10: row, participants; then the settings read throws.
			[['id' => 10, 'uid' => 'u10']],
			[['email' => 'jan@example.com', 'type' => 0]],
			// Message 12: row, participants.
			[['id' => 12, 'uid' => 'u12']],
			[['email' => 'Jan@Example.com', 'type' => 0]],
		];
		// Read 1 is runForUser's own; read 2 (message 10) throws; read 3 (message 12) works.
		$this->throwOnRead['email_match_settings.alice'] = 1;

		$result = $this->service()->runForUser(userId: 'alice');

		self::assertSame(['linked' => 1, 'scanned' => 2], $result);
		self::assertSame([['c-1', 7, '12', 'u12']], $this->linked);
		self::assertContains(['Pipelinq: email match per-message failure', ['messageId' => 10]], $this->warnings);

		self::assertSame('email_match_status.alice', $this->written[0][0]);
		$status = json_decode($this->written[0][1], true);
		self::assertSame(1, $status['linked']);
		self::assertSame(2, $status['scanned']);
		self::assertNull($status['error']);
		self::assertSame('email_match_settings.alice', $this->written[1][0]);
		self::assertSame(
			['account' => 3, 'enabled' => true, 'excludedAddresses' => [], 'cursor' => 12],
			json_decode($this->written[1][1], true)
		);
	}//end testRunForUserScansLinksAndAdvancesTheCursor()

	/**
	 * A run with nothing new writes the status but keeps the cursor.
	 *
	 * @return void
	 */
	public function testRunForUserWithoutNewMessagesKeepsTheCursor(): void {
		$this->config['email_match_settings.alice'] = json_encode(['account' => 3, 'enabled' => true, 'cursor' => 9]);
		$this->results = [[['id' => 3]], []];

		self::assertSame(['linked' => 0, 'scanned' => 0], $this->service()->runForUser(userId: 'alice'));
		self::assertCount(1, $this->written);
		self::assertSame('email_match_status.alice', $this->written[0][0]);
	}//end testRunForUserWithoutNewMessagesKeepsTheCursor()

	/**
	 * An account the user does not own is not scanned.
	 *
	 * @return void
	 */
	public function testRunForUserRefusesAnAccountOfSomeoneElse(): void {
		$this->config['email_match_settings.alice'] = json_encode(['account' => 3, 'enabled' => true]);
		$this->results = [[['id' => 2], ['id' => 4]]];

		self::assertSame(['linked' => 0, 'scanned' => 0], $this->service()->runForUser(userId: 'alice'));
		self::assertSame([], $this->written);
	}//end testRunForUserRefusesAnAccountOfSomeoneElse()

	/**
	 * Settings that are not a JSON object read as the defaults; a string address list is split and cleaned.
	 *
	 * @return void
	 */
	public function testSettingsDefaultsAndStringAddressList(): void {
		$defaults = ['account' => 0, 'enabled' => false, 'excludedAddresses' => [], 'cursor' => 0];
		$this->config['email_match_settings.bob'] = '"just a string"';
		self::assertSame($defaults, $this->service()->getSettings(userId: 'bob'));

		$this->config['email_match_settings.bob'] = json_encode(
			[
				'account'           => '4',
				'enabled'           => 1,
				'excludedAddresses' => " Boss@Example.com,  not-an-address\nboss@example.com other@x.nl ",
				'cursor'            => '17',
			]
		);
		self::assertSame(
			['account' => 4, 'enabled' => true, 'excludedAddresses' => ['boss@example.com', 'other@x.nl'], 'cursor' => 17],
			$this->service()->getSettings(userId: 'bob')
		);

		$this->config['email_match_settings.bob'] = json_encode(['excludedAddresses' => ['a@b.nl', 42, null, 'A@B.nl']]);
		self::assertSame(['a@b.nl'], $this->service()->getSettings(userId: 'bob')['excludedAddresses']);

		$this->config['email_match_settings.bob'] = json_encode(['excludedAddresses' => 42]);
		self::assertSame([], $this->service()->getSettings(userId: 'bob')['excludedAddresses']);
	}//end testSettingsDefaultsAndStringAddressList()

	/**
	 * The status reads back as the defaults when absent or not an object, else with its values.
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md
	 *
	 * @return void
	 */
	public function testStatusReadBack(): void {
		$defaults = ['lastRunAt' => null, 'linked' => 0, 'scanned' => 0, 'error' => null];
		self::assertSame($defaults, $this->service()->getStatus(userId: 'carol'));

		$this->config['email_match_status.carol'] = 'not json';
		self::assertSame($defaults, $this->service()->getStatus(userId: 'carol'));

		$this->config['email_match_status.carol'] = json_encode(['linked' => '2', 'scanned' => 5, 'error' => 'Mail down', 'lastRunAt' => '2026-12-01T10:00:00+00:00']);
		self::assertSame(
			['lastRunAt' => '2026-12-01T10:00:00+00:00', 'linked' => 2, 'scanned' => 5, 'error' => 'Mail down'],
			$this->service()->getStatus(userId: 'carol')
		);

		$this->service()->writeStatus(userId: 'carol', linked: 1, scanned: 3, error: 'boom');
		$status = $this->service()->getStatus(userId: 'carol');
		self::assertSame('boom', $status['error']);
		self::assertSame(1, $status['linked']);
		self::assertNotNull($status['lastRunAt']);
	}//end testStatusReadBack()

	/**
	 * Without OpenRegister's object service, a message matches nothing and nothing is linked.
	 *
	 * @return void
	 */
	public function testWithoutObjectServiceNothingMatches(): void {
		$this->openRegister = false;
		$this->results      = [
			[['id' => 44, 'uid' => 'u44']],
			[['email' => 'jan@example.com', 'type' => 0]],
		];

		self::assertSame(0, $this->service()->matchAndLinkMessage(message: new MailMessageKey(mailAccountId: 3, mailMessageId: 44), userId: 'alice'));
		self::assertSame([], $this->linked);
	}//end testWithoutObjectServiceNothingMatches()
}//end class
