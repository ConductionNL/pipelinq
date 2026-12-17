<?php

/**
 * Pipelinq GiftCardRedeemSteps.
 *
 * The private steps of redeeming a gift card: load, validate, debit, record, replay.
 *
 * @category Util
 * @package  OCA\Pipelinq\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Support;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\GiftCardDebit;
use OCA\Pipelinq\Service\GiftCardRedemption;
use RuntimeException;

/**
 * Redemption steps used by GiftCardService.
 *
 * @spec exclude shared plumbing of GiftCardService, no spec surface of its own.
 */
trait GiftCardRedeemSteps {

	/**
	 * Load the card of a redemption and refuse it unless it may be debited.
	 *
	 * @param GiftCardRedemption $redemption The redemption.
	 *
	 * @return array<string, mixed> The card.
	 *
	 * @throws RuntimeException When the card is missing, unusable or the PIN is wrong.
	 */
	private function loadRedeemableCard(GiftCardRedemption $redemption): array {
		$card = $this->getCard(giftCardId: $redemption->giftCardId);
		if ($card === null) {
			throw new RuntimeException('Gift card not found.');
		}

		$this->assertRedeemableStatus(card: $card);

		if ($this->verifyPin(plaintext: $redemption->pin, hash: (string)($card['pin'] ?? '')) === false) {
			throw new RuntimeException('Invalid PIN.');
		}

		return $card;
	}//end loadRedeemableCard()

	/**
	 * Refuse a blocked, inactive or expired card.
	 *
	 * @param array<string, mixed> $card The card.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the card may not be debited.
	 */
	private function assertRedeemableStatus(array $card): void {
		$status = (string)($card['status'] ?? '');
		if ($status === 'blocked') {
			throw new RuntimeException('Gift card is blocked.');
		}

		if (in_array($status, ['active'], true) === false) {
			throw new RuntimeException('Gift card is not active.');
		}

		if ($this->isExpired(card: $card) === true) {
			throw new RuntimeException('Gift card has expired.');
		}
	}//end assertRedeemableStatus()

	/**
	 * Whether a card's expiry moment lies in the past.
	 *
	 * @param array<string, mixed> $card The card.
	 *
	 * @return bool True when the card carries an expiry before now.
	 */
	private function isExpired(array $card): bool {
		$expiresOn = (string)($card['expiresOn'] ?? '');
		$now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('c');

		return $expiresOn !== '' && $expiresOn < $now;
	}//end isExpired()

	/**
	 * Debit the card, record the ledger entry and answer the redemption result.
	 *
	 * @param array<string, mixed> $card       The card to debit.
	 * @param GiftCardRedemption   $redemption The redemption.
	 *
	 * @return array{amountApplied: float, balanceAfter: float, changeAmount: float, status: string}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GiftCardDebit::fromBalance() is the value object's named constructor.
	 */
	private function applyDebit(array $card, GiftCardRedemption $redemption): array {
		$debit = GiftCardDebit::fromBalance(balance: (float)($card['currentBalance'] ?? 0), amount: $redemption->amount);

		$card['currentBalance'] = $debit->balanceAfter;
		if ($debit->depleted === true) {
			$card['status'] = 'depleted';
		}

		$this->persistCard(payload: $card, uuid: $redemption->giftCardId);
		$this->recordDebit(redemption: $redemption, debit: $debit);

		return [
			'amountApplied' => $debit->applied,
			'balanceAfter' => $debit->balanceAfter,
			'changeAmount' => $debit->change,
			'status' => (string)($card['status'] ?? 'active'),
		];
	}//end applyDebit()

	/**
	 * Write the ledger entry of a debit.
	 *
	 * @param GiftCardRedemption $redemption The redemption.
	 * @param GiftCardDebit      $debit      The debit applied.
	 *
	 * @return void
	 */
	private function recordDebit(GiftCardRedemption $redemption, GiftCardDebit $debit): void {
		$this->logTransaction(
			entry: [
				'giftCardId' => $redemption->giftCardId,
				'type' => $debit->type,
				'amount' => $debit->applied,
				'balanceAfter' => $debit->balanceAfter,
				'posTransactionId' => $redemption->posTransactionId,
			]
		);
	}//end recordDebit()

	/**
	 * A redemption already recorded for this card and POS transaction.
	 *
	 * Returns the same shape redeemGiftCard() answers, rebuilt from the stored
	 * transaction, so a retry sees exactly what the first attempt returned.
	 *
	 * Returns null when there is no POS transaction id (nothing to be
	 * idempotent ON), when no prior redemption exists, or when the lookup
	 * fails. The last case deliberately falls through to a normal redemption:
	 * refusing the sale because the idempotency CHECK broke would be a worse
	 * failure at a till than the double debit it guards against, and the
	 * transaction log still records both attempts for reconciliation.
	 *
	 * @param string $giftCardId The card UUID.
	 * @param string|null $posTransactionId The POS transaction id, when supplied.
	 *
	 * @return array<string, mixed>|null The previous result, or null to proceed.
	 */
	private function findRedemptionByPosTransaction(string $giftCardId, ?string $posTransactionId): ?array {
		if ((string)$posTransactionId === '') {
			return null;
		}

		$filters = $this->scopedFilters(
			schemaKey: 'giftCardTransaction_schema',
			filters: ['giftCardId' => $giftCardId, 'posTransactionId' => $posTransactionId]
		);
		if ($filters === null) {
			return null;
		}

		return $this->firstReplay(rows: $this->findFirstRows(filters: $filters));
	}//end findRedemptionByPosTransaction()

	/**
	 * The replay of the first stored row that is a redemption.
	 *
	 * @param array<int|string, mixed> $rows Stored giftCardTransaction rows.
	 *
	 * @return array<string, mixed>|null The result to replay, or null when none is a redemption.
	 */
	private function firstReplay(array $rows): ?array {
		foreach ($rows as $row) {
			$replay = $this->replayFromTransactionRow(row: $row);
			if ($replay !== null) {
				return $replay;
			}
		}

		return null;
	}//end firstReplay()

	/**
	 * Rebuild a redemption result from a stored transaction row.
	 *
	 * Split from {@see findRedemptionByPosTransaction()} to keep that method
	 * inside the complexity limits: the lookup decides WHETHER to replay, this
	 * decides what the replay says.
	 *
	 * @param mixed $row A stored giftCardTransaction row.
	 *
	 * @return array<string, mixed>|null The result to replay, or null when the
	 *                                   row is not a redemption.
	 */
	private function replayFromTransactionRow(mixed $row): ?array {
		$array = $this->serialisedPayload(value: $row);
		if ($array === null || in_array((string)($array['type'] ?? ''), ['redeem', 'partial_redeem'], true) === false) {
			return null;
		}

		$balanceAfter = (float)($array['balanceAfter'] ?? 0);

		return [
			'amountApplied' => (float)($array['amount'] ?? 0),
			'balanceAfter' => $balanceAfter,
			'changeAmount' => 0.0,
			'status' => $this->balanceStatus(balanceAfter: $balanceAfter),
		];
	}//end replayFromTransactionRow()

	/**
	 * The card status a remaining balance implies.
	 *
	 * @param float $balanceAfter The balance left on the card.
	 *
	 * @return string 'depleted' when nothing is left, otherwise 'active'.
	 */
	private function balanceStatus(float $balanceAfter): string {
		if ($balanceAfter <= 0.0) {
			return 'depleted';
		}

		return 'active';
	}//end balanceStatus()
}
