<?php

/**
 * TransportRow: the legacy transport row and a row's daily cap.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing\Transport;

use OCA\Pipelinq\Service\Marketing\Transport\TransportRow;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The synthesised legacy provider row, and when a row is still under its daily limit.
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\Transport\TransportRow::class)]
class TransportRowTest extends TestCase {

	/**
	 * A Blast's legacy connector source becomes an active, uncapped SendGrid provider row.
	 *
	 * @return void
	 */
	public function testTheLegacyRowIsAnUncappedSendgridProvider(): void {
		$this->assertSame(
			[
				'kind' => 'provider',
				'provider' => 'sendgrid',
				'connectorSourceId' => 'src-1',
				'dailyLimit' => 0,
				'sentToday' => 0,
				'active' => true,
			],
			(new TransportRow())->legacyProvider(connectorSourceId: 'src-1')
		);
	}//end testTheLegacyRowIsAnUncappedSendgridProvider()

	/**
	 * No limit is always under it; a limit is under it until the count reaches it.
	 *
	 * @return void
	 */
	public function testARowIsUnderItsDailyLimitUntilTheCountReachesIt(): void {
		$rows = new TransportRow();

		$this->assertTrue($rows->underDailyLimit(transport: []));
		$this->assertTrue($rows->underDailyLimit(transport: ['dailyLimit' => 0, 'sentToday' => 900]));
		$this->assertTrue($rows->underDailyLimit(transport: ['dailyLimit' => 10, 'sentToday' => 9]));
		$this->assertFalse($rows->underDailyLimit(transport: ['dailyLimit' => 10, 'sentToday' => 10]));
	}//end testARowIsUnderItsDailyLimitUntilTheCountReachesIt()
}//end class
