<?php

/**
 * Pipelinq IdentityMomentRekeyer.
 *
 * Re-keys contactmomenten onto their client's contactsUid.
 *
 * @category Repair
 * @package  OCA\Pipelinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Repair;

use OCA\Pipelinq\Kernel\Contracts\TicketServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Re-keys every contactmoment whose `client` reference points at a client that
 * now has a contactsUid. It sets the contactmoment's contactsUid and leaves its
 * `client` reference untouched (soft back-reference). Idempotent: a moment
 * whose contactsUid is already set is skipped.
 *
 * Contactmomenten are read from the unified `ticket` schema with a
 * `ticketType=contactmoment` filter; the saved payload carries the row's own
 * `ticketType` through unchanged.
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 */
final class IdentityMomentRekeyer {
	/**
	 * Constructor.
	 *
	 * @param IdentityObjectStore $store  The object store moments are read and saved through.
	 * @param LoggerInterface     $logger The logger.
	 */
	public function __construct(
		private readonly IdentityObjectStore $store,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Re-key the contactmomenten of the clients the tally linked; nothing when
	 * there is no ticket schema or no client was linked.
	 *
	 * @param IdentityCollection $moments The ticket schema collection.
	 * @param IdentityTally      $tally   The tally holding the linked client references.
	 *
	 * @return int The number of contactmomenten re-keyed.
	 *
	 * @spec openspec/specs/unify-client-contact/spec.md
	 */
	public function rekey(IdentityCollection $moments, IdentityTally $tally): int {
		$clientUidByRef = $tally->clientUidByRef();
		if ($moments->schema === '' || $clientUidByRef === []) {
			return 0;
		}

		$rows = $this->store->readAll(collection: $moments, ticketType: TicketServiceInterface::TYPE_CONTACTMOMENT);

		$rekeyed = 0;
		foreach ($rows as $moment) {
			$payload = $this->rekeyedPayload(moment: $moment, clientUidByRef: $clientUidByRef);
			$rekeyed += $this->saveRekeyed(moments: $moments, payload: $payload);
		}

		return $rekeyed;
	}//end rekey()

	/**
	 * The contactmoment re-keyed to its client's contactsUid, or null when it needs no re-key.
	 *
	 * @param array<string, mixed>  $moment         The contactmoment.
	 * @param array<string, string> $clientUidByRef Client ref to contactsUid.
	 *
	 * @return array<string, mixed>|null The payload to save, or null.
	 */
	private function rekeyedPayload(array $moment, array $clientUidByRef): array|null {
		if ((string)($moment['contactsUid'] ?? '') !== '') {
			// Already re-keyed on a prior run — no-op.
			return null;
		}

		$clientRef = (string)($moment['client'] ?? '');
		if ($clientRef === '' || isset($clientUidByRef[$clientRef]) === false) {
			return null;
		}

		$payload = $moment;
		$payload['contactsUid'] = $clientUidByRef[$clientRef];
		unset($payload['@self']);
		return $payload;
	}//end rekeyedPayload()

	/**
	 * Save a re-keyed contactmoment as system; 1 when saved, 0 when skipped or failed (logged).
	 *
	 * @param IdentityCollection        $moments The ticket schema collection.
	 * @param array<string, mixed>|null $payload The re-keyed payload, or null to skip.
	 *
	 * @return int The number of contactmoments saved.
	 */
	private function saveRekeyed(IdentityCollection $moments, array|null $payload): int {
		if ($payload === null) {
			return 0;
		}

		$momentId = (string)($payload['id'] ?? $payload['uuid'] ?? '');
		try {
			$this->store->save(collection: $moments, record: new IdentityRecord(object: $payload, uuid: $momentId));
			return 1;
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Identity unify: failed to re-key contactmoment',
				['momentId' => $momentId, 'exceptionClass' => get_class($e), 'exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end saveRekeyed()
}//end class
