<?php

/**
 * Pipelinq ClientRiskReasons.
 *
 * The reasons that raise a client's risk level.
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
use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use Throwable;

/**
 * The reasons that raise a client's risk level.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait ClientRiskReasons {

	/**
	 * An expiring contract, and a contract that churned in the last 90 days.
	 *
	 * @param string            $clientId The client's id.
	 * @param DateTimeImmutable $now      The moment to judge at.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function contractReasons(string $clientId, DateTimeImmutable $now): array {
		$since    = $now->modify('-'.self::CHURN_WINDOW_DAYS.' days');
		$expiring = [];
		$churned  = [];
		foreach ($this->rows(schemaKey: 'contract_schema', filters: ['clientRef' => $clientId], default: 'salesContract') as $contract) {
			$status = ($contract['status'] ?? '');
			if ($status === 'expiring') {
				$expiring[] = $this->rowId(row: $contract);
			}

			if ($status === 'churned' && $this->endedWithin(contract: $contract, window: [$since, $now]) === true) {
				$churned[] = $this->rowId(row: $contract);
			}
		}

		return array_merge(
			$this->once(signal: 'contract-expiring', schema: 'contract', records: $expiring),
			$this->once(signal: 'contract-churned', schema: 'contract', records: $churned)
		);
	}//end contractReasons()

	/**
	 * Whether a contract's end date falls between two moments, both included.
	 *
	 * @param array<string,mixed>                              $contract The contract.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $window   The start and the end of the window.
	 *
	 * @return bool False also when the contract has no readable end date.
	 */
	private function endedWithin(array $contract, array $window): bool {
		[$since, $now] = $window;
		$ended         = $this->date(value: ($contract['endDate'] ?? null));
		return $ended !== null && $ended >= $since && $ended <= $now;
	}//end endedWithin()

	/**
	 * Detractor answers of the last 180 days, per answer, capped.
	 *
	 * @param string            $clientId The client's id.
	 * @param DateTimeImmutable $now      The moment to judge at.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function detractorReasons(string $clientId, DateTimeImmutable $now): array {
		$since   = $now->modify('-'.self::DETRACTOR_WINDOW_DAYS.' days');
		$records = [];
		foreach ($this->rows(schemaKey: 'surveyResponse_schema', filters: ['clientRef' => $clientId, 'classification' => 'detractor']) as $response) {
			$submitted = $this->date(value: ($response['submittedAt'] ?? null));
			if (($response['classification'] ?? '') === 'detractor' && $submitted !== null && $submitted >= $since && $submitted <= $now) {
				$records[] = $this->rowId(row: $response);
			}
		}

		return $this->each(signal: 'detractor', schema: 'surveyResponse', records: $records);
	}//end detractorReasons()

	/**
	 * Open complaints, per complaint, capped.
	 *
	 * @param array<int,array<string,mixed>> $open The client's open tickets.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function complaintReasons(array $open): array {
		$complaints = array_filter($open, static fn (array $t): bool => ($t['ticketType'] ?? '') === TicketServiceInterface::TYPE_COMPLAINT);

		$records    = array_map(fn (array $t): string => $this->rowId(row: $t), array_values($complaints));

		return $this->each(signal: 'open-complaints', schema: 'ticket', records: $records);
	}//end complaintReasons()

	/**
	 * Open tickets past their SLA deadline.
	 *
	 * @param array<int,array<string,mixed>> $open The client's open tickets.
	 * @param DateTimeImmutable              $now  The moment to judge at.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function slaReasons(array $open, DateTimeImmutable $now): array {
		$breached = [];
		foreach ($open as $ticket) {
			$deadline = $this->date(value: ($ticket['slaDeadline'] ?? null));
			if ($deadline !== null && $deadline < $now) {
				$breached[] = $this->rowId(row: $ticket);
			}
		}

		return $this->once(signal: 'sla-breached', schema: 'ticket', records: $breached);
	}//end slaReasons()

	/**
	 * No contact for more than 90 days: the newest ticket of any kind, or the
	 * client's own creation when it has none. A client with neither is not judged.
	 *
	 * @param array{0: DateTimeImmutable|null, 1: string} $latest The latest contact and its ticket ('' for none).
	 * @param DateTimeImmutable                           $now    The moment to judge at.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function quietReasons(array $latest, DateTimeImmutable $now): array {
		[$when, $record] = $latest;
		if ($when === null || $when >= $now->modify('-'.self::QUIET_AFTER_DAYS.' days')) {
			return [];
		}

		return $this->reason(signal: 'no-recent-contact', schema: 'ticket', records: array_filter([$record]));
	}//end quietReasons()

	/**
	 * The moment of the newest ticket and its id, else the client's creation and ''.
	 *
	 * @param array<int,array<string,mixed>> $tickets The client's tickets.
	 * @param array<string,mixed>            $client  The client.
	 *
	 * @return array{0: DateTimeImmutable|null, 1: string} The latest contact and its ticket.
	 */
	private function latestContact(array $tickets, array $client): array {
		$latest = $this->created(row: $client);
		$record = '';
		foreach ($tickets as $ticket) {
			$when = ($this->date(value: ($ticket['occurredAt'] ?? null)) ?? $this->created(row: $ticket));
			if ($when !== null && ($latest === null || $when > $latest)) {
				$latest = $when;
				$record = $this->rowId(row: $ticket);
			}
		}

		return [$latest, $record];
	}//end latestContact()

	/**
	 * One reason worth the signal's weight once, when it has records.
	 *
	 * @param string             $signal  The signal.
	 * @param string             $schema  The schema of the records.
	 * @param array<int,string>  $records The records behind it.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function once(string $signal, string $schema, array $records): array {
		if ($records === []) {
			return [];
		}

		return $this->reason(signal: $signal, schema: $schema, records: $records);
	}//end once()

	/**
	 * One reason worth the signal's weight per record, up to its cap.
	 *
	 * @param string            $signal  The signal.
	 * @param string            $schema  The schema of the records.
	 * @param array<int,string> $records The records behind it.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function each(string $signal, string $schema, array $records): array {
		if ($records === []) {
			return [];
		}

		$points = min(($this->weight(signal: $signal) * count($records)), self::CAPS[$signal]);

		return [['signal' => $signal, 'points' => $points, 'schema' => $schema, 'records' => array_values($records)]];
	}//end each()

	/**
	 * When a row was created, from its `@self` metadata.
	 *
	 * @param array<string,mixed> $row The row.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function created(array $row): ?DateTimeImmutable {
		$self = ($row['@self'] ?? null);
		if (is_array($self) === false) {
			return null;
		}

		return $this->date(value: ($self['created'] ?? null));
	}//end created()

	/**
	 * One reason worth the signal's weight, also when it has no records.
	 *
	 * @param string             $signal  The signal.
	 * @param string             $schema  The schema of the records.
	 * @param array<int,string>  $records The records behind it, possibly none.
	 *
	 * @return array<int,array{signal:string, points:int, schema:string, records:array<int,string>}>
	 */
	private function reason(string $signal, string $schema, array $records): array {
		return [['signal' => $signal, 'points' => $this->weight(signal: $signal), 'schema' => $schema, 'records' => array_values($records)]];
	}//end reason()

	/**
	 * A date string as a moment; null when blank or unreadable.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function date(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end date()
}//end trait
