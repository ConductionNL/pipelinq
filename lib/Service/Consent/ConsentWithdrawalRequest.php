<?php

/**
 * Pipelinq ConsentWithdrawalRequest.
 *
 * What a consent withdrawal is recorded for: the contact, the channel and why.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Consent
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/marketing-compliance/spec.md#requirement-consent-withdrawal-propagates
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Consent;

/**
 * A request to record that a contact withdrew consent on a channel.
 *
 * @spec openspec/specs/marketing-compliance/spec.md#requirement-consent-withdrawal-propagates
 */
final class ConsentWithdrawalRequest {
	/**
	 * Constructor.
	 *
	 * @param string      $contactId     Contact UUID / slug.
	 * @param string      $channel       "email" or "sms".
	 * @param string      $reason        Withdrawal reason ("user-unsubscribed", "bounce-hard", "bounce-soft-x5", "admin-removed", "complaint").
	 * @param string|null $sourceBlastId Blast UUID that triggered the withdrawal (for audit context).
	 * @param string|null $listId        MailingList id when the withdrawal ends one list membership; null withdraws the channel-wide record.
	 */
	public function __construct(
		public readonly string $contactId,
		public readonly string $channel,
		public readonly string $reason,
		public readonly ?string $sourceBlastId = null,
		public readonly ?string $listId = null,
	) {
	}//end __construct()
}//end class
