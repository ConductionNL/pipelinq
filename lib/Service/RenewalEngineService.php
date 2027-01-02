<?php

/**
 * Pipelinq RenewalEngineService.
 *
 * Drives the contract renewal lifecycle:
 *   - detects when an `active` contract enters its renewal window and flips it
 *     to `expiring` (the only path to that status — guarded by ContractService)
 *   - creates exactly one renewal lead in the existing pipeline (lead-management),
 *     linked bidirectionally via renewalLeadRef
 *   - reconciles won/lost renewal leads and silent expiry into renewed/churned
 *   - drafts a successor contract on a won renewal
 *   - creates a notice-deadline My Work entry for the owner
 *
 * Idempotent: a contract that already carries a renewalLeadRef is never
 * re-transitioned or re-leaded; the notice-reminder entry is created once.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RenewalEngineServiceInterface;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renewal-window detection + renewal-lead automation engine.
 *
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-window-detection
 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
 */
class RenewalEngineService implements RenewalEngineServiceInterface {
	/**
	 * Hard fallback renewal lead time (days) when nothing is configured.
	 *
	 * @var int
	 */
	private const FALLBACK_LEAD_TIME_DAYS = 60;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app config.
	 * @param ContainerInterface $container The DI container (ObjectService lookup).
	 * @param ContractService $contractService The contract lifecycle service.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private ContractService $contractService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * The admin-configured default renewal lead time, floored at the fallback.
	 *
	 * @return int Days.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-window-detection
	 */
	public function getDefaultLeadTimeDays(): int {
		$configured = (int)$this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'renewal_default_lead_time_days',
			(string)self::FALLBACK_LEAD_TIME_DAYS
		);

		return max($configured, self::FALLBACK_LEAD_TIME_DAYS);
	}//end getDefaultLeadTimeDays()

	/**
	 * The renewal window width for a contract (the larger of noticePeriodDays
	 * and the configured default lead time, fallback 60).
	 *
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return int The window width in days.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-window-detection
	 */
	public function renewalWindowDays(array $contract): int {
		$notice = (int)($contract['noticePeriodDays'] ?? 0);
		return max($notice, $this->getDefaultLeadTimeDays());
	}//end renewalWindowDays()

	/**
	 * Whether a contract has entered its renewal window on a given date.
	 *
	 * True when status === 'active', there is an endDate, and
	 * today >= endDate − renewalWindowDays.
	 *
	 * @param array<string,mixed> $contract The contract.
	 * @param string $today ISO date (Y-m-d) of evaluation.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-window-detection
	 */
	public function isInRenewalWindow(array $contract, string $today): bool {
		if ((string)($contract['status'] ?? '') !== 'active') {
			return false;
		}

		$endDate = (string)($contract['endDate'] ?? '');
		if ($endDate === '') {
			return false;
		}

		$windowOpen = $this->dateMinusDays(
			isoDate: $endDate,
			days: $this->renewalWindowDays(contract: $contract)
		);
		return ($windowOpen !== '' && $today >= $windowOpen);
	}//end isInRenewalWindow()

	/**
	 * Annualize a contract's recurring value (for the renewal-lead value).
	 *
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return float The annualized value.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	public function annualizedValue(array $contract): float {
		$value = (float)($contract['valuePerInterval'] ?? 0);
		switch ((string)($contract['billingInterval'] ?? '')) {
			case 'monthly':
				return round(($value * 12.0), 2);
			case 'quarterly':
				return round(($value * 4.0), 2);
			case 'annual':
			case 'one-off':
			default:
				return round($value, 2);
		}
	}//end annualizedValue()

	/**
	 * Build the renewal-lead payload for a contract.
	 *
	 * @param array<string,mixed> $contract The contract entering its window.
	 *
	 * @return array<string,mixed> The lead payload.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	public function buildRenewalLead(array $contract): array {
		return [
			'title' => sprintf('Renewal: %s', (string)($contract['title'] ?? '')),
			'client' => (string)($contract['clientRef'] ?? ''),
			'value' => $this->annualizedValue(contract: $contract),
			'assignee' => (string)($contract['ownerId'] ?? ''),
			'status' => 'open',
			'tags' => ['renewal'],
			'source' => 'contract-renewal',
			'contractRef' => (string)($contract['id'] ?? ($contract['uuid'] ?? '')),
		];
	}//end buildRenewalLead()

	/**
	 * Process a single contract for the nightly job. Pure orchestration over
	 * the injected services; safe to call repeatedly (idempotent).
	 *
	 * @param array<string,mixed> $contract The contract object.
	 * @param string $today ISO date (Y-m-d) of evaluation.
	 *
	 * @return string A short action code: 'expiring', 'churned-silent', 'noticed', or 'noop'.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-window-detection
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	#[Override]
	public function processContract(array $contract, string $today): string {
		$uuid = $this->uuidOf(contract: $contract);

		// Silent expiry: an expiring contract whose endDate has passed and whose
		// renewal lead never resolved -> churned.
		if ((string)($contract['status'] ?? '') === 'expiring') {
			return $this->processExpiringContract(contract: $contract, today: $today);
		}

		// Window detection: flip active -> expiring and create the renewal lead.
		if ($this->isInRenewalWindow(contract: $contract, today: $today) === true
			&& ((string)($contract['renewalLeadRef'] ?? '')) === ''
		) {
			$leadUuid = $this->createRenewalLead(contract: $contract);
			$contract['status'] = 'expiring';
			$contract['renewalLeadRef'] = $leadUuid;
			// Guarded transition (engine path).
			$this->contractService->assertTransitionAllowed($contract, 'expiring', true);
			$this->store()->save($contract, $uuid);
			return 'expiring';
		}

		return 'noop';
	}//end processContract()

	/**
	 * Handle an already-`expiring` contract: silent-churn detection and the
	 * idempotent notice-deadline My Work entry.
	 *
	 * @param array<string,mixed> $contract The contract object.
	 * @param string $today ISO date (Y-m-d) of evaluation.
	 *
	 * @return string A short action code: 'churned-silent', 'noticed', or 'noop'.
	 */
	private function processExpiringContract(array $contract, string $today): string {
		$uuid = $this->uuidOf(contract: $contract);
		$endDate = (string)($contract['endDate'] ?? '');
		$outcome = (string)($contract['renewalLeadOutcome'] ?? '');
		if ($endDate !== '' && $today > $endDate && $outcome === '') {
			$this->transition(contract: $contract, newStatus: 'churned');
			return 'churned-silent';
		}

		// Notice-deadline My Work entry (idempotent).
		if ($this->noticeDue(contract: $contract, today: $today) === true) {
			$this->createNoticeMyWorkEntry(contract: $contract);
			$contract['noticeReminderSent'] = true;
			$this->store()->save($contract, $uuid);
			return 'noticed';
		}

		return 'noop';
	}//end processExpiringContract()

	/**
	 * Whether the contract's notice deadline has come and no reminder was sent for it yet.
	 *
	 * @param array<string,mixed> $contract The contract object.
	 * @param string              $today    ISO date (Y-m-d) of evaluation.
	 *
	 * @return bool
	 */
	private function noticeDue(array $contract, string $today): bool {
		if ((bool)($contract['noticeReminderSent'] ?? false) === true) {
			return false;
		}

		$deadline = $this->dateMinusDays(
			isoDate: (string)($contract['endDate'] ?? ''),
			days: (int)($contract['noticePeriodDays'] ?? 0)
		);
		return $deadline !== '' && $today >= $deadline;
	}//end noticeDue()

	/**
	 * Reconcile a contract against the outcome of its renewal lead.
	 *
	 * Won  -> renewed + drafted successor.
	 * Lost -> churned.
	 *
	 * @param array<string,mixed> $contract The expiring contract (renewalLeadOutcome set).
	 *
	 * @return string 'renewed', 'churned', or 'noop'.
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-renewal-lead-automation
	 */
	#[Override]
	public function reconcile(array $contract): string {
		$outcome = (string)($contract['renewalLeadOutcome'] ?? '');

		if ($outcome === 'won') {
			$this->transition(contract: $contract, newStatus: 'renewed');
			// The renew lifecycle action may already have drafted it on the save.
			(new ContractSuccessorDrafter(contractService: $this->contractService, store: $this->store()))->draftOnce(predecessor: $contract);
			return 'renewed';
		}

		if ($outcome === 'lost') {
			$this->transition(contract: $contract, newStatus: 'churned');
			return 'churned';
		}

		return 'noop';
	}//end reconcile()

	/**
	 * Contract storage as the system: the engine runs from cron, without a user.
	 *
	 * @return ContractSystemStore
	 */
	private function store(): ContractSystemStore {
		return new ContractSystemStore(contractService: $this->contractService, container: $this->container, logger: $this->logger);
	}//end store()

	/**
	 * Apply a guarded status transition and persist it.
	 *
	 * @param array<string,mixed> $contract The contract.
	 * @param string $newStatus The target status.
	 *
	 * @return void
	 */
	private function transition(array $contract, string $newStatus): void {
		$this->contractService->assertTransitionAllowed($contract, $newStatus, true);
		$contract['status'] = $newStatus;
		$this->store()->save($contract, $this->uuidOf(contract: $contract));
	}//end transition()

	/**
	 * The contract's id, else its uuid ('' when it has neither).
	 *
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return string The contract UUID.
	 */
	private function uuidOf(array $contract): string {
		return (string)($contract['id'] ?? ($contract['uuid'] ?? ''));
	}//end uuidOf()

	/**
	 * Create the renewal lead in the pipeline (lead-management) and return its UUID.
	 *
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return string The created lead UUID ('' on failure).
	 */
	private function createRenewalLead(array $contract): string {
		$registerId = $this->registerResolver->resolve();
		$leadSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'lead_schema', '');
		if ($registerId === '' || $leadSchema === '') {
			return '';
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$saved = $objectService->saveObject(
				$this->buildRenewalLead(contract: $contract),
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $leadSchema)),
				_rbac: false,
				_multitenancy: false
			);

			return $this->savedLeadId(saved: $saved);
		} catch (Throwable $e) {
			$this->logger->error('RenewalEngineService: renewal-lead creation failed', ['error' => $e->getMessage()]);
			return '';
		}//end try
	}//end createRenewalLead()

	/**
	 * The id (or uuid) of the saved lead, '' when it has none.
	 *
	 * @param mixed $saved The saved lead.
	 *
	 * @return string The lead id.
	 */
	private function savedLeadId($saved): string {
		$arr = (array)$saved;
		if (is_object($saved) === true && method_exists($saved, 'jsonSerialize') === true) {
			$arr = $saved->jsonSerialize();
		}

		return (string)($arr['id'] ?? ($arr['uuid'] ?? ''));
	}//end savedLeadId()

	/**
	 * Create the notice-deadline My Work (task) entry for the owner.
	 *
	 * @param array<string,mixed> $contract The contract.
	 *
	 * @return void
	 */
	private function createNoticeMyWorkEntry(array $contract): void {
		$registerId = $this->registerResolver->resolve();
		$taskSchema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'task_schema', '');
		if ($registerId === '' || $taskSchema === '') {
			return;
		}

		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$objectService->saveObject(
				self::noticeEntry(contract: $contract),
				new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $taskSchema)),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->error('RenewalEngineService: notice My Work entry failed', ['error' => $e->getMessage()]);
		}//end try
	}//end createNoticeMyWorkEntry()

	/**
	 * The follow-up task for a contract's notice deadline.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return array<string, string> The follow-up object.
	 */
	private static function noticeEntry(array $contract): array {
		return [
			'type' => 'follow_up',
			'subject' => self::noticeTitle(contract: $contract),
			'status' => 'open',
			'assigneeUserId' => (string)($contract['ownerId'] ?? ''),
			'relatedEntityType' => 'contract',
			'relatedEntityId' => (string)($contract['id'] ?? ($contract['uuid'] ?? '')),
		];
	}//end noticeEntry()

	/**
	 * The subject of the notice-deadline follow-up: a decision is due, or the contract renews unless cancelled.
	 *
	 * @param array<string, mixed> $contract The contract.
	 *
	 * @return string The subject.
	 */
	private static function noticeTitle(array $contract): string {
		$number = (string)($contract['contractNumber'] ?? '');
		if ((bool)($contract['autoRenew'] ?? false) === true) {
			return sprintf('Contract %s renews automatically unless cancelled by the notice deadline', $number);
		}

		return sprintf('Renewal decision due for contract %s', $number);
	}//end noticeTitle()

	/**
	 * Subtract a number of days from an ISO date, returning '' on parse failure.
	 *
	 * @param string $isoDate The ISO date (Y-m-d).
	 * @param int $days The number of days to subtract.
	 *
	 * @return string The resulting ISO date, or '' if $isoDate is unparseable.
	 */
	private function dateMinusDays(string $isoDate, int $days): string {
		if ($isoDate === '') {
			return '';
		}

		$timestamp = strtotime(sprintf('%s -%d days', $isoDate, $days));
		if ($timestamp === false) {
			return '';
		}

		return date('Y-m-d', $timestamp);
	}//end dateMinusDays()
}//end class
