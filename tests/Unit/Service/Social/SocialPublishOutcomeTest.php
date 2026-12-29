<?php

/**
 * Unit tests for SocialPublishOutcome.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/social-posts/spec.md#requirement-publishing-runs-on-a-timed-job-one-account-at-a-time
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialPublishOutcome;
use PHPUnit\Framework\TestCase;

/**
 * The outcome of publishing one post.
 */
class SocialPublishOutcomeTest extends TestCase {

	/**
	 * A published post is accepted, carries its external id and url, and has no failure.
	 *
	 * @return void
	 */
	public function testPublishedIsAcceptedWithItsExternalId(): void {
		$outcome = SocialPublishOutcome::published(externalId: 'ext-1', url: 'https://x.example/p/1', cost: 0.05);

		$this->assertTrue(condition: $outcome->accepted);
		$this->assertSame(expected: 'ext-1', actual: $outcome->externalId);
		$this->assertSame(expected: 'https://x.example/p/1', actual: $outcome->url);
		$this->assertSame(expected: 0.05, actual: $outcome->cost);
		$this->assertSame(expected: '', actual: $outcome->failureCode);
	}//end testPublishedIsAcceptedWithItsExternalId()

	/**
	 * A refusal carries its code and reason and no external id.
	 *
	 * @return void
	 */
	public function testRefusedCarriesCodeAndReason(): void {
		$outcome = SocialPublishOutcome::refused(code: SocialGatewayResult::BUDGET_EXHAUSTED, reason: 'Out of budget.');

		$this->assertFalse(condition: $outcome->accepted);
		$this->assertSame(expected: '', actual: $outcome->externalId);
		$this->assertSame(expected: 'budget_exhausted', actual: $outcome->failureCode);
		$this->assertSame(expected: 'Out of budget.', actual: $outcome->failureReason);
	}//end testRefusedCarriesCodeAndReason()

	/**
	 * A gateway failure becomes a refusal with the gateway's code and reason.
	 *
	 * @return void
	 */
	public function testAGatewayFailureBecomesARefusal(): void {
		$gateway = SocialGatewayResult::failed(code: SocialGatewayResult::RELINK_NEEDED, reason: 'Token expired.', status: 401);

		$outcome = SocialPublishOutcome::fromGatewayFailure(result: $gateway);

		$this->assertFalse(condition: $outcome->accepted);
		$this->assertSame(expected: 'relink_needed', actual: $outcome->failureCode);
		$this->assertSame(expected: 'Token expired.', actual: $outcome->failureReason);
	}//end testAGatewayFailureBecomesARefusal()
}//end class
