<?php

/**
 * Unit tests for the repair and web form value carriers.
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
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use Error;
use OCA\Pipelinq\BackgroundJob\ReminderWindow;
use OCA\Pipelinq\Repair\ShardTable;
use OCA\Pipelinq\Repair\SlugRenameRun;
use OCA\Pipelinq\Repair\Support\SlugMove;
use OCA\Pipelinq\Service\Portal\PortalClient;
use OCA\Pipelinq\Service\Portal\PortalLoginRun;
use OCA\Pipelinq\Service\WebForm\WriteCheck;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with and refuses to be
 * changed afterwards, so a step that reads it cannot see a different value.
 */
#[CoversClass(\OCA\Pipelinq\Repair\ShardTable::class)]
#[CoversClass(\OCA\Pipelinq\Repair\SlugRenameRun::class)]
#[CoversClass(\OCA\Pipelinq\Repair\Support\SlugMove::class)]
#[CoversClass(\OCA\Pipelinq\Service\WebForm\WriteCheck::class)]
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalLoginRun::class)]
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ReminderWindow::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalClient::class)]
class RepairAndWebFormValueCarriersTest extends TestCase {
	/**
	 * A shard table keeps its name and column order.
	 *
	 * @return void
	 */
	public function testShardTableKeepsNameAndColumns(): void {
		$table = new ShardTable('oc_pipelinq_lead_shard', ['id', 'titel', 'status']);

		$this->assertSame('oc_pipelinq_lead_shard', $table->name);
		$this->assertSame(['id', 'titel', 'status'], $table->columns);

		$this->expectException(Error::class);
		$table->name = 'other';
	}//end testShardTableKeepsNameAndColumns()

	/**
	 * A slug move keeps both ends and cannot be edited.
	 *
	 * @return void
	 */
	public function testSlugMoveKeepsBothSlugs(): void {
		$move = new SlugMove('lead', 'pipelinq-lead');

		$this->assertSame('lead', $move->from);
		$this->assertSame('pipelinq-lead', $move->to);

		$this->expectException(Error::class);
		$move->to = 'changed';
	}//end testSlugMoveKeepsBothSlugs()

	/**
	 * A rename run exposes the very output and move it was given.
	 *
	 * @return void
	 */
	public function testSlugRenameRunKeepsOutputAndMove(): void {
		$output = $this->createMock(IOutput::class);
		$move   = new SlugMove('client', 'pipelinq-client');
		$run    = new SlugRenameRun($output, $move);

		$this->assertSame($output, $run->output);
		$this->assertSame($move, $run->move);
		$this->assertSame('pipelinq-client', $run->move->to);
	}//end testSlugRenameRunKeepsOutputAndMove()

	/**
	 * A write check keeps its questions, including the unbound null case.
	 *
	 * @return void
	 */
	public function testWriteCheckKeepsQuestionsAndNamedFlag(): void {
		$questions = ['q1' => ['type' => 'text']];
		$bound     = new WriteCheck($questions, true);
		$unbound   = new WriteCheck(null, false);

		$this->assertSame($questions, $bound->questions);
		$this->assertTrue($bound->named);
		$this->assertNull($unbound->questions);
		$this->assertFalse($unbound->named);
	}//end testWriteCheckKeepsQuestionsAndNamedFlag()

	/**
	 * A login run starts without an account, which later steps may fill in.
	 *
	 * @return void
	 */
	public function testPortalLoginRunStartsEmptyAndAcceptsAccount(): void {
		$client = new PortalClient('iphash', 'uahash');
		$run    = new PortalLoginRun('tenant-1', $client);

		$this->assertSame('tenant-1', $run->tenantId);
		$this->assertSame($client, $run->client);
		$this->assertSame([], $run->account);
		$this->assertSame('', $run->accountId);

		$run->account   = ['failures' => 0];
		$run->accountId = 'acc-9';
		$this->assertSame(['failures' => 0], $run->account);
		$this->assertSame('acc-9', $run->accountId);
	}//end testPortalLoginRunStartsEmptyAndAcceptsAccount()

	/**
	 * A reminder window keeps its bounds and cannot be moved.
	 *
	 * @return void
	 */
	public function testReminderWindowKeepsBounds(): void {
		$window = new ReminderWindow('2026-12-28T09:00:00+00:00', '2026-12-28T10:00:00+00:00');

		$this->assertSame('2026-12-28T09:00:00+00:00', $window->startIso);
		$this->assertSame('2026-12-28T10:00:00+00:00', $window->endIso);

		$this->expectException(Error::class);
		$window->endIso = 'later';
	}//end testReminderWindowKeepsBounds()
}//end class
