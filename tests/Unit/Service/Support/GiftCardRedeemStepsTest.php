<?php

/**
 * Behavioural tests for the GiftCardRedeemSteps trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\GiftCardRedemption;
use OCA\Pipelinq\Service\Support\GiftCardRedeemSteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The checks, the debit and the replay of a gift card redemption.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\GiftCardRedeemSteps::class)]
#[UsesClass(\OCA\Pipelinq\Service\GiftCardDebit::class)]
#[UsesClass(\OCA\Pipelinq\Service\GiftCardRedemption::class)]
class GiftCardRedeemStepsTest extends TestCase {

	/**
	 * Build a host with an in-memory card, ledger and transaction rows.
	 *
	 * @param array<string, mixed>|null        $card    The stored card, or null when missing.
	 * @param array<int, mixed>                $rows    The stored transaction rows.
	 * @param array<string, mixed>|null        $filters What scopedFilters answers, null for none.
	 *
	 * @return object The host.
	 */
	private function host(?array $card = null, array $rows = [], ?array $filters = ['scoped' => true]): object {
		return new class($card, $rows, $filters) {
			use GiftCardRedeemSteps;

			/** @var array<int, array<string, mixed>> */
			public array $persisted = [];

			/** @var array<int, array<string, mixed>> */
			public array $ledger = [];

			/** @var array<int, array<string, mixed>> */
			public array $asked = [];

			/**
			 * @param array<string, mixed>|null $card    The card.
			 * @param array<int, mixed>         $rows    The rows.
			 * @param array<string, mixed>|null $filters The scoped filters.
			 */
			public function __construct(private ?array $card, private array $rows, private ?array $filters) {
			}

			/**
			 * @param string $giftCardId The id.
			 * @return array<string, mixed>|null
			 */
			private function getCard(string $giftCardId): ?array {
				return $this->card;
			}

			/**
			 * @param string $plaintext The PIN.
			 * @param string $hash      The stored hash.
			 * @return bool
			 */
			private function verifyPin(string $plaintext, string $hash): bool {
				return $hash === 'hash:' . $plaintext;
			}

			/**
			 * @param array<string, mixed> $payload The card.
			 * @param string               $uuid    The id.
			 * @return void
			 */
			private function persistCard(array $payload, string $uuid): void {
				$this->persisted[] = ['payload' => $payload, 'uuid' => $uuid];
			}

			/**
			 * @param array<string, mixed> $entry The ledger entry.
			 * @return void
			 */
			private function logTransaction(array $entry): void {
				$this->ledger[] = $entry;
			}

			/**
			 * @param string               $schemaKey The key.
			 * @param array<string, mixed> $filters   The filters.
			 * @return array<string, mixed>|null
			 */
			private function scopedFilters(string $schemaKey, array $filters): ?array {
				$this->asked[] = $filters;
				return $this->filters;
			}

			/**
			 * @param array<string, mixed> $filters The filters.
			 * @return array<int, mixed>
			 */
			private function findFirstRows(array $filters): array {
				return $this->rows;
			}

			/**
			 * @param mixed $value The row.
			 * @return array<string, mixed>|null
			 */
			private function serialisedPayload(mixed $value): ?array {
				return is_array($value) ? $value : null;
			}

			/**
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A redemption of the card with the PIN.
	 *
	 * @param float       $amount The amount.
	 * @param string      $pin    The PIN.
	 * @param string|null $pos    The POS transaction id.
	 *
	 * @return GiftCardRedemption
	 */
	private function redemption(float $amount = 10.0, string $pin = '1234', ?string $pos = null): GiftCardRedemption {
		return new GiftCardRedemption(giftCardId: 'g-1', pin: $pin, amount: $amount, posTransactionId: $pos);
	}//end redemption()

	/**
	 * A missing card is refused.
	 *
	 * @return void
	 */
	public function testAMissingCardIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Gift card not found.');

		$this->host(null)->call('loadRedeemableCard', $this->redemption());
	}//end testAMissingCardIsRefused()

	/**
	 * A wrong PIN is refused.
	 *
	 * @return void
	 */
	public function testAWrongPinIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid PIN.');

		$this->host(['status' => 'active', 'pin' => 'hash:9999'])->call('loadRedeemableCard', $this->redemption());
	}//end testAWrongPinIsRefused()

	/**
	 * An active card with the right PIN is returned as it is.
	 *
	 * @return void
	 */
	public function testAnActiveCardWithTheRightPinIsReturned(): void {
		$card = ['status' => 'active', 'pin' => 'hash:1234', 'currentBalance' => 25];

		$this->assertSame($card, $this->host($card)->call('loadRedeemableCard', $this->redemption()));
	}//end testAnActiveCardWithTheRightPinIsReturned()

	/**
	 * A blocked, a non-active and an expired card are each refused with their own reason.
	 *
	 * @return void
	 */
	public function testStatusRefusals(): void {
		$host = $this->host();

		foreach ([
			[['status' => 'blocked'], 'Gift card is blocked.'],
			[['status' => 'depleted'], 'Gift card is not active.'],
			[[], 'Gift card is not active.'],
			[['status' => 'active', 'expiresOn' => '2000-01-01T00:00:00+00:00'], 'Gift card has expired.'],
		] as [$card, $message]) {
			try {
				$host->call('assertRedeemableStatus', $card);
				$this->fail('Expected a refusal: ' . $message);
			} catch (RuntimeException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}//end testStatusRefusals()

	/**
	 * A card without an expiry or with one in the future is not expired.
	 *
	 * @return void
	 */
	public function testExpiry(): void {
		$host = $this->host();

		$this->assertFalse($host->call('isExpired', []));
		$this->assertFalse($host->call('isExpired', ['expiresOn' => '2999-01-01T00:00:00+00:00']));
		$this->assertTrue($host->call('isExpired', ['expiresOn' => '2000-01-01T00:00:00+00:00']));
	}//end testExpiry()

	/**
	 * A debit that leaves a balance keeps the card active and writes a partial ledger entry.
	 *
	 * @return void
	 */
	public function testAPartialDebitKeepsTheCardActive(): void {
		$host = $this->host();

		$result = $host->call('applyDebit', ['status' => 'active', 'currentBalance' => 25.0], $this->redemption(10.0, '1234', 'pos-1'));

		$this->assertSame(['amountApplied' => 10.0, 'balanceAfter' => 15.0, 'changeAmount' => 0.0, 'status' => 'active'], $result);
		$this->assertSame(15.0, $host->persisted[0]['payload']['currentBalance']);
		$this->assertSame('g-1', $host->persisted[0]['uuid']);
		$this->assertSame(
			['giftCardId' => 'g-1', 'type' => 'partial_redeem', 'amount' => 10.0, 'balanceAfter' => 15.0, 'posTransactionId' => 'pos-1'],
			$host->ledger[0]
		);
	}//end testAPartialDebitKeepsTheCardActive()

	/**
	 * A debit larger than the balance empties the card, marks it depleted and answers the change.
	 *
	 * @return void
	 */
	public function testAnOverdrawingDebitDepletesTheCard(): void {
		$host = $this->host();

		$result = $host->call('applyDebit', ['status' => 'active', 'currentBalance' => 5.0], $this->redemption(8.0));

		$this->assertSame(['amountApplied' => 5.0, 'balanceAfter' => 0.0, 'changeAmount' => 3.0, 'status' => 'depleted'], $result);
		$this->assertSame('depleted', $host->persisted[0]['payload']['status']);
	}//end testAnOverdrawingDebitDepletesTheCard()

	/**
	 * Without a POS transaction id there is nothing to replay and no lookup is made.
	 *
	 * @return void
	 */
	public function testNoPosTransactionNoReplay(): void {
		$host = $this->host(null, [['type' => 'redeem', 'amount' => 5, 'balanceAfter' => 0]]);

		$this->assertNull($host->call('findRedemptionByPosTransaction', 'g-1', null));
		$this->assertNull($host->call('findRedemptionByPosTransaction', 'g-1', ''));
		$this->assertSame([], $host->asked);
	}//end testNoPosTransactionNoReplay()

	/**
	 * When no scoped filters can be built the lookup gives nothing and the sale goes ahead.
	 *
	 * @return void
	 */
	public function testNoScopedFiltersNoReplay(): void {
		$host = $this->host(null, [['type' => 'redeem', 'amount' => 5, 'balanceAfter' => 0]], null);

		$this->assertNull($host->call('findRedemptionByPosTransaction', 'g-1', 'pos-1'));
		$this->assertSame([['giftCardId' => 'g-1', 'posTransactionId' => 'pos-1']], $host->asked);
	}//end testNoScopedFiltersNoReplay()

	/**
	 * A stored redemption is replayed in the shape the first attempt answered.
	 *
	 * @return void
	 */
	public function testAStoredRedemptionIsReplayed(): void {
		$host = $this->host(null, [
			['type' => 'refund', 'amount' => 1, 'balanceAfter' => 9],
			['type' => 'partial_redeem', 'amount' => 4.5, 'balanceAfter' => 10.5],
		]);

		$this->assertSame(
			['amountApplied' => 4.5, 'balanceAfter' => 10.5, 'changeAmount' => 0.0, 'status' => 'active'],
			$host->call('findRedemptionByPosTransaction', 'g-1', 'pos-1')
		);
	}//end testAStoredRedemptionIsReplayed()

	/**
	 * Rows that are no redemption, or no array, give no replay.
	 *
	 * @return void
	 */
	public function testNoRedemptionRowNoReplay(): void {
		$host = $this->host(null, [['type' => 'refund'], 'not an array']);

		$this->assertNull($host->call('findRedemptionByPosTransaction', 'g-1', 'pos-1'));
	}//end testNoRedemptionRowNoReplay()

	/**
	 * A replayed redemption that emptied the card reads as depleted.
	 *
	 * @return void
	 */
	public function testBalanceStatus(): void {
		$host = $this->host();

		$this->assertSame('depleted', $host->call('balanceStatus', 0.0));
		$this->assertSame('depleted', $host->call('balanceStatus', -1.0));
		$this->assertSame('active', $host->call('balanceStatus', 0.01));
		$this->assertSame('depleted', $host->call('replayFromTransactionRow', ['type' => 'redeem', 'amount' => 5, 'balanceAfter' => 0])['status']);
	}//end testBalanceStatus()
}//end class
