<?php

/**
 * Whether an account owns an addressbook: one that never signed in has none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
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

/**
 * The read over a fake addressbooks table.
 *
 * @covers \OCA\Pipelinq\Service\AccountAddressBook
 */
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
	 * Build the reader over a table that holds rows for these principals.
	 *
	 * @param array<int, string> $principals The owners of the addressbooks in the table.
	 * @param bool               $fails      Whether the read throws.
	 * @param LoggerInterface    $logger     The logger.
	 *
	 * @return AccountAddressBook The reader.
	 */
	private function reader(array $principals, bool $fails = false, ?LoggerInterface $logger = null): AccountAddressBook {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			static fn (string $column, string $value): string => $column.' = '.$value
		);

		$query = $this->createMock(IQueryBuilder::class);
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

		if ($fails === true) {
			$query->method('executeQuery')->willThrowException(new RuntimeException('no such table'));
		} else {
			$query->method('executeQuery')->willReturnCallback(
				function () use ($principals): IResult {
					$result = $this->createMock(IResult::class);
					$result->method('fetch')->willReturn(
						in_array($this->askedPrincipal, $principals, true) === true ? ['id' => 7] : false
					);
					return $result;
				}
			);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		return new AccountAddressBook($db, $logger ?? $this->createMock(LoggerInterface::class));
	}//end reader()

	/**
	 * An account that signed in owns its addressbook; one that never did owns none.
	 *
	 * @return void
	 */
	public function testAnAccountOwnsAnAddressbookOnlyWhenTheTableHasOneForIt(): void {
		$reader = $this->reader(principals: ['principals/users/anna']);

		$this->assertTrue($reader->owns(userId: 'anna'));
		$this->assertSame('addressbooks', $this->askedTable);
		$this->assertSame('principals/users/anna', $this->askedPrincipal);

		$this->assertFalse($reader->owns(userId: 'form-bot'));
		$this->assertSame('principals/users/form-bot', $this->askedPrincipal);
	}//end testAnAccountOwnsAnAddressbookOnlyWhenTheTableHasOneForIt()

	/**
	 * An empty uid owns nothing and is not looked up.
	 *
	 * @return void
	 */
	public function testAnEmptyUidOwnsNone(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->assertFalse((new AccountAddressBook($db, $this->createMock(LoggerInterface::class)))->owns(userId: ''));
	}//end testAnEmptyUidOwnsNone()

	/**
	 * A failed read is unknown, not "none", and is logged.
	 *
	 * @return void
	 */
	public function testAFailedReadIsUnknown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertNull($this->reader(principals: [], fails: true, logger: $logger)->owns(userId: 'anna'));
	}//end testAFailedReadIsUnknown()
}//end class
