<?php

/**
 * Pipelinq GiftCardIssue.
 *
 * The terms of one gift card to issue: programme, balance, validity, channel and recipient label.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-006-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The terms a gift card is issued with.
 *
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-006-01
 */
final class GiftCardIssue {

	/**
	 * Constructor.
	 *
	 * @param ?string $programmeId    Optional programme UUID.
	 * @param float   $initialBalance Initial card balance.
	 * @param int     $expiryDays     Days until expiry.
	 * @param string  $channel        Issuance channel.
	 * @param ?string $issuedIn       Recipient label.
	 */
	public function __construct(
		public readonly ?string $programmeId,
		public readonly float $initialBalance,
		public readonly int $expiryDays = 365,
		public readonly string $channel = 'purchased',
		public readonly ?string $issuedIn = null,
	) {
	}//end __construct()
}//end class
