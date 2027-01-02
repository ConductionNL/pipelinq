<?php

/**
 * Pipelinq SubscriptionState.
 *
 * The states a list membership can be in.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

/**
 * The states of a list membership, as stored on the subscription.
 *
 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
 */
final class SubscriptionState {

	/**
	 * A membership awaiting its confirmation link.
	 *
	 * @var string
	 */
	public const PENDING = 'pending';

	/**
	 * A membership that may receive a mailing.
	 *
	 * @var string
	 */
	public const CONFIRMED = 'confirmed';

	/**
	 * A membership the subscriber ended.
	 *
	 * @var string
	 */
	public const UNSUBSCRIBED = 'unsubscribed';

	/**
	 * A membership whose address stopped accepting mail.
	 *
	 * @var string
	 */
	public const BOUNCED = 'bounced';

	/**
	 * Every state, in the order a list's counts are reported.
	 *
	 * @return list<string> The states.
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-self-service-subscribe-creates-a-pending-subscription
	 */
	public static function all(): array {
		return [self::PENDING, self::CONFIRMED, self::UNSUBSCRIBED, self::BOUNCED];
	}//end all()
}//end class
