<?php

/**
 * Unit tests for InboundWebhookDelivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Provider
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

namespace OCA\Pipelinq\Tests\Unit\Service\Provider;

use OCA\Pipelinq\Service\Provider\InboundWebhookDelivery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for InboundWebhookDelivery.
 */
class InboundWebhookDeliveryTest extends TestCase {

	/**
	 * A delivery keeps the raw body, the signature and the provider id untouched.
	 *
	 * @return void
	 */
	public function testKeepsTheBodySignatureAndProviderAsReceived(): void {
		$body = '{"event":"message","text":"  hi  "}' . "\n";

		$delivery = new InboundWebhookDelivery(rawBody: $body, signature: 'sha256=abc123', providerId: 'prov-7');

		$this->assertSame($body, $delivery->rawBody);
		$this->assertSame('sha256=abc123', $delivery->signature);
		$this->assertSame('prov-7', $delivery->providerId);
	}//end testKeepsTheBodySignatureAndProviderAsReceived()

	/**
	 * A delivery without a signature keeps the empty string, so the check can refuse it.
	 *
	 * @return void
	 */
	public function testAnEmptySignatureStaysEmpty(): void {
		$delivery = new InboundWebhookDelivery(rawBody: '{}', signature: '', providerId: 'prov-1');

		$this->assertSame('', $delivery->signature);
	}//end testAnEmptySignatureStaysEmpty()
}//end class
