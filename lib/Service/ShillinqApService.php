<?php

/**
 * Pipelinq ShillinqApService.
 *
 * Maps approved pipelinq expense payloads to the Shillinq AP CloudEvents
 * envelope and dispatches them, one-way, through OpenRegister's
 * WebhookService. Delivery is fire-and-forget: a missing consumer or an
 * unavailable OpenRegister must never fail the originating expense write.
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
 * @spec openspec/changes/archive/2026-06-14-pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\ShillinqApServiceInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds and dispatches Shillinq AP voucher CloudEvents.
 *
 * The detected Shillinq app is the integration toggle: without it dispatch is
 * off ({@see self::shouldDispatch()}). With it, expense approvals are emitted
 * as CloudEvents 1.0 envelopes through OpenRegister's WebhookService.
 *
 * @spec openspec/changes/archive/2026-06-14-pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-003
 */
class ShillinqApService implements ShillinqApServiceInterface {
	use DispatchesShillinqApproval;

	/**
	 * CloudEvents type for an approved expense.
	 *
	 * @var string
	 */
	public const EVENT_EXPENSE_APPROVED = 'nl.conduction.pipelinq.expense.approved';

	/**
	 * CloudEvents source for AP events.
	 *
	 * @var string
	 */
	private const EVENT_SOURCE = '/apps/pipelinq/expenses';

	/**
	 * Constructor.
	 *
	 * @param IntegrationDetector $integrations Detects the Shillinq app on this server.
	 * @param ContainerInterface $container The DI container (OpenRegister WebhookService lookup).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private IntegrationDetector $integrations,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dispatch an expense approval event to the Shillinq AP webhook.
	 *
	 * @param array<string, mixed> $expense The expense object data (must contain uuid + amount).
	 * @param string $approvedBy The approving user id.
	 * @param string $approvedAt The ISO 8601 approval timestamp.
	 *
	 * @return bool True on successful dispatch, false on failure or when unconfigured.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-expense-to-shillinq-ap/specs.md#REQ-AP-003
	 */
	#[Override]
	public function dispatchApEvent(array $expense, string $approvedBy, string $approvedAt): bool {
		return $this->dispatchApproval(
			payload: fn (ShillinqApproval $approval): array => $this->buildApPayload(expense: $expense, approval: $approval),
			handOff: 'AP',
			approvedBy: $approvedBy,
			approvedAt: $approvedAt
		);
	}//end dispatchApEvent()

	/**
	 * Build the CloudEvents 1.0 envelope for an approved expense.
	 *
	 * The payload shape matches REQ-AP-003 Scenario 7 exactly so Shillinq
	 * consumers can be conformance-tested independently of pipelinq.
	 *
	 * @param array<string, mixed> $expense  The expense object data.
	 * @param ShillinqApproval     $approval Who approved it, and when.
	 *
	 * @return array<string, mixed> The CloudEvent payload.
	 */
	private function buildApPayload(array $expense, ShillinqApproval $approval): array {
		return $this->approvalEnvelope(
			type: self::EVENT_EXPENSE_APPROVED,
			source: self::EVENT_SOURCE,
			id: (string)($expense['uuid'] ?? $expense['id'] ?? ''),
			approval: $approval,
			data: $this->expenseData(expense: $expense, approval: $approval)
		);
	}//end buildApPayload()

	/**
	 * The `data` of an expense-approved CloudEvent.
	 *
	 * @param array<string, mixed> $expense  The expense object data.
	 * @param ShillinqApproval     $approval Who approved it, and when.
	 *
	 * @return array<string, mixed> The event data.
	 */
	private function expenseData(array $expense, ShillinqApproval $approval): array {
		$projectId = null;
		if (isset($expense['project']) === true && $expense['project'] !== '') {
			$projectId = (string)$expense['project'];
		}

		return [
			'expenseId' => (string)($expense['uuid'] ?? $expense['id'] ?? ''),
			'amount' => (float)($expense['amount'] ?? 0),
			'currency' => (string)($expense['currency'] ?? 'EUR'),
			'categoryId' => (string)($expense['category'] ?? ''),
			'clientId' => (string)($expense['client'] ?? ''),
			'projectId' => $projectId,
			'billable' => (bool)($expense['billable'] ?? false),
			'approvedBy' => $approval->approvedBy,
			'approvedAt' => $approval->approvedAt,
		];
	}//end expenseData()

}//end class
