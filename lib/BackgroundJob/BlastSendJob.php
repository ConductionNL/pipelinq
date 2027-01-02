<?php

/**
 * Pipelinq BlastSendJob.
 *
 * TimedJob that drives the marketing dispatch loop. Every 5 minutes it
 * queries Blasts with status `sending`, calls
 * {@see BlastService::dispatchBlastDeliveries()} per Blast (catching
 * per-Blast failures so a single bad row never aborts the whole job),
 * then drains the webhook event queue and processes any inbound events
 * via {@see WebhookProcessorService}.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\BlastSendJobInterface;
use OCA\Pipelinq\Kernel\Contracts\BlastDispatchInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use OCA\Pipelinq\Kernel\Contracts\WebhookProcessorServiceInterface;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\JsonConfigArray;
use OCA\Pipelinq\Util\ObjectServiceTarget;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Background job that dispatches `sending` Blasts and drains webhook events.
 *
 * - Interval: 300 seconds (5 minutes) — matches the proposal's promise of
 *   "unsubscribe propagates within minutes".
 * - Catches per-Blast errors: a failed Blast logs and the loop continues.
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
 */
class BlastSendJob extends TimedJob implements BlastSendJobInterface {
	use JsonConfigArray;
	use PayloadToArray;
	use ContainerObjectService;
	use SavedPayloadId;
	use ObjectServiceTarget;

	/**
	 * Interval in seconds (5 minutes).
	 *
	 * @var int
	 */
	private const INTERVAL = 300;

	/**
	 * App-config key that holds the JSON-encoded webhook event queue.
	 */
	public const WEBHOOK_QUEUE_KEY = 'blast.webhook_queue';

	/**
	 * Maximum number of webhook events drained per run — guards against a
	 * runaway queue dominating the job budget.
	 */
	private const MAX_DRAIN_PER_RUN = 500;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The time factory.
	 * @param IAppConfig $appConfig The app config.
	 * @param ContainerInterface $container DI container for lazy OR.
	 * @param BlastDispatchInterface $blastService Dispatch service.
	 * @param WebhookProcessorServiceInterface $webhookProcessor Webhook event processor.
	 * @param LoggerInterface $logger Logger.
	 * @param SystemAccountRunnerInterface $systemAccount The account the cycle runs as when nobody is signed in (cron).
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	public function __construct(
		ITimeFactory $time,
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private BlastDispatchInterface $blastService,
		private WebhookProcessorServiceInterface $webhookProcessor,
		private LoggerInterface $logger,
		private SystemAccountRunnerInterface $systemAccount,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL);
	}//end __construct()

	/**
	 * Run the dispatch + webhook drain loop.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $argument is required by TimedJob::run().
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
	 */
	#[Override]
	protected function run(mixed $argument): void {
		// Under cron nobody is signed in, and OpenRegister refuses an anonymous
		// read of a blast, so no queued mailing was ever sent. Run the cycle as
		// the signed-in user, else as the pipelinq system account, the account
		// the export jobs run as (granted on the register).
		$this->systemAccount->runAsCurrentOrSystem(fn () => $this->cycle());
	}//end run()

	/**
	 * One dispatch + webhook drain cycle.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	private function cycle(): void {
		$this->logger->info('BlastSendJob: starting cycle');

		$dispatched = $this->dispatchSendingBlasts();
		$drained = $this->drainWebhookQueue();

		$this->logger->info(
			'BlastSendJob: cycle complete',
			['dispatched' => $dispatched, 'webhookEventsDrained' => $drained]
		);
	}//end cycle()

	/**
	 * Iterate Blasts with status `sending` and dispatch each.
	 *
	 * Per-Blast errors are caught + logged so a single failure cannot
	 * block the queue.
	 *
	 * @return int Total deliveries dispatched across all Blasts.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
	 */
	public function dispatchSendingBlasts(): int {
		$blasts = $this->loadSendingBlasts();
		if ($blasts === []) {
			$this->logger->debug('BlastSendJob: no sending blasts');
			return 0;
		}

		$total = 0;
		foreach ($blasts as $blast) {
			$blastId = $this->extractBlastId(blast: $blast);
			if ($blastId === '') {
				continue;
			}

			$total += $this->dispatchBlast(blastId: $blastId);
		}

		return $total;
	}//end dispatchSendingBlasts()

	/**
	 * Dispatch one Blast's deliveries and refresh its totals; a failure is logged, never thrown.
	 *
	 * @param string $blastId The Blast id.
	 *
	 * @return int Deliveries dispatched before any failure.
	 */
	private function dispatchBlast(string $blastId): int {
		$dispatched = 0;
		try {
			$dispatched = $this->blastService->dispatchBlastDeliveries(blastId: $blastId);
			$this->blastService->updateBlastTotals(blastId: $blastId);
		} catch (Throwable $e) {
			// Critical: never abort the whole job on a per-Blast failure.
			$this->logger->warning(
				'BlastSendJob: dispatch failed for blast — continuing',
				['blastId' => $blastId, 'exception' => $e->getMessage()]
			);
		}

		return $dispatched;
	}//end dispatchBlast()

	/**
	 * Drain queued webhook events into the processor.
	 *
	 * Reads the JSON-encoded queue from app config, pops up to
	 * {@see MAX_DRAIN_PER_RUN} events, hands each to
	 * {@see WebhookProcessorService::processEvent()}, and writes the
	 * remainder back. The remainder write happens even on a partial run
	 * so a high-volume burst is absorbed across multiple cycles.
	 *
	 * @return int Number of events drained.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#blastsendjob
	 */
	public function drainWebhookQueue(): int {
		$queue = $this->readQueue();
		if ($queue === []) {
			return 0;
		}

		$batch = array_slice($queue, 0, self::MAX_DRAIN_PER_RUN);
		$remainder = array_slice($queue, count($batch));

		$processed = 0;
		foreach ($batch as $envelope) {
			$processed += (int)$this->processEnvelope(envelope: $envelope);
		}

		$this->writeQueue(queue: $remainder);
		return $processed;
	}//end drainWebhookQueue()

	/**
	 * Hand one queued envelope to the webhook processor; a failure is logged, never thrown.
	 *
	 * @param mixed $envelope The queued envelope: provider and event, anything else is skipped.
	 *
	 * @return bool True when the processor took the event.
	 */
	private function processEnvelope(mixed $envelope): bool {
		$provider = (string)($envelope['provider'] ?? 'unknown');
		$event = ($envelope['event'] ?? []);
		if (is_array($event) === false) {
			return false;
		}

		return $this->processEvent(event: $event, provider: $provider);
	}//end processEnvelope()

	/**
	 * Hand one webhook event to the processor; a failure is logged, never thrown.
	 *
	 * @param array<string, mixed> $event    The normalised event.
	 * @param string               $provider The provider key.
	 *
	 * @return bool True when the processor took the event.
	 */
	private function processEvent(array $event, string $provider): bool {
		try {
			$this->webhookProcessor->processEvent(event: $event, provider: $provider);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastSendJob: webhook event processing failed',
				['provider' => $provider, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end processEvent()

	/**
	 * Append one webhook event envelope to the queue (called from the
	 * BlastWebhookController fast path).
	 *
	 * @param string $provider Provider key.
	 * @param array<string, mixed> $event Normalised event payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-05-jobs-and-webhooks/tasks.md#webhooks
	 */
	#[Override]
	public function enqueueWebhookEvent(string $provider, array $event): void {
		$queue = $this->readQueue();
		$queue[] = [
			'provider' => $provider,
			'event' => $event,
			'receivedAt' => gmdate('Y-m-d\TH:i:s\Z'),
		];
		$this->writeQueue(queue: $queue);
	}//end enqueueWebhookEvent()

	/**
	 * The configured register, or `pipelinq` while none is configured.
	 *
	 * @return string The register id or slug.
	 */
	private function blastRegister(): string {
		$register = $this->registerResolver->resolve();
		if ($register === '') {
			return 'pipelinq';
		}

		return $register;
	}//end blastRegister()

	/**
	 * Load Blasts with status `sending` via OpenRegister.
	 *
	 * @return array<int, array<string, mixed>> Sending blasts.
	 */
	private function loadSendingBlasts(): array {
		$target = $this->objectTarget(
			register: $this->blastRegister(),
			schema: $this->appConfig->getValueString(AppIdentity::APP_ID, 'blast_schema', 'blast')
		);
		if ($target === null) {
			return [];
		}

		[$register, $schema, $objectService] = $target;

		return $this->payloadsOf(
			rows: $this->sendingRows(
				objectService: $objectService,
				filters: [
					'status' => 'sending',
					'register' => $register,
					'schema' => $schema,
				]
			)
		);
	}//end loadSendingBlasts()

	/**
	 * The blast rows matching the filters, or [] when the read fails (logged).
	 *
	 * @param object                $objectService OpenRegister's ObjectService.
	 * @param array<string, string> $filters       The status, register and schema filters.
	 *
	 * @return iterable<mixed> The rows.
	 */
	private function sendingRows(object $objectService, array $filters): iterable {
		try {
			$rows = $objectService->findAll(
				config: [
					'filters' => $filters,
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastSendJob.loadSendingBlasts: findAll failed',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		return ($rows ?? []);
	}//end sendingRows()

	/**
	 * The non-empty payloads of the rows.
	 *
	 * @param iterable<mixed> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>> The payloads.
	 */
	private function payloadsOf(iterable $rows): array {
		$out = [];
		foreach ($rows as $row) {
			$payload = $this->toArray(value: $row);
			if ($payload !== []) {
				$out[] = $payload;
			}
		}

		return $out;
	}//end payloadsOf()

	/**
	 * Read the webhook queue from app config.
	 *
	 * @return array<int, array<string, mixed>> Queue entries.
	 */
	private function readQueue(): array {
		return $this->jsonConfigArray(key: self::WEBHOOK_QUEUE_KEY);
	}//end readQueue()

	/**
	 * Persist the webhook queue back to app config.
	 *
	 * @param array<int, array<string, mixed>> $queue Queue entries.
	 *
	 * @return void
	 */
	private function writeQueue(array $queue): void {
		if ($queue === []) {
			try {
				$this->appConfig->deleteKey(AppIdentity::APP_ID, self::WEBHOOK_QUEUE_KEY);
			} catch (Throwable $e) {
				$this->logger->info(
					'BlastSendJob.writeQueue: deleteKey failed — falling back to empty array',
					['exception' => $e->getMessage()]
				);
				$this->appConfig->setValueString(AppIdentity::APP_ID, self::WEBHOOK_QUEUE_KEY, '[]');
			}

			return;
		}

		$encoded = json_encode($queue);
		if ($encoded === false) {
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::WEBHOOK_QUEUE_KEY, $encoded);
	}//end writeQueue()

	/**
	 * Extract a Blast identifier from a loaded row.
	 *
	 * @param array<string, mixed> $blast Blast payload.
	 *
	 * @return string Identifier or empty.
	 */
	private function extractBlastId(array $blast): string {
		return $this->extractId(payload: $blast);
	}//end extractBlastId()
}//end class
