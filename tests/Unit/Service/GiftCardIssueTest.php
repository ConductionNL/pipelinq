<?php

/**
 * Tests for GiftCardIssue.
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
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\GiftCardIssue;
use PHPUnit\Framework\TestCase;

/**
 * The terms a gift card is issued with.
 */
class GiftCardIssueTest extends TestCase {

	/**
	 * An issue without channel or validity is a one-year purchase.
	 *
	 * @return void
	 */
	public function testTheTermsDefaultToAYearAndAPurchase(): void {
		$issue = new GiftCardIssue(programmeId: null, initialBalance: 25.0);

		$this->assertSame(expected: 365, actual: $issue->expiryDays);
		$this->assertSame(expected: 'purchased', actual: $issue->channel);
		$this->assertNull(actual: $issue->issuedIn);
		$this->assertNull(actual: $issue->programmeId);
		$this->assertSame(expected: 25.0, actual: $issue->initialBalance);
	}//end testTheTermsDefaultToAYearAndAPurchase()

	/**
	 * Every given term is kept as given.
	 *
	 * @return void
	 */
	public function testTheGivenTermsAreKept(): void {
		$issue = new GiftCardIssue(programmeId: 'p-1', initialBalance: 10.5, expiryDays: 30, channel: 'gifted', issuedIn: 'Anna');

		$kept = [$issue->programmeId, $issue->initialBalance, $issue->expiryDays, $issue->channel, $issue->issuedIn];

		$this->assertSame(expected: ['p-1', 10.5, 30, 'gifted', 'Anna'], actual: $kept);
	}//end testTheGivenTermsAreKept()
}//end class
