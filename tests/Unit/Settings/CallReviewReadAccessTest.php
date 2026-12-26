<?php

/**
 * Behavioural tests for who may read a call review, as the register declares it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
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
 *
 * @spec openspec/specs/call-review/spec.md#requirement-a-reviewer-scores-a-call-and-writes-coaching-points-req-crv-002
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The read rule of the callReview schema: the review group, the reviewer and the reviewed agent, nobody else.
 */
class CallReviewReadAccessTest extends TestCase {

	/**
	 * The read rules of the callReview schema as shipped.
	 *
	 * @return array<int, mixed> The read rules.
	 */
	private function readRules(): array {
		$file = dirname(__DIR__, 3).'/lib/Settings/register.d/99-zzzzzzzzzzz-call-review.json';
		$fragment = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['schemas']['callReview']['authorization']['read'];
	}//end readRules()

	/**
	 * Reading is limited to the call review group, the reviewer of the review and the agent whose call it is.
	 *
	 * @return void
	 */
	public function testOnlyTheReviewGroupTheReviewerAndTheReviewedAgentMayRead(): void {
		$this->assertSame(
			[
				'pipelinq-call-review',
				['group' => 'authenticated', 'match' => ['reviewer' => '$userId']],
				['group' => 'authenticated', 'match' => ['agent' => '$userId']],
			],
			$this->readRules()
		);
	}//end testOnlyTheReviewGroupTheReviewerAndTheReviewedAgentMayRead()

	/**
	 * No rule lets every signed-in user read a review: each authenticated grant is tied to the user's own id.
	 *
	 * @return void
	 */
	public function testNoRuleOpensAReviewToEveryAuthenticatedUser(): void {
		foreach ($this->readRules() as $rule) {
			if (is_string($rule) === true) {
				$this->assertNotContains($rule, ['authenticated', 'public', 'user'], 'a group rule open to everyone');
				continue;
			}

			$this->assertSame('authenticated', $rule['group']);
			$this->assertNotEmpty($rule['match'] ?? [], 'an authenticated grant without a match opens the review to everyone');
			foreach ($rule['match'] as $value) {
				$this->assertSame('$userId', $value);
			}
		}
	}//end testNoRuleOpensAReviewToEveryAuthenticatedUser()
}//end class
