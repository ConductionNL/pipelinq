<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Mail\Service;

if (class_exists(MailManager::class) === false) {
	/**
	 * Marker stub: ConnectedMailReader::read() only checks that Mail's
	 * MailManager exists; the instance itself comes from the container.
	 */
	class MailManager {
	}//end class
}

namespace OCA\Pipelinq\Tests\Unit\Service\Mail;

use OCA\Pipelinq\Service\Mail\ConnectedMailReader;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Coverage tests for ConnectedMailReader::read() against both getSource()
 * signatures of the Mail app.
 */
#[CoversClass(\OCA\Pipelinq\Service\Mail\ConnectedMailReader::class)]
class ConnectedMailReaderCoverageTest extends TestCase {

	private const SOURCE = "Subject: Eerste\r\nSubject: Tweede\r\n\r\nbody";

	/**
	 * Build a reader whose container hands out the given manager.
	 *
	 * @param object $manager The Mail manager fake.
	 * @param object|null $client The IMAP client the factory returns.
	 * @param int $mailboxAccount The account id the message's mailbox belongs to.
	 *
	 * @return ConnectedMailReader
	 */
	private function reader(object $manager, ?object $client = null, int $mailboxAccount = 7): ConnectedMailReader {
		$account = new \stdClass();
		$accounts = new class($account) {
			public function __construct(private object $account) {
			}

			public function find(string $userId, int $accountId): object {
				return $this->account;
			}
		};
		$factory = new class($client) {
			public function __construct(private ?object $client) {
			}

			public function getClient(object $account): object {
				return $this->client;
			}
		};
		$manager->mailboxAccount = $mailboxAccount;

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				'OCA\\Mail\\Service\\AccountService' => $accounts,
				'OCA\\Mail\\Service\\MailManager' => $manager,
				'OCA\\Mail\\IMAP\\IMAPClientFactory' => $factory,
			}
		);

		return new ConnectedMailReader($container);
	}//end reader()

	public function testReadReturnsNullWithoutUser(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull((new ConnectedMailReader($container))->read(userId: '', accountId: 7, messageId: 1));
	}//end testReadReturnsNullWithoutUser()

	public function testReadReturnsNullWhenMessageBelongsToAnotherAccount(): void {
		$manager = new LegacySourceManager();

		$this->assertNull($this->reader(manager: $manager, mailboxAccount: 99)->read(userId: 'u', accountId: 7, messageId: 1));
		$this->assertSame([], $manager->sourceCalls);
	}//end testReadReturnsNullWhenMessageBelongsToAnotherAccount()

	public function testReadUsesLegacyGetSourceSignature(): void {
		$manager = new LegacySourceManager();

		$result = $this->reader(manager: $manager)->read(userId: 'u', accountId: 7, messageId: 1);

		$this->assertSame('Eerste', $result['subject']);
		$this->assertSame(self::SOURCE, $result['source']);
		$this->assertSame([['name' => 'a.pdf', 'mimeType' => 'application/pdf', 'content' => '%PDF']], $result['attachments']);
		$this->assertSame([['INBOX', 42]], $manager->sourceCalls);
	}//end testReadUsesLegacyGetSourceSignature()

	public function testReadOpensAndLogsOutAnImapClientForClientSignature(): void {
		$manager = new ClientSourceManager();
		$client = new class {
			public int $logouts = 0;

			public function logout(): void {
				$this->logouts++;
			}
		};

		$result = $this->reader(manager: $manager, client: $client)->read(userId: 'u', accountId: 7, messageId: 1);

		$this->assertSame(self::SOURCE, $result['source']);
		$this->assertSame([$client], $manager->clients);
		$this->assertSame(1, $client->logouts);
	}//end testReadOpensAndLogsOutAnImapClientForClientSignature()

	public function testReadDoesNotRequireLogoutAndPropagatesSourceErrors(): void {
		$manager = new ClientSourceManager();
		$manager->fail = true;

		$this->expectException(RuntimeException::class);
		$this->reader(manager: $manager, client: new \stdClass())->read(userId: 'u', accountId: 7, messageId: 1);
	}//end testReadDoesNotRequireLogoutAndPropagatesSourceErrors()
}//end class

/**
 * Shared message/mailbox behaviour of the manager fakes.
 */
abstract class FakeMailManagerBase {

	public int $mailboxAccount = 7;

	public function getMessage(string $userId, int $messageId): object {
		return new class {
			public function getMailboxId(): int {
				return 3;
			}

			public function getUid(): int {
				return 42;
			}
		};
	}//end getMessage()

	public function getMailbox(string $userId, int $mailboxId): object {
		return new class($this->mailboxAccount) {
			public function __construct(private int $accountId) {
			}

			public function getAccountId(): int {
				return $this->accountId;
			}

			public function getName(): string {
				return 'INBOX';
			}
		};
	}//end getMailbox()

	public function getMailAttachments(object $account, object $mailbox, object $message): array {
		return [
			new class {
				public function getContent(): string {
					return '%PDF';
				}

				public function getName(): string {
					return 'a.pdf';
				}

				public function getType(): string {
					return 'application/pdf';
				}
			},
		];
	}//end getMailAttachments()
}//end class

/**
 * Mail < 5: getSource(account, mailbox, uid).
 */
class LegacySourceManager extends FakeMailManagerBase {

	/**
	 * @var array<int, array{0: string, 1: int}>
	 */
	public array $sourceCalls = [];

	public function getSource(object $account, string $mailbox, int $uid): string {
		$this->sourceCalls[] = [$mailbox, $uid];
		return "Subject: Eerste\r\nSubject: Tweede\r\n\r\nbody";
	}//end getSource()
}//end class

/**
 * Mail >= 5: getSource(client, account, mailbox, uid).
 */
class ClientSourceManager extends FakeMailManagerBase {

	/**
	 * @var array<int, object>
	 */
	public array $clients = [];

	public bool $fail = false;

	public function getSource(object $client, object $account, string $mailbox, int $uid): string {
		if ($this->fail === true) {
			throw new RuntimeException('imap down');
		}

		$this->clients[] = $client;
		return "Subject: Eerste\r\nSubject: Tweede\r\n\r\nbody";
	}//end getSource()
}//end class
