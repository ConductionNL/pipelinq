<?php

/**
 * Pipelinq BerichtenboxFiveDayFallback.
 *
 * The five-day e-mail fallback of an unread message.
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
use OCA\Pipelinq\Service\DeliveryAuditEntry;

/**
 * The five-day e-mail fallback of an unread message.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BerichtenboxFiveDayFallback {

	/**
	 * Send the 5-day fallback email for one unread message when it is due.
	 *
	 * @param array             $message The unread sent message.
	 * @param DateTimeImmutable $now     The pass time.
	 *
	 * @return bool True when a fallback email was sent.
	 */
	private function sendFiveDayFallback(array $message, DateTimeImmutable $now): bool {
		if ($this->isFiveDayFallbackDue(message: $message, now: $now) === false) {
			return false;
		}

		$burgerEmail = $this->fiveDayFallbackEmail(message: $message);
		if ($burgerEmail === '') {
			return false;
		}

		if ($this->trySendFiveDayFallback(message: $message, burgerEmail: $burgerEmail) === false) {
			return false;
		}

		$this->markFallbackEmailed(message: $message, burgerEmail: $burgerEmail, now: $now);

		$this->auditLogger->logFallback(
			entry: new DeliveryAuditEntry(
				messageId: (string)($message['uuid'] ?? ''),
				event: 'fallback',
				payloadHash: $this->auditLogger->hashPayload((string)($message['body'] ?? '')),
				retentionUntil: null,
				actor: 'system'
			),
			reason: '5-day-unread'
		);
		return true;
	}//end sendFiveDayFallback()

	/**
	 * Whether a sent message has been unread for 5 working days.
	 *
	 * @param array             $message The sent message.
	 * @param DateTimeImmutable $now     The pass time.
	 *
	 * @return bool
	 */
	private function isFiveDayFallbackDue(array $message, DateTimeImmutable $now): bool {
		$sentToBerichtenboxAt = (string)($message['sentToBerichtenboxAt'] ?? '');
		if ($sentToBerichtenboxAt === '') {
			return false;
		}

		try {
			$sentDate = new DateTimeImmutable($sentToBerichtenboxAt);
		} catch (\Throwable) {
			return false;
		}

		$eligibleAt = $this->holidayCalendar->addWorkingDays($sentDate, 5);
		return ($eligibleAt > $now) === false;
	}//end isFiveDayFallbackDue()

	/**
	 * The burger email for the 5-day fallback; logs and returns '' when there is none.
	 *
	 * @param array $message The sent message.
	 *
	 * @return string
	 */
	private function fiveDayFallbackEmail(array $message): string {
		$burgerEmail = (string)($message['burgerEmail'] ?? '');
		if ($burgerEmail === '') {
			$this->logger->info(
				'Berichtenbox 5-day fallback skipped: no burgerEmail.',
				['messageId' => (string)($message['uuid'] ?? '')]
			);
		}

		return $burgerEmail;
	}//end fiveDayFallbackEmail()

	/**
	 * Send the 5-day fallback email; false when refused or failed.
	 *
	 * @param array  $message     The sent message.
	 * @param string $burgerEmail The fallback address.
	 *
	 * @return bool True when the email went out.
	 */
	private function trySendFiveDayFallback(array $message, string $burgerEmail): bool {
		try {
			$accepted = $this->emailFallback->send($message, $burgerEmail, true);
			if ($accepted === false && $this->emailFallback->lastRefusal() !== null) {
				// Integriq refused it (opt-out-before-send): logged by the
				// sender, and the message status stays as it is.
				return false;
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'5-day fallback email send failed.',
				['exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end trySendFiveDayFallback()

	/**
	 * Record a sent fallback email on the message and save it.
	 *
	 * @param array             $message     The message.
	 * @param string            $burgerEmail The fallback address.
	 * @param DateTimeImmutable $now         The send time.
	 *
	 * @return void
	 */
	private function markFallbackEmailed(array $message, string $burgerEmail, DateTimeImmutable $now): void {
		$message['deliveryStatus'] = 'fallback-emailed';
		$message['fallbackTriggeredAt'] = $now->format(DATE_ATOM);
		$message['fallbackEmail'] = $burgerEmail;
		$message['fallbackSentAt'] = $now->format(DATE_ATOM);
		$this->saveMessage(payload: $message);
	}//end markFallbackEmailed()
}//end trait
