<?php

/**
 * Pipelinq PosCloudEventEnvelope.
 *
 * What the POS CloudEvents share: the id, transaction and emit time getters, and the envelope.
 *
 * @category Event
 * @package  OCA\Pipelinq\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Event;

/**
 * Getters and envelope of a POS event that carries a transaction.
 *
 * The using class declares the private properties `$eventId`, `$transactionUuid`,
 * `$transactionReference` and `$emittedAt`.
 *
 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
 */
trait PosCloudEventEnvelope {

	/**
	 * The unique event id.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
	 */
	public function getEventId(): string {
		return $this->eventId;
	}//end getEventId()

	/**
	 * The transaction UUID.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
	 */
	public function getTransactionUuid(): string {
		return $this->transactionUuid;
	}//end getTransactionUuid()

	/**
	 * The human-readable transaction reference.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
	 */
	public function getTransactionReference(): string {
		return $this->transactionReference;
	}//end getTransactionReference()

	/**
	 * The ISO 8601 emit time.
	 *
	 * @return string
	 *
	 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
	 */
	public function getEmittedAt(): string {
		return $this->emittedAt;
	}//end getEmittedAt()

	/**
	 * The CloudEvents 1.0 envelope around the event's data.
	 *
	 * @param string               $type   The event type.
	 * @param string               $source The event source.
	 * @param array<string, mixed> $data   The event data.
	 *
	 * @return array<string, mixed> The CloudEvent payload.
	 *
	 * @spec exclude shared plumbing of the events that use it, no spec surface of its own.
	 */
	private function cloudEnvelope(string $type, string $source, array $data): array {
		return [
			'specversion' => '1.0',
			'type' => $type,
			'source' => $source,
			'id' => $this->eventId,
			'time' => $this->emittedAt,
			'datacontenttype' => 'application/json',
			'data' => $data,
		];
	}//end cloudEnvelope()
}//end trait
