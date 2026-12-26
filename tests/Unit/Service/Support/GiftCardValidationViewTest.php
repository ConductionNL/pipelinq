<?php

/**
 * Unit tests for the GiftCardValidationView trait: what a gift card validation answers.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Answer-shaping helper of the gift card service, the gift card spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\GiftCardValidationView;
use PHPUnit\Framework\TestCase;

/**
 * The validation answer of a gift card.
 */
class GiftCardValidationViewTest extends TestCase {

	/**
	 * A host of the trait with the expiry and uuid readers the trait expects.
	 *
	 * @return object The host exposing the trait's methods.
	 */
	private function host(): object {
		return new class () {
			use GiftCardValidationView;

			private function isExpired(array $card): bool {
				$expiresOn = (string)($card['expiresOn'] ?? '');

				return $expiresOn !== '' && $expiresOn < '2026-12-26T00:00:00+00:00';
			}

			private function extractUuid(array $object): ?string {
				return $object['uuid'] ?? null;
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}

	/**
	 * A blocked card is refused as blocked, even when it has expired too.
	 *
	 * @return void
	 */
	public function testBlockedCardIsRefusedFirst(): void {
		$this->assertSame('Blocked', $this->host()->call('validationRefusal', ['status' => 'blocked', 'expiresOn' => '2020-01-01T00:00:00+00:00']));
	}

	/**
	 * An expired card is refused as expired, a live or open-ended card is not refused.
	 *
	 * @return void
	 */
	public function testExpiredCardIsRefusedAndLiveCardIsNot(): void {
		$host = $this->host();

		$this->assertSame('Expired', $host->call('validationRefusal', ['status' => 'active', 'expiresOn' => '2020-01-01T00:00:00+00:00']));
		$this->assertNull($host->call('validationRefusal', ['status' => 'active', 'expiresOn' => '2030-01-01T00:00:00+00:00']));
		$this->assertNull($host->call('validationRefusal', ['status' => 'active']));
	}

	/**
	 * A refusal answers invalid with no balance, no expiry and no card id.
	 *
	 * @return void
	 */
	public function testRefusedValidationAnswersNothingAboutTheCard(): void {
		$this->assertSame(
			['valid' => false, 'balance' => 0.0, 'expiryDate' => null, 'giftCardId' => null, 'reason' => 'Unknown card'],
			$this->host()->call('refusedValidation', 'Unknown card')
		);
	}

	/**
	 * A valid card answers its balance as a number, its stored expiry and its id.
	 *
	 * @return void
	 */
	public function testValidCardAnswersBalanceExpiryAndId(): void {
		$answer = $this->host()->call('cardValidation', ['currentBalance' => '25.50', 'expiresOn' => '2030-01-01', 'uuid' => 'gc-1'], null);

		$this->assertSame(['valid' => true, 'balance' => 25.5, 'expiryDate' => '2030-01-01', 'giftCardId' => 'gc-1', 'reason' => null], $answer);
	}

	/**
	 * A card without an expiry answers a null expiry, a refused card is not valid and keeps its reason.
	 *
	 * @return void
	 */
	public function testNoExpiryAndRefusedReason(): void {
		$answer = $this->host()->call('cardValidation', ['uuid' => 'gc-2'], 'Expired');

		$this->assertFalse($answer['valid']);
		$this->assertNull($answer['expiryDate']);
		$this->assertSame(0.0, $answer['balance']);
		$this->assertSame('Expired', $answer['reason']);
	}

	/**
	 * A blocked card answers its raw expiry value, so a missing one stays null and an empty one is kept.
	 *
	 * @return void
	 */
	public function testBlockedCardKeepsTheRawExpiry(): void {
		$host = $this->host();

		$this->assertSame('', $host->call('cardValidation', ['expiresOn' => ''], 'Blocked')['expiryDate']);
		$this->assertNull($host->call('cardValidation', [], 'Blocked')['expiryDate']);
		$this->assertSame('2030-01-01', $host->call('cardValidation', ['expiresOn' => '2030-01-01'], 'Blocked')['expiryDate']);
	}
}//end class
