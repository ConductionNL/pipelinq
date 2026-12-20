<?php

/**
 * Pipelinq GiftCardValidationView.
 *
 * How a gift card is judged and shown when it is validated by serial.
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

/**
 * Validation refusal and the validation response shape, used by GiftCardService.
 *
 * @spec exclude shared plumbing of GiftCardService, no spec surface of its own.
 */
trait GiftCardValidationView {

	/**
	 * Why a found card fails validation before its PIN is checked.
	 *
	 * @param array<string, mixed> $card The card.
	 *
	 * @return string|null 'Blocked', 'Expired', or null when the card may be validated.
	 */
	private function validationRefusal(array $card): ?string {
		if (in_array((string)($card['status'] ?? ''), ['blocked'], true) === true) {
			return 'Blocked';
		}

		if ($this->isExpired(card: $card) === true) {
			return 'Expired';
		}

		return null;
	}//end validationRefusal()

	/**
	 * A validation answer that discloses nothing about the card.
	 *
	 * @param string $reason The refusal reason.
	 *
	 * @return array{valid: bool, balance: float, expiryDate: ?string, giftCardId: ?string, reason: ?string}
	 */
	private function refusedValidation(string $reason): array {
		return ['valid' => false, 'balance' => 0.0, 'expiryDate' => null, 'giftCardId' => null, 'reason' => $reason];
	}//end refusedValidation()

	/**
	 * A validation answer carrying the card's balance, expiry and id.
	 *
	 * A blocked card answers its stored expiry as is; any other card answers
	 * it as a string, or null when it has none.
	 *
	 * @param array<string, mixed> $card   The card.
	 * @param string|null          $reason The refusal reason, or null when valid.
	 *
	 * @return array{valid: bool, balance: float, expiryDate: ?string, giftCardId: ?string, reason: ?string}
	 */
	private function cardValidation(array $card, ?string $reason): array {
		$expiryDate = $this->storedExpiry(card: $card);
		if ($reason === 'Blocked') {
			$expiryDate = ($card['expiresOn'] ?? null);
		}

		return [
			'valid' => $reason === null,
			'balance' => (float)($card['currentBalance'] ?? 0),
			'expiryDate' => $expiryDate,
			'giftCardId' => $this->extractUuid(object: $card),
			'reason' => $reason,
		];
	}//end cardValidation()

	/**
	 * The card's expiry as a string, or null when it has none.
	 *
	 * @param array<string, mixed> $card The card.
	 *
	 * @return string|null
	 */
	private function storedExpiry(array $card): ?string {
		$expiresOn = (string)($card['expiresOn'] ?? '');
		if ($expiresOn === '') {
			return null;
		}

		return $expiresOn;
	}//end storedExpiry()
}
