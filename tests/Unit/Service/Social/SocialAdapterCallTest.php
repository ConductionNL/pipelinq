<?php

/**
 * Unit tests for SocialAdapterCall.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Social
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Social;

use OCA\Pipelinq\Service\Social\SocialAdapterCall;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The body an adapter call hands the broker.
 */
#[CoversClass(\OCA\Pipelinq\Service\Social\SocialAdapterCall::class)]
class SocialAdapterCallTest extends TestCase {

	/**
	 * A payload is sent as unescaped JSON; none, or one that cannot be encoded, sends no body.
	 *
	 * @return void
	 */
	public function testTheBodyIsUnescapedJsonOrNothing(): void {
		$call = new SocialAdapterCall(method: 'POST', path: '/api/v1/statuses', payload: ['status' => 'Café https://conduction.nl/x']);
		$this->assertSame('{"status":"Café https://conduction.nl/x"}', $call->body());

		$this->assertNull((new SocialAdapterCall(method: 'GET', path: '/me'))->body());
		$this->assertNull((new SocialAdapterCall(method: 'POST', path: '/x', payload: ['status' => "\xB1"]))->body());
	}//end testTheBodyIsUnescapedJsonOrNothing()
}//end class
