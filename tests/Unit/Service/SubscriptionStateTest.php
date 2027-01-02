<?php

/**
 * Unit tests for SubscriptionState.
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\SubscriptionService;
use OCA\Pipelinq\Service\SubscriptionState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The membership states are stored on every subscription, so their names must not change.
 */
#[CoversClass(SubscriptionState::class)]
class SubscriptionStateTest extends TestCase {

	/**
	 * Every state is listed once, in the order a list's counts are reported.
	 *
	 * @return void
	 */
	public function testAllListsTheFourStatesInReportingOrder(): void {
		$this->assertSame(expected: ['pending', 'confirmed', 'unsubscribed', 'bounced'], actual: SubscriptionState::all());
	}//end testAllListsTheFourStatesInReportingOrder()

	/**
	 * The service keeps its old constants, with the same names.
	 *
	 * @return void
	 */
	public function testTheServiceConstantsNameTheSameStates(): void {
		$this->assertSame(expected: SubscriptionState::PENDING, actual: SubscriptionService::STATE_PENDING);
		$this->assertSame(expected: SubscriptionState::CONFIRMED, actual: SubscriptionService::STATE_CONFIRMED);
		$this->assertSame(expected: SubscriptionState::UNSUBSCRIBED, actual: SubscriptionService::STATE_UNSUBSCRIBED);
		$this->assertSame(expected: SubscriptionState::BOUNCED, actual: SubscriptionService::STATE_BOUNCED);
	}//end testTheServiceConstantsNameTheSameStates()
}//end class
