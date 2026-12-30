<?php

/**
 * Behavioural tests for the value carriers of the repair steps and the ZGW and WhatsApp services.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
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

namespace OCA\Pipelinq\Tests\Unit\Repair;

use Error;
use OCA\Pipelinq\Repair\ShardTable;
use OCA\Pipelinq\Repair\SlugRenameRun;
use OCA\Pipelinq\Repair\Support\SlugMove;
use OCA\Pipelinq\Service\Provider\WhatsAppSendFailure;
use OCA\Pipelinq\Service\Zgw\NrcConnection;
use OCA\Pipelinq\Service\Zgw\ZrcConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with, and the two ZGW connections stay separate types.
 */
#[CoversClass(\OCA\Pipelinq\Repair\ShardTable::class)]
#[CoversClass(\OCA\Pipelinq\Repair\SlugRenameRun::class)]
#[CoversClass(\OCA\Pipelinq\Repair\Support\SlugMove::class)]
#[CoversClass(\OCA\Pipelinq\Service\Provider\WhatsAppSendFailure::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\NrcConnection::class)]
#[CoversClass(\OCA\Pipelinq\Service\Zgw\ZrcConnection::class)]
class RepairValueCarriersTest extends TestCase {

	/**
	 * ShardTable keeps the table name and its column list in order.
	 *
	 * @return void
	 */
	public function testShardTableKeepsNameAndColumns(): void {
		$table = new ShardTable('pipelinq_shard', ['id', 'slug', 'uuid']);

		$this->assertSame('pipelinq_shard', $table->name);
		$this->assertSame(['id', 'slug', 'uuid'], $table->columns);
	}//end testShardTableKeepsNameAndColumns()

	/**
	 * SlugMove keeps the old slug as from and the new slug as to.
	 *
	 * @return void
	 */
	public function testSlugMoveKeepsDirection(): void {
		$move = new SlugMove('old-slug', 'new-slug');

		$this->assertSame('old-slug', $move->from);
		$this->assertSame('new-slug', $move->to);
	}//end testSlugMoveKeepsDirection()

	/**
	 * SlugRenameRun gives back the very same output and move it was built with.
	 *
	 * @return void
	 */
	public function testSlugRenameRunKeepsOutputAndMove(): void {
		$output = $this->createMock(IOutput::class);
		$move   = new SlugMove('a', 'b');
		$run    = new SlugRenameRun($output, $move);

		$this->assertSame($output, $run->output);
		$this->assertSame($move, $run->move);
		$this->assertSame('b', $run->move->to);
	}//end testSlugRenameRunKeepsOutputAndMove()

	/**
	 * WhatsAppSendFailure keeps the provider and the error text.
	 *
	 * @return void
	 */
	public function testWhatsAppSendFailureKeepsProviderAndError(): void {
		$failure = new WhatsAppSendFailure('wa-1', 'number not registered');

		$this->assertSame('wa-1', $failure->providerId);
		$this->assertSame('number not registered', $failure->error);
	}//end testWhatsAppSendFailureKeepsProviderAndError()

	/**
	 * NrcConnection and ZrcConnection each keep their client and url, and are not interchangeable.
	 *
	 * @return void
	 */
	public function testZgwConnectionsKeepClientAndUrl(): void {
		$client = ['clientId' => 'c1', 'secret' => 's1'];
		$nrc    = new NrcConnection($client, 'https://nrc.example/api');
		$zrc    = new ZrcConnection($client, 'https://zrc.example/api');

		$this->assertSame($client, $nrc->client);
		$this->assertSame('https://nrc.example/api', $nrc->url);
		$this->assertSame($client, $zrc->client);
		$this->assertSame('https://zrc.example/api', $zrc->url);
		$this->assertNotInstanceOf(NrcConnection::class, $zrc);
	}//end testZgwConnectionsKeepClientAndUrl()

	/**
	 * A carrier cannot be changed after it is built.
	 *
	 * @return void
	 */
	public function testCarriersAreReadOnly(): void {
		$move = new SlugMove('a', 'b');

		$this->expectException(Error::class);
		// @phpstan-ignore-next-line Writing a readonly property is the point of this test.
		$move->to = 'c';
	}//end testCarriersAreReadOnly()
}//end class
