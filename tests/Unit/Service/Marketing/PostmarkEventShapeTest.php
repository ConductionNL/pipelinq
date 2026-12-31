<?php

/**
 * Tests for PostmarkEventShape.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\PostmarkEventShape;
use PHPUnit\Framework\TestCase;

/**
 * A Postmark webhook event becomes the blast send job's event shape.
 */
class PostmarkEventShapeTest extends TestCase {

	/**
	 * A delivery maps its record type, id, recipient and delivery time.
	 *
	 * @return void
	 */
	public function testADeliveryIsNormalised(): void {
		$this->assertSame(
			[
				'eventType' => 'delivered',
				'bounceType' => 'soft',
				'providerId' => 'm-1',
				'email' => 'a@example.org',
				'timestamp' => '2026-12-27T10:00:00Z',
				'reason' => '',
			],
			(new PostmarkEventShape())->normalise(
				['RecordType' => 'Delivery', 'MessageID' => 'm-1', 'Recipient' => 'a@example.org', 'DeliveredAt' => '2026-12-27T10:00:00Z']
			)
		);
	}

	/**
	 * A hard bounce and a block are hard; any other bounce is soft. Email wins over Recipient.
	 *
	 * @return void
	 */
	public function testBounceSeverityAndEmailPreference(): void {
		$shape = new PostmarkEventShape();

		$hard = $shape->normalise(['RecordType' => 'Bounce', 'Type' => 'HardBounce', 'Email' => 'e@x.org', 'Recipient' => 'r@x.org', 'BouncedAt' => 't', 'Description' => 'gone']);
		$this->assertSame(['bounce', 'hard', 'e@x.org', 't', 'gone'], [$hard['eventType'], $hard['bounceType'], $hard['email'], $hard['timestamp'], $hard['reason']]);
		$this->assertSame('hard', $shape->normalise(['RecordType' => 'Bounce', 'Type' => 'Blocked'])['bounceType']);
		$this->assertSame('soft', $shape->normalise(['RecordType' => 'Bounce', 'Type' => 'SoftBounce'])['bounceType']);
	}

	/**
	 * A subscription change that suppresses sending is an unsubscribe; an unknown record type is lowercased.
	 *
	 * @return void
	 */
	public function testSubscriptionChangeAndUnknownTypes(): void {
		$shape = new PostmarkEventShape();

		$this->assertSame('unsubscribe', $shape->normalise(['RecordType' => 'SubscriptionChange', 'SuppressSending' => true])['eventType']);
		$this->assertSame('subscriptionchange', $shape->normalise(['RecordType' => 'SubscriptionChange', 'SuppressSending' => false])['eventType']);
		$this->assertSame('complaint', $shape->normalise(['RecordType' => 'SpamComplaint'])['eventType']);
		$this->assertSame(['', ''], [$shape->normalise([])['email'], $shape->normalise([])['timestamp']]);
	}
}
