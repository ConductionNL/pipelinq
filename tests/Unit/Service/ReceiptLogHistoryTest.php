<?php

/**
 * Unit tests for ReceiptLogHistory: the successful prints and mails of a
 * transaction, and the newest of each.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pos-receipt-engine/spec.md#requirement-a-transaction-page-shows-its-receipt-history
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReceiptLogHistory;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReceiptLogHistory.
 */
class ReceiptLogHistoryTest extends TestCase {

	/**
	 * Failed entries are dropped; mails and prints are split.
	 *
	 * @return void
	 */
	public function testSuccessfulSplitsPrintsAndMailsWithoutFailures(): void {
		$logs = [
			['id' => 'p1', 'action' => 'print'],
			['id' => 'm1', 'action' => 'email', 'status' => 'success'],
			['id' => 'p2', 'action' => 'print', 'status' => 'failed'],
			['id' => 'p3'],
		];

		[$prints, $mails] = (new ReceiptLogHistory())->successful(logs: $logs);

		$this->assertSame(expected: ['p1', 'p3'], actual: array_column($prints, 'id'));
		$this->assertSame(expected: ['m1'], actual: array_column($mails, 'id'));
	}//end testSuccessfulSplitsPrintsAndMailsWithoutFailures()

	/**
	 * The newest entry is the one with the latest printedAt; none gives [].
	 *
	 * @return void
	 */
	public function testNewestPicksTheLatestPrintedAt(): void {
		$history = new ReceiptLogHistory();
		$logs    = [
			['id' => 'a', 'printedAt' => '2026-12-01T10:00:00+00:00'],
			['id' => 'b', 'printedAt' => '2026-12-03T10:00:00+00:00'],
			['id' => 'c', 'printedAt' => '2026-12-02T10:00:00+00:00'],
		];

		$this->assertSame(expected: 'b', actual: $history->newest(logs: $logs)['id']);
		$this->assertSame(expected: [], actual: $history->newest(logs: []));
	}//end testNewestPicksTheLatestPrintedAt()
}//end class
