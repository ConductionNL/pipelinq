<?php

/**
 * Pipelinq DataDeletionService.
 *
 * AVG / GDPR right-to-be-forgotten for the appointment-booking module. Calls
 * OpenRegister's canonical, legal-hold-aware erasure
 * (`DataSubjectRequestService::erase` in `pseudonymise` mode) DIRECTLY — the
 * former app-side `OrGdprBridge` adapter was removed by consume-or-dsar
 * (ADR-047 Phase 3), so the OR service is now resolved lazily through the
 * container (OR-absent safe). This replaces the earlier divergent named-field
 * SHA-256 hashing of `customerName` / `customerEmail` / `customerPhone`.
 *
 * OR's pseudonymise mode is a field-level VALUE overwrite (matching PII becomes
 * the `[erased]` token) followed by a save — it never deletes the owning row,
 * and it skips any object under an active legal hold / immutable archival
 * status. That is exactly what keeps the NL Boekhoudplicht 7-year booking
 * retention intact: the Booking row survives, only its PII is removed, so the
 * accounting aggregates (counts, totals, revenue) stay valid.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-23-pipelinq-avg-adopt-or-gdpr/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * AVG right-to-be-forgotten erasure for Bookings, via OR's canonical capability.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Wires only the OR container
 *  and a logger.
 *
 * @spec openspec/changes/archive/2026-06-23-pipelinq-avg-adopt-or-gdpr/design.md
 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-014-openregister-compliance-subsystem-consumption-boundary
 */
class DataDeletionService {
	/**
	 * Fully-qualified name of OR's consumable data-subject-request service.
	 *
	 * @var string
	 */
	public const OR_REQUEST_SERVICE = 'OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService';

	/**
	 * OR erase mode: field-level pseudonymise (row retained, PII overwritten).
	 *
	 * Mirrors DataSubjectRequestService::ERASE_MODE_PSEUDONYMISE. Pipelinq always
	 * erases in this mode so the underlying record survives — this is what keeps
	 * the NL 7-year Boekhoudplicht booking retention intact while the PII is
	 * removed.
	 *
	 * @var string
	 */
	public const ERASE_MODE_PSEUDONYMISE = 'pseudonymise';

	/**
	 * Constructor.
	 *
	 * OR's `DataSubjectRequestService` is resolved lazily through the DI
	 * container (the same OR-absent-safe pattern the AVG repository uses for
	 * `ObjectService`) so the app still loads when OR is absent; the erase verb
	 * degrades to a safe empty result in that case rather than throwing.
	 *
	 * @param ContainerInterface $container The DI container (lazy OR resolve).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Erase a customer's identifying data via OR's pseudonymise erasure.
	 *
	 * Delegates to OpenRegister's `DataSubjectRequestService::erase` in
	 * `pseudonymise` mode: OR discovers the customer's objects through its NER
	 * index (RBAC + tenant scoped), overwrites the matching PII values in place
	 * with the `[erased]` token, and RETAINS every row. Any Booking held by an
	 * active legal hold or immutable archival status (NL Boekhoudplicht 7-year
	 * retention) is reported back in the `held` bucket and left untouched — the
	 * row is never deleted. The customer identifier is never logged in full.
	 *
	 * @param string $customerId The customer subject identifier whose data to erase.
	 * @param bool $dryRun When true, report matches/holds without mutating.
	 *
	 * @return array<string, int> Summary {bookings: <erased>, held: <held>} for logging/audit.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#requirement-req-avg-014-openregister-compliance-subsystem-consumption-boundary
	 * @spec openspec/specs/avg-verzoeken-workflow/spec.md#REQ-AVG-018
	 */
	public function pseudonymizeCustomerBookings(string $customerId, bool $dryRun = false): array {
		$summary = ['bookings' => 0, 'held' => 0];

		if ($customerId === '') {
			return $summary;
		}

		$result = $this->eraseViaOr(subjectId: $customerId, dryRun: $dryRun);

		$summary['bookings'] = count((array)($result['erased'] ?? []));
		$summary['held'] = count((array)($result['held'] ?? []));

		$this->logger->info(
			'Pipelinq: AVG booking erasure via OR completed',
			[
				'summary' => $summary,
				'dryRun' => $dryRun,
				'complete' => (bool)($result['complete'] ?? false),
				'timestamp' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			]
		);

		return $summary;
	}//end pseudonymizeCustomerBookings()

	/**
	 * Erase what is stored about a citizen's BSN once an AVG art. 17 request is granted.
	 *
	 * Deletes the BRP person rows and opt-out flags and pseudonymises every BSN
	 * audit record; the audit records stay, so they remain traceable by actor,
	 * time and purpose binding.
	 *
	 * @param string $rawBsn Raw BSN of the citizen whose erasure request was granted.
	 *
	 * @return array{persons: int, optOuts: int, auditRecords: int} Rows touched per kind.
	 *
	 * @throws RuntimeException When the pseudonym secret is missing, a delete fails or the audit records cannot be pseudonymised.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	public function eraseBsnData(
		#[SensitiveParameter]
		string $rawBsn,
	): array {
		if ($rawBsn === '') {
			return ['persons' => 0, 'optOuts' => 0, 'auditRecords' => 0];
		}

		$summary = $this->runBsnErasure(rawBsn: $rawBsn);

		$this->logger->info('Pipelinq: AVG BSN erasure completed', ['summary' => $summary]);

		return $summary;
	}//end eraseBsnData()

	/**
	 * Erase the BSN data unless OpenRegister kept data of the same subject back.
	 *
	 * When the summary of the OpenRegister erasure reports held, withheld or failed
	 * objects, or says the erasure is not complete, the citizen's data is still kept
	 * there, so the BSN rows are kept too; a later erasure, once the hold lifts, runs
	 * them. The decision is logged as counts, never with the BSN.
	 *
	 * @param string               $rawBsn  Raw BSN of the citizen whose erasure was carried out.
	 * @param array<string, mixed> $summary The erasure summary of OpenRegister.
	 *
	 * @return array{persons: int, optOuts: int, auditRecords: int}|null Rows touched, or null when the erasure was skipped.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	public function eraseBsnDataUnlessKeptBack(
		#[SensitiveParameter]
		string $rawBsn,
		array $summary,
	): ?array {
		$kept = $this->keptBack(summary: $summary);
		if ($kept !== []) {
			$this->logger->warning('Pipelinq: the BSN erasure is skipped because OpenRegister kept data back', ['kept' => $kept]);

			return null;
		}

		return $this->eraseBsnData(rawBsn: $rawBsn);
	}//end eraseBsnDataUnlessKeptBack()

	/**
	 * What OpenRegister kept back, as a count per bucket; an incomplete summary without a bucket counts as one.
	 *
	 * @param array<string, mixed> $summary The erasure summary of OpenRegister.
	 *
	 * @return array<string, int> Objects per bucket that is not empty; empty when everything was erased.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	private function keptBack(array $summary): array {
		$kept = [];
		foreach (['held', 'withheld', 'failed'] as $bucket) {
			$count = count((array)($summary[$bucket] ?? []));
			if ($count > 0) {
				$kept[$bucket] = $count;
			}
		}

		if ($kept === [] && ($summary['complete'] ?? true) === false) {
			$kept['incomplete'] = 1;
		}

		return $kept;
	}//end keptBack()

	/**
	 * Run the BSN erasure; a failure is logged and rethrown without a completed line.
	 *
	 * @param string $rawBsn Raw BSN of the citizen whose erasure request was granted.
	 *
	 * @return array{persons: int, optOuts: int, auditRecords: int} Rows touched per kind.
	 *
	 * @throws RuntimeException When the pseudonym secret is missing, a delete fails or the audit records cannot be pseudonymised.
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-02
	 */
	private function runBsnErasure(
		#[SensitiveParameter]
		string $rawBsn,
	): array {
		try {
			return $this->container->get(BsnErasure::class)->erase(rawBsn: $rawBsn);
		} catch (Throwable $e) {
			$this->logger->error('Pipelinq: AVG BSN erasure failed', ['error' => $e->getMessage()]);
			throw new RuntimeException('The BSN erasure failed and is not complete: ' . $e->getMessage(), 0, $e);
		}
	}//end runBsnErasure()

	/**
	 * Erase a subject's data via OR's legal-hold-aware field-level pseudonymise.
	 *
	 * Resolves OR's `DataSubjectRequestService` lazily and always uses the
	 * PSEUDONYMISE mode so the owning records are RETAINED (the row survives,
	 * matching PII values become OR's `[erased]` token). Objects under an active
	 * legal hold or in an immutable archival status are reported back in the
	 * `held` bucket and never mutated — this preserves the NL Boekhoudplicht
	 * 7-year booking retention. When OR is absent, or the call throws, this
	 * degrades to a safe empty summary rather than throwing.
	 *
	 * @param string $subjectId The subject identifier value, over every GdprEntity type.
	 * @param bool $dryRun When true, report matches/holds without mutating.
	 *
	 * @return array<string, mixed> OR's erase summary (erased/held/failed buckets).
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/changes/archive/2026-06-23-pipelinq-avg-adopt-or-gdpr/design.md
	 */
	private function eraseViaOr(string $subjectId, bool $dryRun = false): array {
		$service = $this->requestService();
		if ($service === null) {
			return ['subject' => $subjectId, 'matchedCount' => 0, 'erased' => [], 'held' => [], 'failed' => [], 'complete' => false];
		}

		try {
			return $service->erase(
				request: new ErasureRequest(
					subjectId: $subjectId,
					type: null,
					eraseMode: self::ERASE_MODE_PSEUDONYMISE,
					dryRun: $dryRun
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Pipelinq AVG: OR erase failed',
				['exception' => $e->getMessage()]
			);
			return ['subject' => $subjectId, 'matchedCount' => 0, 'erased' => [], 'held' => [], 'failed' => [], 'complete' => false];
		}
	}//end eraseViaOr()

	/**
	 * Resolve OR's data-subject-request service, or null when unavailable.
	 *
	 * @return object|null The DataSubjectRequestService, or null.
	 */
	private function requestService(): ?object {
		try {
			return $this->container->get(self::OR_REQUEST_SERVICE);
		} catch (Throwable $e) {
			return null;
		}
	}//end requestService()
}//end class
