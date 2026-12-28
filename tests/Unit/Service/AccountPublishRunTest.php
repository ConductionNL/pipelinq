<?php

/**
 * Unit tests for AccountPublishRun.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AccountPublishRun;
use OCA\Pipelinq\Service\PublishingAccount;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AccountPublishRun.
 */
class AccountPublishRunTest extends TestCase {

	/**
	 * A run keeps the post and the account, and starts without a publication row.
	 *
	 * @return void
	 */
	public function testStartsWithoutAPublicationRow(): void {
		$account = new PublishingAccount(id: 'acc-1', row: ['handle' => '@pipelinq']);
		$post = ['id' => 'post-1', 'body' => 'Hello'];

		$run = new AccountPublishRun(post: $post, account: $account);

		$this->assertSame($post, $run->post);
		$this->assertSame($account, $run->account);
		$this->assertSame([], $run->publication);
	}//end testStartsWithoutAPublicationRow()

	/**
	 * The publication row is the one mutable part: setting it on one run leaves another run alone.
	 *
	 * @return void
	 */
	public function testThePublicationRowBelongsToOneRun(): void {
		$account = new PublishingAccount(id: 'acc-1', row: null);
		$first = new AccountPublishRun(post: ['id' => 'p1'], account: $account);
		$second = new AccountPublishRun(post: ['id' => 'p2'], account: $account);

		$first->publication = ['status' => 'published'];

		$this->assertSame(['status' => 'published'], $first->publication);
		$this->assertSame([], $second->publication);
	}//end testThePublicationRowBelongsToOneRun()
}//end class
