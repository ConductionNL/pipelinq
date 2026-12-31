<?php

/**
 * Tests for PublishingAccount.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PublishingAccount;
use PHPUnit\Framework\TestCase;

/**
 * The account a post is published to: its network and how it publishes.
 */
final class PublishingAccountPr6276Test extends TestCase {

	public function testAnAccountThatNoLongerExistsHasNoNetwork(): void {
		$account = new PublishingAccount(id: 'acc-1', row: null);

		$this->assertSame('acc-1', $account->id);
		$this->assertSame('', $account->network());
	}//end testAnAccountThatNoLongerExistsHasNoNetwork()

	public function testTheNetworkIsReadFromTheRow(): void {
		$this->assertSame('linkedin', (new PublishingAccount(id: 'a', row: ['network' => 'linkedin']))->network());
		$this->assertSame('', (new PublishingAccount(id: 'a', row: []))->network());
	}//end testTheNetworkIsReadFromTheRow()

	public function testAnAccountPublishesThroughItsAdapterUnlessItSaysShare(): void {
		$this->assertSame('api', (new PublishingAccount(id: 'a', row: []))->publishMode());
		$this->assertSame('api', (new PublishingAccount(id: 'a', row: null))->publishMode());
		$this->assertSame('share', (new PublishingAccount(id: 'a', row: ['publishMode' => 'share']))->publishMode());
	}//end testAnAccountPublishesThroughItsAdapterUnlessItSaysShare()
}//end class
