<?php

/**
 * The social value objects: an unmapped gateway failure and a link-only body.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\SocialGatewayResult;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Edges of SocialGatewayResult and SocialPublishRequest.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\SocialGatewayResult::class)]
#[CoversClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
class SocialValueObjectsTest extends TestCase {

	/**
	 * An unnamed failure code becomes `unavailable` and keeps the word in the reason.
	 *
	 * @return void
	 */
	public function testAnUnmappedFailureIsCoercedToUnavailable(): void {
		$result = SocialGatewayResult::failed(code: 'exploded', reason: 'It broke', status: 502);

		$this->assertSame(SocialGatewayResult::UNAVAILABLE, $result->failureCode);
		$this->assertSame('It broke (unmapped failure: exploded)', $result->failureReason);
		$this->assertSame(502, $result->status);
		$this->assertFalse($result->accepted);
	}//end testAnUnmappedFailureIsCoercedToUnavailable()

	/**
	 * A named failure code is kept with its reason unchanged.
	 *
	 * @return void
	 */
	public function testANamedFailureIsKept(): void {
		$result = SocialGatewayResult::failed(code: SocialGatewayResult::RELINK_NEEDED, reason: 'Relink');

		$this->assertSame(SocialGatewayResult::RELINK_NEEDED, $result->failureCode);
		$this->assertSame('Relink', $result->failureReason);
	}//end testANamedFailureIsKept()

	/**
	 * An empty body with a link publishes the link alone.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyPublishesTheLinkAlone(): void {
		$request = new SocialPublishRequest(network: 'x', body: '   ', link: 'https://example.nl/a?utm_source=x');

		$this->assertSame('https://example.nl/a?utm_source=x', $request->bodyWithLink());
	}//end testAnEmptyBodyPublishesTheLinkAlone()
}//end class
