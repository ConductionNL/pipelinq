<?php

/**
 * Pipelinq DailySendCounter.
 *
 * The daily send count of a mail transport: whether it is still under its
 * `dailyLimit`, the roll to a fresh count on a new calendar day, and the step
 * after a send. It changes rows in memory only; the caller persists them.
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
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

/**
 * Count the sends of a transport per calendar day.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
 */
class DailySendCounter {

	/**
	 * Whether a transport is still under its `dailyLimit`.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return bool True when `dailyLimit` is 0 (no cap) or `sentToday` is below it.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
	 */
	public function isUnder(array $transport): bool {
		$dailyLimit = (int)($transport['dailyLimit'] ?? 0);
		if ($dailyLimit <= 0) {
			return true;
		}

		return (int)($transport['sentToday'] ?? 0) < $dailyLimit;
	}//end isUnder()

	/**
	 * The row with `sentToday` back at 0 when `dailyLimitResetAt` is not today.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 * @param string               $now       The current moment as an ISO UTC string; its first ten characters are
	 *                                        today as `Y-m-d`.
	 *
	 * @return array<string, mixed> The row, rolled when the count was from an earlier day.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
	 */
	public function rolled(array $transport, string $now): array {
		$resetAt = (string)($transport['dailyLimitResetAt'] ?? '');
		if ($resetAt !== '' && substr($resetAt, 0, 10) === substr($now, 0, 10)) {
			return $transport;
		}

		$transport['sentToday']         = 0;
		$transport['dailyLimitResetAt'] = $now;
		return $transport;
	}//end rolled()

	/**
	 * The row with `sentToday` one higher, after a successful send.
	 *
	 * @param array<string, mixed> $transport The transport row.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-transport-enforces-its-own-daily-send-limit
	 */
	public function advanced(array $transport): array {
		$transport['sentToday'] = ((int)($transport['sentToday'] ?? 0) + 1);
		return $transport;
	}//end advanced()
}//end class
