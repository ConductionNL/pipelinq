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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The network and publish mode of a social account row.
 */
#[CoversClass(\OCA\Pipelinq\Service\PublishingAccount::class)]
class PublishingAccountTest extends TestCase {

	/**
	 * An account row gives its network and publish mode.
	 *
	 * @return void
	 */
	public function testAnAccountRowGivesItsNetworkAndMode(): void {
		$account = new PublishingAccount(id: 'acc-1', row: ['network' => 'mastodon', 'publishMode' => 'container']);

		$this->assertSame(expected: 'mastodon', actual: $account->network());
		$this->assertSame(expected: 'container', actual: $account->publishMode());
	}//end testAnAccountRowGivesItsNetworkAndMode()

	/**
	 * A row without a publish mode publishes through the api.
	 *
	 * @return void
	 */
	public function testTheModeDefaultsToApi(): void {
		$account = new PublishingAccount(id: 'acc-1', row: ['network' => 'linkedin']);

		$this->assertSame(expected: 'api', actual: $account->publishMode());
	}//end testTheModeDefaultsToApi()

	/**
	 * An account that was not found has no network and still publishes through the api.
	 *
	 * @return void
	 */
	public function testAMissingRowHasNoNetwork(): void {
		$account = new PublishingAccount(id: 'gone', row: null);

		$this->assertSame(expected: '', actual: $account->network());
		$this->assertSame(expected: 'api', actual: $account->publishMode());
	}//end testAMissingRowHasNoNetwork()
}//end class
