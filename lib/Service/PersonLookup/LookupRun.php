<?php

/**
 * Pipelinq LookupRun.
 *
 * One person lookup after its person was fetched.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\PersonLookup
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\PersonLookup;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\BsnValidationService;

/**
 * The query, the acting role, the request moment and the fetch of one lookup.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-01
 */
class LookupRun {
	/**
	 * Constructor.
	 *
	 * @param LookupQuery       $query       The lookup asked for.
	 * @param string            $actorRole   The role the actor looks up under.
	 * @param DateTimeImmutable $requestedAt When the lookup started.
	 * @param PersonFetch       $fetch       What fetching the person gave.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly LookupQuery $query,
		public readonly string $actorRole,
		public readonly DateTimeImmutable $requestedAt,
		public readonly PersonFetch $fetch,
	) {
	}//end __construct()

	/**
	 * The brpLookupVerzoek record of this lookup, without null fields.
	 *
	 * @param string $actor The session user who looked up.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-01
	 */
	public function record(string $actor): array {
		$record = [
			...$this->requestFields(actor: $actor),
			...$this->responseFields(),
		];
		return array_filter($record, static fn ($v) => $v !== null);
	}//end record()

	/**
	 * What was asked, by whom and why.
	 *
	 * @param string $actor The session user who looked up.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BsnValidationService::hash() is a pure static hashing utility.
	 */
	private function requestFields(string $actor): array {
		return [
			'bsnHash' => BsnValidationService::hash($this->query->rawBsn),
			'verzoekreden' => $this->query->reason->verzoekreden,
			'purposeBinding' => $this->query->reason->purposeBinding,
			'basis' => $this->query->basis,
			'requestedBy' => $actor,
			'requestedOnBehalfOf' => $this->actorRole,
			'requestMoment' => $this->requestedAt->format(DATE_ATOM),
			'linkedRequest' => $this->query->reason->linkedRequest,
			'gekoppeldContact' => $this->linkedContact(),
		];
	}//end requestFields()

	/**
	 * The contact the lookup was made for, or null when it was made for none.
	 *
	 * @return string|null
	 */
	private function linkedContact(): ?string {
		if ($this->query->links->contactId === '') {
			return null;
		}

		return $this->query->links->contactId;
	}//end linkedContact()

	/**
	 * What the BRP answered.
	 *
	 * @return array<string, mixed>
	 */
	private function responseFields(): array {
		$fetch = $this->fetch;
		return [
			'responseStatus' => $fetch->result->outcome,
			'responseMoment' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM),
			'responseDurationMs' => $fetch->durationMs,
			'haalcentraalCorrelationId' => $fetch->result->correlationId,
			'responseContainsSecrecy' => $fetch->isSecret(),
			'responseInCache' => $fetch->fromCache,
			'cacheExpiresOn' => ($fetch->person['retentionTo'] ?? null),
		];
	}//end responseFields()
}//end class
