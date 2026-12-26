<?php

/**
 * Scenario tests for the per-user settings and the no-match path of EmailMatchService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-per-user-matching-job-settings
 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-email-sync-must-be-configurable-per-user
 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-crm-email-to-entity-matching-job
 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-email-to-contact-matching-rule
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use ArrayObject;
use OCA\Pipelinq\Service\EmailMatchService;
use OCA\Pipelinq\Service\MailMessageKey;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Settings stay per user and off by default; a disabled account or an
 * unknown address links nothing.
 */
class EmailMatchScenarioTest extends TestCase {

	/**
	 * The app-config values the service wrote and reads, by key.
	 *
	 * @var ArrayObject<string, string>
	 */
	private ArrayObject $store;

	/**
	 * The services the container was asked for, in order.
	 *
	 * @var ArrayObject<int, string>
	 */
	private ArrayObject $asked;

	/**
	 * Set up the shared doubles' state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new ArrayObject(['register' => '5', 'contact_schema' => '7', 'client_schema' => '8']);
		$this->asked = new ArrayObject();
	}//end setUp()

	/**
	 * Build the service over the given Mail database double.
	 *
	 * @param IDBConnection $db The Mail database double.
	 *
	 * @return EmailMatchService
	 */
	private function service(IDBConnection $db): EmailMatchService {
		$objectService = new class {
			/**
			 * No CRM object matches anything.
			 *
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				return [];
			}//end findAll()
		};

		$asked = $this->asked;
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $name) use ($objectService, $asked) {
				$asked[] = $name;
				if ($name === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				throw new RuntimeException('unexpected service: ' . $name);
			}
		);

		$store = $this->store;
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($store[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use ($store): bool {
				$store[$key] = $value;
				return true;
			}
		);

		return new EmailMatchService(
			container: $container,
			appConfig: $appConfig,
			db: $db,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
	}//end service()

	/**
	 * A Mail database double that answers each query with the next result
	 * set and refuses every write.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $results The result sets, in query order.
	 *
	 * @return IDBConnection
	 */
	private function readOnlyDb(array $results): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use (&$results): IQueryBuilder {
				$rows = (array_shift($results) ?? []);
				$result = $this->createMock(originalClassName: IResult::class);
				$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
				$qb = $this->createMock(originalClassName: IQueryBuilder::class);
				foreach (['select', 'from', 'join', 'where', 'andWhere', 'setMaxResults', 'orderBy'] as $method) {
					$qb->method($method)->willReturnSelf();
				}

				foreach (['insert', 'update', 'delete', 'executeStatement'] as $write) {
					$qb->expects($this->never())->method($write);
				}

				$qb->method('expr')->willReturn($this->createMock(originalClassName: IExpressionBuilder::class));
				$qb->method('executeQuery')->willReturn($result);
				return $qb;
			}
		);

		return $db;
	}//end readOnlyDb()

	/**
	 * A user who never saved settings has matching switched off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-email-sync-must-be-configurable-per-user
	 */
	public function testANewUserHasMatchingSwitchedOff(): void {
		$settings = $this->service(db: $this->readOnlyDb(results: []))->getSettings(userId: 'newcomer');

		$this->assertFalse(condition: $settings['enabled']);
		$this->assertSame(expected: 0, actual: $settings['account']);
	}//end testANewUserHasMatchingSwitchedOff()

	/**
	 * Each user's settings are stored under their own app-config key, and
	 * saving one user's settings leaves the other's unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-per-user-matching-job-settings
	 */
	public function testSettingsAreStoredPerUser(): void {
		$service = $this->service(db: $this->readOnlyDb(results: []));

		$service->writeSettings(userId: 'alice', settings: ['account' => 3, 'enabled' => true, 'excludedAddresses' => ['boss@corp.nl']]);
		$service->writeSettings(userId: 'bob', settings: ['account' => 9, 'enabled' => false, 'excludedAddresses' => []]);
		$service->writeSettings(userId: 'bob', settings: ['account' => 11, 'enabled' => true, 'excludedAddresses' => ['x@y.nl']]);

		$this->assertArrayHasKey(key: 'email_match_settings.alice', array: $this->store->getArrayCopy());
		$this->assertArrayHasKey(key: 'email_match_settings.bob', array: $this->store->getArrayCopy());
		$this->assertSame(
			expected: ['account' => 3, 'enabled' => true, 'excludedAddresses' => ['boss@corp.nl'], 'cursor' => 0],
			actual: $service->getSettings(userId: 'alice')
		);
		$this->assertSame(
			expected: ['account' => 11, 'enabled' => true, 'excludedAddresses' => ['x@y.nl'], 'cursor' => 0],
			actual: $service->getSettings(userId: 'bob')
		);
	}//end testSettingsAreStoredPerUser()

	/**
	 * With sync disabled for the account the run reads no mail and links nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-crm-email-to-entity-matching-job
	 */
	public function testADisabledAccountLinksNothing(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$this->store['email_match_settings.alice'] = (string)json_encode(['account' => 3, 'enabled' => false, 'excludedAddresses' => [], 'cursor' => 0]);

		$result = $this->service(db: $db)->runForUser(userId: 'alice');

		$this->assertSame(expected: ['linked' => 0, 'scanned' => 0], actual: $result);
		$this->assertNotContains(needle: 'OCA\\OpenRegister\\Service\\EmailLinkService', haystack: $this->asked->getArrayCopy());
	}//end testADisabledAccountLinksNothing()

	/**
	 * An address no contact, client or organization domain knows matches
	 * nothing, and its message is not linked and not written to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-email-to-contact-matching-rule
	 * @spec openspec/specs/email-calendar-sync/spec.md#requirement-emails-must-be-automatically-linked-to-crm-contacts
	 */
	public function testAnUnknownAddressMatchesAndLinksNothing(): void {
		$message = ['id' => 44, 'uid' => 'imap-9', 'subject' => 'Hello', 'sent_at' => 1767225600, 'account_id' => 3];
		$service = $this->service(
			db: $this->readOnlyDb(results: [[$message], [['email' => 'unknown@example.nl', 'type' => 0]]])
		);

		$this->assertSame(
			expected: 0,
			actual: $service->matchAndLinkMessage(message: new MailMessageKey(mailAccountId: 3, mailMessageId: 44), userId: 'alice')
		);
		// The address was looked up in the CRM, and the email leaf was never asked to link.
		$this->assertContains(needle: 'OCA\\OpenRegister\\Service\\ObjectService', haystack: $this->asked->getArrayCopy());
		$this->assertNotContains(needle: 'OCA\\OpenRegister\\Service\\EmailLinkService', haystack: $this->asked->getArrayCopy());

		$this->assertSame(expected: [], actual: $service->matchEmailToEntities(address: 'unknown@example.nl'));
		$this->assertNull(actual: $service->matchDomainToOrganization(domain: 'example.nl'));
	}//end testAnUnknownAddressMatchesAndLinksNothing()
}//end class
