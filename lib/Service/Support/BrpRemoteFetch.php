<?php

/**
 * Pipelinq BrpRemoteFetch.
 *
 * Fetches a person from the remote BRP and shapes the result. The host class provides the HTTP client, config and logger.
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

use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\Pipelinq\Service\HaalCentraalException;
use OCA\Pipelinq\Service\PersonLookup\LookupQuery;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use Throwable;

/**
 * Fetches a person from the remote BRP and shapes the result. The host class provides the HTTP client, config and logger.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
trait BrpRemoteFetch {

	/**
	 * The person for a lookup: from the cache, else from the BRP.
	 *
	 * @param LookupQuery $query The lookup.
	 *
	 * @return PersonFetch
	 */
	private function fetchPerson(LookupQuery $query): PersonFetch {
		$cached = $this->cacheService->get($query->rawBsn);
		if ($cached !== null) {
			return new PersonFetch(person: $cached, result: new LookupResult(outcome: 'succeeded', responseCode: 200), fromCache: true, durationMs: null);
		}

		return $this->fetchRemotePerson(query: $query);
	}//end fetchPerson()

	/**
	 * Fetch a person from the BRP, store it in the cache and record its opt-out flag.
	 *
	 * A failure after the BRP answered keeps the correlation id and the
	 * duration, and no person: the lookup answers an error.
	 *
	 * @param LookupQuery $query The lookup.
	 *
	 * @return PersonFetch
	 */
	private function fetchRemotePerson(LookupQuery $query): PersonFetch {
		$fetch = new PersonFetch(person: null, result: new LookupResult(outcome: 'error', responseCode: 0), fromCache: false, durationMs: null);
		try {
			$remote = $this->haalCentraal->lookupPersoon($query->rawBsn, $query->reason->linkedRequest);
			if ($remote === null) {
				return new PersonFetch(person: null, result: new LookupResult(outcome: 'not-found', responseCode: 404), fromCache: false, durationMs: null);
			}

			$fetch  = $this->remoteMeta(remote: $remote);
			$person = $this->remotePerson(remote: $remote, query: $query);

			// The opt-out flag is written before the person is cached, so a failed
			// write leaves no cached person behind a lookup that answered an error.
			$this->optOut->recordFromBrpResponse(
				$query->rawBsn,
				(string)($person['indicationSecret'] ?? '0')
			);
			return $fetch->succeeded(person: $this->cacheService->set($person));
		} catch (HaalCentraalException $e) {
			return $this->brpFailure(fetch: $fetch, failure: $e);
		} catch (Throwable $e) {
			$this->logger->error(
				'Unexpected BRP lookup failure',
				['error' => $e->getMessage()]
			);
			return $fetch->withResult(result: new LookupResult(outcome: 'error', responseCode: 500, correlationId: $fetch->result->correlationId));
		}//end try
	}//end fetchRemotePerson()

	/**
	 * The fetch of a BRP answer that was a failure: a status 0 is a timeout.
	 *
	 * @param PersonFetch           $fetch   What was known before the failure.
	 * @param HaalCentraalException $failure The failure.
	 *
	 * @return PersonFetch
	 */
	private function brpFailure(PersonFetch $fetch, HaalCentraalException $failure): PersonFetch {
		$outcome = 'error';
		if ($failure->getStatusCode() === 0) {
			$outcome = 'timeout';
		}

		return $fetch->withResult(
			result: new LookupResult(outcome: $outcome, responseCode: $failure->getStatusCode(), correlationId: $failure->getCorrelationId())
		);
	}//end brpFailure()

	/**
	 * The meta fields of a BRP answer, before its person is stored.
	 *
	 * @param array<string, mixed> $remote The BRP answer with its `_` meta keys.
	 *
	 * @return PersonFetch
	 */
	private function remoteMeta(array $remote): PersonFetch {
		return new PersonFetch(
			person: null,
			result: new LookupResult(
				outcome: 'error',
				responseCode: (int)($remote['_responseStatus'] ?? 200),
				correlationId: ($remote['_correlationId'] ?? null),
			),
			fromCache: false,
			durationMs: ($remote['_responseDurationMs'] ?? null),
		);
	}//end remoteMeta()

	/**
	 * A BRP answer as a person to cache: meta keys removed, BSN hashed, links set.
	 *
	 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/tasks.md#task-4.2
	 * @param array<string, mixed> $remote The BRP answer.
	 * @param LookupQuery          $query  The lookup.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash() is a pure static hashing utility.
	 */
	private function remotePerson(array $remote, LookupQuery $query): array {
		unset($remote['_correlationId'], $remote['_responseDurationMs'], $remote['_responseStatus']);

		$remote['bsnHash'] = BsnValidationService::hash($query->rawBsn);
		// `lookupRequestId` is back-filled once the lookup verzoek is saved,
		// and `gekoppeldContact` is set only when the lookup names a contact:
		// both are uuids, so an empty string would make the cache write fail.
		unset($remote['lookupRequestId'], $remote['gekoppeldContact']);
		if ($query->links->contactId !== '') {
			$remote['gekoppeldContact'] = $query->links->contactId;
		}

		return $remote;
	}//end remotePerson()
}//end trait
