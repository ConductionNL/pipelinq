<?php

/**
 * Behavioural tests for PublishingAccount.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\PublishingAccount;
use PHPUnit\Framework\TestCase;

/**
 * The network and publish mode are read from the account row, with defaults.
 *
 * @covers \OCA\Pipelinq\Service\PublishingAccount
 */
class PublishingAccountTest extends TestCase {

	/**
	 * The network comes from the row.
	 *
	 * @return void
	 */
	public function testNetworkIsReadFromTheRow(): void {
		$account = new PublishingAccount(id: 'a1', row: ['network' => 'mastodon']);

		$this->assertSame('mastodon', $account->network());
	}//end testNetworkIsReadFromTheRow()

	/**
	 * A missing row gives an empty network, and a row without one does too.
	 *
	 * @return void
	 */
	public function testMissingNetworkIsEmpty(): void {
		$this->assertSame('', (new PublishingAccount(id: 'a1', row: null))->network());
		$this->assertSame('', (new PublishingAccount(id: 'a1', row: []))->network());
	}//end testMissingNetworkIsEmpty()

	/**
	 * The publish mode defaults to api and follows the row when set.
	 *
	 * @return void
	 */
	public function testPublishModeDefaultsToApi(): void {
		$this->assertSame('api', (new PublishingAccount(id: 'a1', row: null))->publishMode());
		$this->assertSame('api', (new PublishingAccount(id: 'a1', row: ['network' => 'x']))->publishMode());
		$this->assertSame('container', (new PublishingAccount(id: 'a1', row: ['publishMode' => 'container']))->publishMode());
	}//end testPublishModeDefaultsToApi()
}//end class
