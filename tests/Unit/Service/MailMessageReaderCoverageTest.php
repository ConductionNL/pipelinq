<?php

/**
 * Coverage tests for MailMessageReader::listInbound.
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
 *
 * @spec openspec/specs/email-calendar-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\MailMessageReader;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the inbound-message cursor listing.
 *
 *
 * @spec openspec/specs/email-calendar-sync/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\MailMessageReader::class)]
class MailMessageReaderCoverageTest extends TestCase {
	/**
	 * Rows come back as integer ids, the cursor parameters are bound, the
	 * page is capped at 200 and the cursor is closed.
	 *
	 * @return void
	 */
	public function testListInboundReturnsIntegerIdsAfterTheCursor(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(['id' => '7'], ['id' => '9'], [], false);
		$result->expects($this->once())->method('closeCursor');

		$params = [];
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'join', 'where', 'andWhere', 'orderBy'] as $method) {
			$qb->method($method)->willReturnSelf();
		}
		$qb->expects($this->once())->method('setMaxResults')->with(200)->willReturnSelf();
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturnCallback(
			static function ($value) use (&$params): string {
				$params[] = $value;
				return ':p' . count($params);
			}
		);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$rows = (new MailMessageReader(db: $db, logger: $logger))->listInbound(accountId: 3, sinceId: 5);

		$this->assertSame([['id' => 7], ['id' => 9], ['id' => 0]], $rows);
		$this->assertSame([3, 5], $params);
	}//end testListInboundReturnsIntegerIdsAfterTheCursor()

	/**
	 * A failing query is logged and answers an empty list.
	 *
	 * @return void
	 */
	public function testListInboundAnswersEmptyWhenTheQueryFails(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no mail tables'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Pipelinq: listInboundMessages failed');

		$this->assertSame([], (new MailMessageReader(db: $db, logger: $logger))->listInbound(accountId: 3, sinceId: 0));
	}//end testListInboundAnswersEmptyWhenTheQueryFails()
}//end class
