<?php

/**
 * Whether an account owns an addressbook: one that never signed in has none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AccountAddressBook;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The read over a fake addressbooks table.
 */
#[CoversClass(\OCA\Pipelinq\Service\AccountAddressBook::class)]
class AccountAddressBookTest extends TestCase {
	/**
	 * The principal the last query asked for.
	 *
	 * @var string|null
	 */
	private ?string $askedPrincipal = null;

	/**
	 * The table the last query read.
	 *
	 * @var string|null
	 */
	private ?string $askedTable = null;

	/**
	 * Build the reader over a table that holds addressbooks for these principals.
	 *
	 * @param array<int, string>   $principals The owners of the addressbooks in the table.
	 * @param bool                 $fails      Whether the read throws.
	 * @param LoggerInterface|null $logger     The logger.
	 *
	 * @return AccountAddressBook The reader.
	 */
	private function reader(array $principals, bool $fails = false, ?LoggerInterface $logger = null): AccountAddressBook {
		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('eq')->willReturn('principaluri = :principal');

		$query = $this->createMock(originalClassName: IQueryBuilder::class);
		$query->method('expr')->willReturn($expr);
		$query->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$this->askedPrincipal = (string)$value;
				return ':principal';
			}
		);
		$query->method('select')->willReturnSelf();
		$query->method('from')->willReturnCallback(
			function (string $table) use ($query): IQueryBuilder {
				$this->askedTable = $table;
				return $query;
			}
		);
		$query->method('where')->willReturnSelf();
		$query->method('setMaxResults')->willReturnSelf();
		$query->method('executeQuery')->willReturnCallback(
			function () use ($principals, $fails): IResult {
				if ($fails === true) {
					throw new RuntimeException('no such table');
				}

				$row = false;
				if (in_array(needle: $this->askedPrincipal, haystack: $principals, strict: true) === true) {
					$row = ['id' => 7];
				}

				$result = $this->createMock(originalClassName: IResult::class);
				$result->method('fetch')->willReturn($row);
				return $result;
			}
		);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		return new AccountAddressBook(db: $db, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
	}//end reader()

	/**
	 * An account that signed in owns its addressbook; one that never did owns none.
	 *
	 * @return void
	 */
	public function testAnAccountOwnsAnAddressbookOnlyWhenTheTableHasOneForIt(): void {
		$reader = $this->reader(principals: ['principals/users/anna']);

		$this->assertTrue(condition: $reader->owns(userId: 'anna'));
		$this->assertSame(expected: 'addressbooks', actual: $this->askedTable);
		$this->assertSame(expected: 'principals/users/anna', actual: $this->askedPrincipal);

		$this->assertFalse(condition: $reader->owns(userId: 'form-bot'));
		$this->assertSame(expected: 'principals/users/form-bot', actual: $this->askedPrincipal);
	}//end testAnAccountOwnsAnAddressbookOnlyWhenTheTableHasOneForIt()

	/**
	 * An empty uid owns nothing and is not looked up.
	 *
	 * @return void
	 */
	public function testAnEmptyUidOwnsNone(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$reader = new AccountAddressBook(db: $db, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertFalse(condition: $reader->owns(userId: ''));
	}//end testAnEmptyUidOwnsNone()

	/**
	 * A failed read is unknown, not "none", and is logged.
	 *
	 * @return void
	 */
	public function testAFailedReadIsUnknown(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertNull(actual: $this->reader(principals: [], fails: true, logger: $logger)->owns(userId: 'anna'));
	}//end testAFailedReadIsUnknown()
}//end class
