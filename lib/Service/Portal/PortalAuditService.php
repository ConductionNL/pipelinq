<?php

/**
 * Pipelinq PortalAuditService.
 *
 * Append-only audit logging for every sensitive customer-portal action (login,
 * MFA, profile change, document download, request submission, data export,
 * account closure). Records are written once and never updated or deleted, so a
 * DPO / compliance audit can trust the trail (AVG Art. 15, REQ-007, REQ-010).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-customer-portal/specs.md#REQ-010
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Portal;

use OCA\Pipelinq\Kernel\Contracts\PortalAuditServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Writes immutable portal_audit_event records.
 *
 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
 *   sessions, tokens, delegation, documents, invoices, orders, exports and
 *   audit are all unspecified
 */
class PortalAuditService implements PortalAuditServiceInterface {
	/**
	 * Schema slug for audit events.
	 *
	 * @var string
	 */
	private const SCHEMA = 'portalAuditEvent';

	/**
	 * Constructor.
	 *
	 * @param PortalObjectRepository $repository The portal object repository.
	 * @param ITimeFactory $time The time factory.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private PortalObjectRepository $repository,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Append a single audit event. Never throws: an audit-write failure must
	 * not break the action being audited, but it is logged to the server log
	 * so the gap is visible.
	 *
	 * @param string|null $accountId The acting portal account id.
	 * @param string $tenantId The tenant id.
	 * @param string $eventType The event type (e.g. login-success).
	 * @param string $outcome The outcome (success|denied|error|pending-verification).
	 * @param array<string, mixed> $details Event-specific structured detail.
	 *
	 * @return void
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function log(
		?string $accountId,
		string $tenantId,
		string $eventType,
		string $outcome,
		array $details = [],
	): void {
		$event = ['accountId' => $accountId, 'tenantId' => $tenantId, 'eventType' => $eventType, 'outcome' => $outcome];

		$this->write(record: $this->withDetails(record: $event, details: $details));
	}//end log()

	/**
	 * The audit record stamped now, with its promoted detail columns and any remaining structured details.
	 *
	 * @param array<string, mixed> $record  The event's own columns.
	 * @param array<string, mixed> $details Event-specific structured detail.
	 *
	 * @return array<string, mixed> The full record.
	 */
	private function withDetails(array $record, array $details): array {
		$record['occurredAt'] = $this->time->getDateTime()->format(DATE_ATOM);
		$record['targetObjectType'] = ($details['targetObjectType'] ?? null);
		$record['targetObjectId'] = ($details['targetObjectId'] ?? null);
		$record['ipHash'] = ($details['ipHash'] ?? null);
		$record['userAgentHash'] = ($details['userAgentHash'] ?? null);

		// Keep structured details that are not promoted to first-class columns.
		$extra = $details;
		unset($extra['targetObjectType'], $extra['targetObjectId'], $extra['ipHash'], $extra['userAgentHash']);
		if (empty($extra) === false) {
			$record['details'] = $extra;
		}

		return $record;
	}//end withDetails()

	/**
	 * Save an audit record; a failure is logged, never thrown.
	 *
	 * @param array<string, mixed> $record The full record.
	 *
	 * @return void
	 */
	private function write(array $record): void {
		try {
			$this->repository->save(self::SCHEMA, $record);
		} catch (\Throwable $e) {
			$this->logger->error(
				'Pipelinq portal: failed to write audit event',
				['eventType' => $record['eventType'], 'exception' => $e->getMessage()]
			);
		}
	}//end write()

	/**
	 * List audit events for a single account (the account's own trail).
	 *
	 * @param string $accountId The account id.
	 *
	 * @return array<int, array<string, mixed>> The events, newest first.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function getForAccount(string $accountId): array {
		$events = $this->repository->findAll(self::SCHEMA, ['accountId' => $accountId]);
		return $this->sortByOccurredAtDesc(events: $events);
	}//end getForAccount()

	/**
	 * List all audit events for a tenant (DPO / admin access).
	 *
	 * @param string $tenantId The tenant id.
	 *
	 * @return array<int, array<string, mixed>> The events, newest first.
	 * @spec exclude the portal backend has no owning requirement. customer-portal specifies
	 *   ONLY the widget-mode origin allow-list (REQ-PORTAL-ORIGIN); auth, MFA,
	 *   sessions, tokens, delegation, documents, invoices, orders, exports and
	 *   audit are all unspecified
	 */
	#[Override]
	public function getForTenant(string $tenantId): array {
		$events = $this->repository->findAll(self::SCHEMA, ['tenantId' => $tenantId]);
		return $this->sortByOccurredAtDesc(events: $events);
	}//end getForTenant()

	/**
	 * The latest audit events of every tenant, newest first, and how many
	 * there are in all.
	 *
	 * @param int $limit The most events to return.
	 *
	 * @return array{events: array<int, array<string, mixed>>, total: int} The events and the total.
		 * @spec openspec/changes/archive/2026-11-29-portal-tenants-on-one-admin-tab/specs/customer-portal/spec.md#requirement-the-admin-tab-shows-the-latest-portal-actions-across-portals
	 */
	#[Override]
	public function getRecent(int $limit): array {
		$events = $this->sortByOccurredAtDesc(events: $this->repository->findAll(self::SCHEMA));
		return ['events' => array_slice($events, 0, max(1, $limit)), 'total' => count($events)];
	}//end getRecent()

	/**
	 * Sort events by occurredAt descending (most recent first).
	 *
	 * @param array<int, array<string, mixed>> $events The events.
	 *
	 * @return array<int, array<string, mixed>> The sorted events.
	 */
	private function sortByOccurredAtDesc(array $events): array {
		usort(
			$events,
			static function (array $left, array $right): int {
				return strcmp((string)($right['occurredAt'] ?? ''), (string)($left['occurredAt'] ?? ''));
			}
		);

		return $events;
	}//end sortByOccurredAtDesc()
}//end class
