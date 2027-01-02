<?php

/**
 * Pipelinq MailboxResolver.
 *
 * BSN → mailbox-availability resolver with 24-hour TTL cache backed by
 * the MailboxResolution OR schema. Index lookups happen on `bsnHash`
 * (HMAC-SHA256) so plaintext BSN never appears in WHERE clauses
 * (REQ-MAILBOX-002, REQ-ENCRYPTION-008).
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
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-MAILBOX-002
 * @spec openspec/specs/berichtenbox/spec.md#REQ-OPTIN-011
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Util\OptionalPayloadToArray;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SensitiveParameter;

/**
 * Mailbox lookup with TTL cache.
 *
 * @spec openspec/specs/berichtenbox/spec.md#REQ-MAILBOX-002
 */
class MailboxResolver {
	use ResolvesRegister;
	use OptionalPayloadToArray;

	/**
	 * Default cache TTL in seconds (24h per Logius SLA).
	 *
	 * @var int
	 */
	public const DEFAULT_TTL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App config service.
	 * @param EncryptionService $encryption Encryption service (BSN hashing + crypto).
	 * @param LogiusConnector $logiusConnector Logius API wrapper.
	 * @param LoggerInterface $logger Logger.
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly EncryptionService $encryption,
		private readonly LogiusConnector $logiusConnector,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Resolve mailbox availability for a BSN, caching the result.
	 *
	 * @param string $bsn The plaintext BSN.
	 * @param string $tenantId The tenant identifier.
	 *
	 * @return array{mailboxAvailable: bool, optedOut: bool, expiresAt: string, resolvedAt: string, bsnHash: string, source: string}
	 *
	 * @throws RuntimeException On configuration error.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	public function resolve(
		#[SensitiveParameter]
		string $bsn,
		string $tenantId,
	): array {
		$bsnHash = $this->encryption->hashBsn($bsn, $tenantId);
		$cached = $this->lookupCache(bsnHash: $bsnHash);
		if ($cached !== null) {
			$cached['source'] = 'cache';
			return $cached;
		}

		return $this->resolveFresh(bsn: $bsn, tenantId: $tenantId, bsnHash: $bsnHash);
	}//end resolve()

	/**
	 * Check the mailbox with Logius, cache the row and describe it.
	 *
	 * @param string $bsn      The plaintext BSN.
	 * @param string $tenantId The tenant identifier.
	 * @param string $bsnHash  The HMAC of the BSN.
	 *
	 * @return array{mailboxAvailable: bool, optedOut: bool, expiresAt: string, resolvedAt: string, bsnHash: string, source: string}
	 */
	private function resolveFresh(#[SensitiveParameter] string $bsn, string $tenantId, string $bsnHash): array {
		$row = $this->freshRow(
			lookup: ['bsn' => $bsn, 'tenantId' => $tenantId, 'bsnHash' => $bsnHash, 'available' => $this->mailboxAvailable(bsn: $bsn)]
		);
		$this->writeCache(row: $row);

		return [
			'mailboxAvailable' => $row['mailboxAvailable'],
			'optedOut' => false,
			'resolvedAt' => $row['resolvedAt'],
			'expiresAt' => $row['expiresAt'],
			'bsnHash' => $bsnHash,
			'source' => 'logius',
		];
	}//end resolveFresh()

	/**
	 * Whether Logius has a mailbox for the BSN; a failed check counts as unavailable.
	 *
	 * @param string $bsn The plaintext BSN.
	 *
	 * @return bool
	 */
	private function mailboxAvailable(#[SensitiveParameter] string $bsn): bool {
		try {
			return $this->logiusConnector->checkMailboxExists($bsn);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Berichtenbox mailbox check failed; treating as unavailable.',
				['exception' => $e->getMessage()]
			);
		}

		return false;
	}//end mailboxAvailable()

	/**
	 * The cache row of one fresh lookup, valid for the default TTL.
	 *
	 * @param array<string, mixed> $lookup The `bsn`, `tenantId`, `bsnHash` and `available`.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function freshRow(#[SensitiveParameter] array $lookup): array {
		$now = new DateTimeImmutable('@'.time());

		return [
			'bsn' => $this->encryption->encrypt($lookup['bsn'], $lookup['tenantId']),
			'bsnHash' => $lookup['bsnHash'],
			'mailboxAvailable' => $lookup['available'],
			'resolvedAt' => $now->format(DATE_ATOM),
			'expiresAt' => $now->modify('+' . self::DEFAULT_TTL_SECONDS . ' seconds')->format(DATE_ATOM),
			'optedOut' => false,
		];
	}//end freshRow()

	/*
	 * NO OPT-OUT WRITER HERE.
	 *
	 * `markOptedOut()` used to write an opted-out row into this resolver's own
	 * cache. It had no caller. Recording an opt-out is already live under
	 * `OptOutService` — `recordLocalOptOut()` reached through
	 * `BrpController`, and `recordFromBrpResponse()` from the BRP response —
	 * so this was a second writer for the same fact in a second store.
	 */

	/**
	 * Look up a cached resolution by bsnHash.
	 *
	 * @param string $bsnHash The HMAC of the BSN.
	 *
	 * @return array|null The cached row or null when expired/absent.
	 */
	private function lookupCache(string $bsnHash): ?array {
		$rows = $this->findCacheRows(bsnHash: $bsnHash);
		if ($rows === null) {
			return null;
		}

		$now = new DateTimeImmutable('@'.time());
		foreach ($rows as $row) {
			$hit = $this->freshCacheHit(row: $row, now: $now, bsnHash: $bsnHash);
			if ($hit !== null) {
				return $hit;
			}
		}

		return null;
	}//end lookupCache()

	/**
	 * Find the cached rows for a bsnHash, or null when the lookup fails.
	 *
	 * @param string $bsnHash The HMAC of the BSN.
	 *
	 * @return iterable<mixed>|null
	 */
	private function findCacheRows(string $bsnHash): iterable|null {
		[$register, $schema] = $this->config();
		try {
			return $this->getObjectService()->findAll(config: ['filters' => ['register' => $register, 'schema' => $schema, 'bsnHash' => $bsnHash]]);
		} catch (\Throwable $e) {
			$this->logger->warning('MailboxResolver cache lookup failed.', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end findCacheRows()

	/**
	 * The resolution a cached row holds while it has not expired, else null.
	 *
	 * @param mixed             $row     The cached row.
	 * @param DateTimeImmutable $now     The current time.
	 * @param string            $bsnHash The HMAC of the BSN.
	 *
	 * @return array|null
	 */
	private function freshCacheHit(mixed $row, DateTimeImmutable $now, string $bsnHash): array|null {
		$data = $this->toArray(object: $row);
		if ($data === null) {
			return null;
		}

		$expiresAt = $this->unexpiredAt(data: $data, now: $now);
		if ($expiresAt === null) {
			return null;
		}

		return [
			'mailboxAvailable' => (bool)($data['mailboxAvailable'] ?? false),
			'optedOut' => (bool)($data['optedOut'] ?? false),
			'resolvedAt' => (string)($data['resolvedAt'] ?? $now->format(DATE_ATOM)),
			'expiresAt' => $expiresAt,
			'bsnHash' => $bsnHash,
			'source' => 'cache',
		];
	}//end freshCacheHit()

	/**
	 * A cached row's expiresAt when it lies in the future, else null.
	 *
	 * @param array             $data The cached row.
	 * @param DateTimeImmutable $now  The current time.
	 *
	 * @return string|null
	 */
	private function unexpiredAt(array $data, DateTimeImmutable $now): string|null {
		$expiresAt = $data['expiresAt'] ?? null;
		if (is_string($expiresAt) === false) {
			return null;
		}

		try {
			$expires = new DateTimeImmutable($expiresAt);
		} catch (\Throwable) {
			return null;
		}

		if ($expires > $now) {
			return $expiresAt;
		}

		return null;
	}//end unexpiredAt()

	/**
	 * Persist (or upsert) a cache row.
	 *
	 * @param array $row The MailboxResolution payload.
	 *
	 * @return void
	 */
	private function writeCache(array $row): void {
		[$register, $schema] = $this->config();
		try {
			$this->getObjectService()->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'MailboxResolver cache write failed.',
				['exception' => $e->getMessage()]
			);
		}
	}//end writeCache()

	/**
	 * Get OR ObjectService.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface
	 */
	private function getObjectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		// Injected (ADR-083): a property read throws nothing, so the old
		// catch was unreachable — phpstan reports it as a dead catch.
		return $this->objectService;
	}//end getObjectService()

	/**
	 * Read register + schema config.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function config(): array {
		$register = $this->resolvedRegisterId();
		$schema = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'mailboxResolution_schema',
			''
		);

		if ($register === '' || $schema === '') {
			throw new RuntimeException('MailboxResolution register or schema not configured.');
		}

		return [$register, $schema];
	}//end config()
}//end class
