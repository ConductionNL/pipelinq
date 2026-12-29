<?php

/**
 * Pipelinq PostmarkEventShape.
 *
 * Turns a Postmark webhook event into the event shape the blast send job takes.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * A Postmark webhook event in the blast send job's event shape.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
 */
class PostmarkEventShape {

	/**
	 * Postmark's record types mapped to our event types.
	 *
	 * @var array<string, string>
	 */
	private const EVENT_TYPES = [
		'Delivery' => 'delivered',
		'Bounce' => 'bounce',
		'SpamComplaint' => 'complaint',
		'Open' => 'open',
		'Click' => 'click',
	];

	/**
	 * Normalise a Postmark event into our internal event shape.
	 *
	 * @param array<string, mixed> $event Raw Postmark event.
	 *
	 * @return array<string, mixed> Normalised event.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast-delivery/spec.md#requirement-additional-provider-webhooks-map-to-the-same-consent-withdrawal-path
	 */
	public function normalise(array $event): array {
		return [
			'eventType' => self::eventType(event: $event),
			'bounceType' => self::bounceType(type: (string)($event['Type'] ?? '')),
			'providerId' => (string)($event['MessageID'] ?? ''),
			'email' => self::firstSet(event: $event, keys: ['Email', 'Recipient']),
			'timestamp' => self::firstSet(event: $event, keys: ['DeliveredAt', 'BouncedAt', 'ReceivedAt']),
			'reason' => (string)($event['Description'] ?? ''),
		];
	}//end normalise()

	/**
	 * A Postmark event's type: its RecordType mapped, and a subscription change that suppresses sending an unsubscribe.
	 *
	 * @param array<string, mixed> $event The Postmark event.
	 *
	 * @return string The normalised event type.
	 */
	private static function eventType(array $event): string {
		$recordType = (string)($event['RecordType'] ?? '');
		if ($recordType === 'SubscriptionChange' && (bool)($event['SuppressSending'] ?? false) === true) {
			return 'unsubscribe';
		}

		return (self::EVENT_TYPES[$recordType] ?? strtolower($recordType));
	}//end eventType()

	/**
	 * A Postmark bounce's severity: hard for a hard bounce or a block, soft otherwise.
	 *
	 * @param string $type The Postmark bounce Type.
	 *
	 * @return string 'hard' or 'soft'.
	 */
	private static function bounceType(string $type): string {
		$type = strtolower($type);
		if (str_contains($type, 'hard') === true || $type === 'blocked') {
			return 'hard';
		}

		return 'soft';
	}//end bounceType()

	/**
	 * The first of the keys that holds a value, as text, or '' when none does.
	 *
	 * @param array<string, mixed> $event The provider event.
	 * @param array<int, string>   $keys  The keys, in order of preference.
	 *
	 * @return string The value as text.
	 */
	private static function firstSet(array $event, array $keys): string {
		foreach ($keys as $key) {
			if (isset($event[$key]) === true) {
				return (string)$event[$key];
			}
		}

		return '';
	}//end firstSet()
}//end class
