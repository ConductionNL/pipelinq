<?php

/**
 * Pipelinq BlastService.
 *
 * Send-orchestration engine for the marketing-segmentation-and-blast
 * chain. Owns the lifecycle transition from `draft` Blast to a queue of
 * BlastDelivery rows and the throttled batch dispatch. The per-delivery send
 * itself (render, resolve the Blast's `mailTransport`, dispatch to the
 * matching adapter) lives in
 * `OCA\Pipelinq\Service\Marketing\MailTransportService` since
 * marketing-mail-transports: BlastService never touches provider SDKs or
 * credentials, and no longer touches an OpenConnector source directly
 * either — that is `ConnectorSourceTransport`'s job, one of three transport
 * adapters `MailTransportService` picks between.
 *
 * Reads Blast / BlastDelivery / CampaignTemplate schemas (member 01) via
 * `ObjectService`, consults `SegmentService` (member 02) for recipient
 * lists, and gates every send through `ComplianceService` (member 03).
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
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\BlastServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Marketing\BlastObjectStore;
use OCA\Pipelinq\Service\Marketing\BlastSendRun;
use OCA\Pipelinq\Service\Marketing\ListPage;
use OCA\Pipelinq\Service\Marketing\MailTransportService;
use OCA\Pipelinq\Service\Support\ConfiguredBlastDeliverySchemaSlug;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * BlastService — orchestrates a Blast send.
 *
 * Public entry points:
 * - `sendBlast()` — compliance-gate, queue BlastDeliveries, optional A/B split
 * - `dispatchBlastDeliveries()` — throttled dispatch via the resolved mailTransport
 * - `createAbVariant()` — create the variant-B Blast
 * - `updateBlastTotals()` — recount BlastDelivery statuses
 * - `transitionQueuedDeliveries()` — called by ComplianceService on consent
 *   withdrawal to flip queued rows to `unsubscribed-before-send`
 * - `listBlasts()` / `getBlastById()` / `createDraftBlast()` /
 *   `patchBlastName()` / `cancelBlast()` / `listDeliveriesForBlast()` —
 *   thin repository surface consumed by the REST controllers (member 06).
 *
 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Blast lifecycle plus the thin
 *  repository surface consumed by the REST controllers live together by design;
 *  splitting would only scatter the seam.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Aggregate complexity is driven
 *  by the number of lifecycle operations; each method stays individually simple.
 * @SuppressWarnings(PHPMD.TooManyMethods)           The send/dispatch/AB lifecycle
 *  plus the repository surface justify the method count; splitting adds no clarity.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The REST controllers consume a
 *  cohesive public repository surface on top of the lifecycle operations.
 */
class BlastService implements BlastServiceInterface {
	use PayloadToArray;
	use SavedPayloadId;
	use ConfiguredBlastDeliverySchemaSlug;

	/**
	 * The store that reads and writes the Blast objects, made on first use.
	 *
	 * @var BlastObjectStore|null
	 */
	private ?BlastObjectStore $objectStore = null;

	/**
	 * Default Blast schema slug used when no `blast_schema` app config
	 * value is set.
	 */
	private const DEFAULT_BLAST_SCHEMA_SLUG = 'blast';


	/**
	 * Default CampaignTemplate schema slug used when no
	 * `campaignTemplate_schema` app config value is set.
	 */
	private const DEFAULT_CAMPAIGN_TEMPLATE_SCHEMA_SLUG = 'campaignTemplate';

	/**
	 * Default dispatch batch size when no `blast.dispatch_batch_size`
	 * app config key is set. Member-04 design pins this at 50.
	 */
	private const DEFAULT_DISPATCH_BATCH_SIZE = 50;

	/**
	 * Status used to mark a queued BlastDelivery that was cut by
	 * ComplianceService before dispatch.
	 */
	private const STATUS_UNSUBSCRIBED_BEFORE_SEND = 'unsubscribed-before-send';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig Pipelinq app config.
	 * @param SegmentService $segmentService Segment evaluator.
	 * @param MailTransportService $mailTransportService Transport resolution + per-delivery dispatch.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private SegmentService $segmentService,
		private MailTransportService $mailTransportService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Send (queue) a Blast — the compliance-gated entry point.
	 *
	 * Loads the Blast, asserts its status is `draft`, calls
	 * `ComplianceService.checkSegmentCompliance()` for lawful-basis
	 * filtering, and (when compliant) queues one `BlastDelivery` per
	 * compliant recipient. The Blast then transitions from `draft` to
	 * `sending` so the background job (member 05) picks it up.
	 *
	 * When `abSplitPercent` is set on the parent Blast a child variant-B
	 * Blast is created via `createAbVariant()` and the segment is split
	 * deterministically with `hash(contactId) % 100 < abSplitPercent` →
	 * variant B. The same contact ALWAYS receives the same variant: the
	 * split function is pure of `contactId` and `abSplitPercent`.
	 *
	 * `$isDraft = true` performs a dry-run: the audience is sliced and
	 * compliance is checked but nothing is persisted and the Blast stays
	 * in `draft`. Returns the same summary shape so callers can preview.
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param bool $isDraft When true, do not persist deliveries or
	 *                      transition the Blast status.
	 *
	 * @return array<string, mixed> Send summary:
	 *                              `queued`, `skippedNoConsent`, `variantA`,
	 *                              `variantB`, `variantBlastId`, `status`.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   $isDraft selects the documented
	 *  dry-run preview mode; it is the method's defined contract, not a toggle to split.
	 */
	#[Override]
	public function sendBlast(string $blastId, bool $isDraft = false): array {
		$blast = $this->loadBlast(blastId: $blastId);
		$refusal = $this->sendRefusal(blast: $blast);
		if ($refusal !== null) {
			return $this->emptySummary(status: $refusal);
		}

		$channel = (string)($blast['channel'] ?? 'email');
		$run = new BlastSendRun(
			blastId: $blastId,
			channel: $channel,
			isDraft: $isDraft,
			audience: $this->resolveAudience(segmentId: (string)($blast['segmentId'] ?? ''), listId: (string)($blast['listId'] ?? ''), channel: $channel)
		);
		if ($isDraft === false) {
			$this->recordSkips(run: $run);
		}

		if ($run->audience['members'] === []) {
			return $this->noRecipientSummary(run: $run);
		}

		return $this->queueAudience(run: $run, abSplit: $this->extractAbSplitPercent(blast: $blast));
	}//end sendBlast()

	/**
	 * Slice the compliant audience over the A/B variants and queue it.
	 *
	 * A draft dry-run counts the whole sliced audience without persisting or
	 * creating a variant; a real send counts only the deliveries that were stored.
	 *
	 * @param BlastSendRun $run     The send, with its compliant audience.
	 * @param int|null     $abSplit Percentage routed to variant B, or null without a split.
	 *
	 * @return array<string, mixed> The send summary.
	 */
	private function queueAudience(BlastSendRun $run, ?int $abSplit): array {
		$variantBlastId = null;
		if ($abSplit !== null && $run->isDraft === false) {
			$variantBlastId = $this->createAbVariant(parentBlastId: $run->blastId, variantData: ['suffix' => '-B']);
		}

		$rows = $this->sliceMembersForAb(
			members: $run->audience['members'],
			abSplitPercent: $abSplit,
			parentBlastId: $run->blastId,
			variantBlastId: $variantBlastId
		);
		if ($run->isDraft === false) {
			$rows = $this->queueDeliveries(run: $run, rows: $rows);
			$this->markSending(blastId: $run->blastId, variantBlastId: $variantBlastId);
		}

		$status = $this->summaryStatusFor(isDraft: $run->isDraft);
		return $this->sendSummary(run: $run, outcome: ['rows' => $rows, 'variantBlastId' => $variantBlastId, 'status' => $status]);
	}//end queueAudience()

	/**
	 * Why a blast may not be sent, or null when it may.
	 *
	 * @param array<string, mixed>|null $blast The loaded blast, or null when absent.
	 *
	 * @return string|null `not-found`, `not-draft-<status>`, `no-audience` or null.
	 */
	private function sendRefusal(?array $blast): ?string {
		if ($blast === null) {
			return 'not-found';
		}

		$status = (string)($blast['status'] ?? 'draft');
		if ($status !== 'draft') {
			return 'not-draft-' . $status;
		}

		if ((string)($blast['segmentId'] ?? '') === '' && (string)($blast['listId'] ?? '') === '') {
			return 'no-audience';
		}

		return null;
	}//end sendRefusal()

	/**
	 * The summary when nobody in the audience may be sent to; the blast stays a draft.
	 *
	 * @param BlastSendRun $run The send.
	 *
	 * @return array<string, mixed> The send summary.
	 */
	private function noRecipientSummary(BlastSendRun $run): array {
		$this->logger->info(
			'BlastService.sendBlast: no compliant recipients — keeping draft',
			['blastId' => $run->blastId, 'channel' => $run->channel, 'missingCount' => $run->noConsent()]
		);

		return $this->sendSummary(run: $run, outcome: ['rows' => [], 'variantBlastId' => null, 'status' => 'skipped-no-consent']);
	}//end noRecipientSummary()

	/**
	 * Persist one queued delivery per sliced row; return the rows that were stored.
	 *
	 * @param BlastSendRun                     $run  The send.
	 * @param array<int, array<string, mixed>> $rows Rows from sliceMembersForAb().
	 *
	 * @return array<int, array<string, mixed>> The stored rows; a failed persist is skipped.
	 */
	private function queueDeliveries(BlastSendRun $run, array $rows): array {
		$stored = [];
		foreach ($rows as $row) {
			if ($this->persistQueuedDelivery(run: $run, row: $row) === true) {
				$stored[] = $row;
			}
		}

		return $stored;
	}//end queueDeliveries()

	/**
	 * Move the blast and its A/B variant to `sending` and recount their totals.
	 *
	 * @param string      $blastId        Blast UUID or slug.
	 * @param string|null $variantBlastId The variant-B blast, or null without a split.
	 *
	 * @return void
	 */
	private function markSending(string $blastId, ?string $variantBlastId): void {
		$this->updateBlastStatus(blastId: $blastId, newStatus: 'sending');
		if ($variantBlastId !== null) {
			$this->updateBlastStatus(blastId: $variantBlastId, newStatus: 'sending');
		}

		$this->updateBlastTotals(blastId: $blastId);
		if ($variantBlastId !== null) {
			$this->updateBlastTotals(blastId: $variantBlastId);
		}
	}//end markSending()

	/**
	 * The send summary: queued per variant, the skips, the variant blast and the status.
	 *
	 * @param BlastSendRun         $run     The send, with its skip counts.
	 * @param array<string, mixed> $outcome `rows` counted per variant, `variantBlastId` and `status`.
	 *
	 * @return array<string, mixed> The send summary.
	 */
	private function sendSummary(BlastSendRun $run, array $outcome): array {
		$variantB = count(array_filter($outcome['rows'], static fn (array $row): bool => $row['variant'] === 'B'));
		$variantA = (count($outcome['rows']) - $variantB);

		return [
			'queued' => ($variantA + $variantB),
			'skippedNoConsent' => $run->noConsent(),
			'skippedSuppressed' => $run->suppressed(),
			'variantA' => $variantA,
			'variantB' => $variantB,
			'variantBlastId' => $outcome['variantBlastId'],
			'status' => $outcome['status'],
		];
	}//end sendSummary()

	/**
	 * Return the summary `status` for a sendBlast call.
	 *
	 * @param bool $isDraft Whether the call was a dry-run preview.
	 *
	 * @return string Status label.
	 */
	private function summaryStatusFor(bool $isDraft): string {
		if ($isDraft === true) {
			return 'draft-preview';
		}

		return 'queued';
	}//end summaryStatusFor()

	/**
	 * Dispatch queued BlastDeliveries for a Blast through its resolved mail transport.
	 *
	 * Reads queued BlastDelivery rows for `$blastId`, batches them (default
	 * 50), and hands each one to {@see MailTransportService::sendOneDelivery()},
	 * which renders the CampaignTemplate, resolves the Blast's `mailTransport`
	 * (instance mail server, a Mail account, or an OpenConnector source) and
	 * sends through the matching adapter. Rate limit is resolved once per
	 * call via {@see MailTransportService::resolveRateLimit()} — for a
	 * `provider`-kind transport this reads the OpenConnector source's
	 * `rateLimitLimit`/`rateLimitWindow` fields (preferred over the caller's
	 * `$maxPerSecond` when smaller); for `instance`/`mailAccount` it is the
	 * caller's rate — and enforced by sleeping between batches.
	 *
	 * The transport is resolved ONCE per call (not per delivery) and reused
	 * for every delivery in the batch. Returns the count of deliveries
	 * successfully accepted. Pipelinq code never reads provider credentials
	 * and never constructs an SDK request directly — that is the resolved
	 * transport adapter's job.
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param int $maxPerSecond Caller-supplied rate ceiling.
	 *
	 * @return int Number of deliveries dispatched.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-blast/spec.md#requirement-send-via-openconnector-with-per-tenant-provider
	 */
	#[Override]
	public function dispatchBlastDeliveries(string $blastId, int $maxPerSecond = 100): int {
		$blast = $this->loadBlast(blastId: $blastId);
		if ($blast === null) {
			return 0;
		}

		$setup = $this->dispatchSetup(blast: $blast, blastId: $blastId);
		if ($setup === null) {
			return 0;
		}

		[$template, $transport] = $setup;
		return $this->sendQueuedDeliveries(blastId: $blastId, template: $template, transport: $transport, maxPerSecond: $maxPerSecond);
	}//end dispatchBlastDeliveries()

	/**
	 * The decorated template and resolved transport of a blast, or null when either is missing.
	 *
	 * @param array<string, mixed> $blast   The blast.
	 * @param string               $blastId Blast UUID or slug.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null
	 */
	private function dispatchSetup(array $blast, string $blastId): array|null {
		$template = $this->dispatchTemplate(blast: $blast, blastId: $blastId);
		if ($template === null) {
			return null;
		}

		$transport = $this->mailTransportService->resolveTransport(blast: $blast);
		if ($transport === null) {
			$this->logger->warning(
				'BlastService.dispatchBlastDeliveries: no mail transport resolved for blast',
				['blastId' => $blastId]
			);
			return null;
		}

		return [$template, $transport];
	}//end dispatchSetup()

	/**
	 * The blast's template with its campaign links decorated, or null when it is missing.
	 *
	 * @param array<string, mixed> $blast   The blast.
	 * @param string               $blastId Blast UUID or slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dispatchTemplate(array $blast, string $blastId): array|null {
		$template = $this->loadTemplate(templateId: (string)($blast['templateId'] ?? ''));
		if ($template === null) {
			$this->logger->warning(
				'BlastService.dispatchBlastDeliveries: template missing',
				['blastId' => $blastId, 'templateId' => ($blast['templateId'] ?? null)]
			);
			return null;
		}

		// Campaign parameters go on the template once per blast, BEFORE the
		// per-delivery render and the click-redirect wrap, so the redirect
		// target carries them (marketing-campaign-attribution).
		$template['bodyHtml'] = $this->decorateCampaignLinks(blast: $blast, template: $template);
		return $template;
	}//end dispatchTemplate()

	/**
	 * Send the queued deliveries of a blast in rate-limited batches and update its totals.
	 *
	 * @param string               $blastId      Blast UUID or slug.
	 * @param array<string, mixed> $template     The decorated template.
	 * @param array<string, mixed> $transport    The resolved mail transport.
	 * @param int                  $maxPerSecond Caller-supplied rate ceiling.
	 *
	 * @return int Number of deliveries dispatched.
	 */
	private function sendQueuedDeliveries(string $blastId, array $template, array $transport, int $maxPerSecond): int {
		$rateLimit = $this->mailTransportService->resolveRateLimit(transport: $transport, callerRate: $maxPerSecond);
		$batchSize = $this->resolveBatchSize();

		$queued = $this->loadQueuedDeliveries(blastId: $blastId);
		if ($queued === []) {
			return 0;
		}

		$dispatched = $this->sendBatches(batches: array_chunk($queued, $batchSize), template: $template, transport: $transport, rateLimit: $rateLimit);

		$this->updateBlastTotals(blastId: $blastId);

		return $dispatched;
	}//end sendQueuedDeliveries()

	/**
	 * Send every batch, sleeping between batches to keep within the rate limit.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $batches   The queued deliveries, chunked.
	 * @param array<string, mixed>                         $template  The decorated template.
	 * @param array<string, mixed>                         $transport The resolved mail transport.
	 * @param int                                          $rateLimit Deliveries per second.
	 *
	 * @return int Number of deliveries dispatched.
	 */
	private function sendBatches(array $batches, array $template, array $transport, int $rateLimit): int {
		$dispatched = 0;
		foreach ($batches as $batchIndex => $batch) {
			$start = microtime(true);
			$dispatched += $this->sendBatch(batch: $batch, template: $template, transport: $transport);

			// Enforce rate limit BETWEEN batches — wait until the configured
			// budget for this batch has elapsed.
			$remaining = $this->remainingBatchBudget(batch: $batch, rateLimit: $rateLimit, start: $start);
			if ($remaining > 0.0 && $batchIndex < (count($batches) - 1)) {
				$this->throttle(seconds: $remaining);
			}
		}//end foreach

		return $dispatched;
	}//end sendBatches()

	/**
	 * Send one batch of deliveries.
	 *
	 * @param array<int, array<string, mixed>> $batch     The deliveries.
	 * @param array<string, mixed>             $template  The decorated template.
	 * @param array<string, mixed>             $transport The resolved mail transport.
	 *
	 * @return int Number of deliveries accepted.
	 */
	private function sendBatch(array $batch, array $template, array $transport): int {
		$dispatched = 0;
		foreach ($batch as $delivery) {
			$result = $this->mailTransportService->sendOneDelivery(
				delivery: $delivery,
				template: $template,
				transport: $transport,
			);
			if ($result === false) {
				continue;
			}

			$dispatched++;
		}

		return $dispatched;
	}//end sendBatch()

	/**
	 * The seconds still left of a batch's rate budget.
	 *
	 * @param array<int, array<string, mixed>> $batch     The batch just sent.
	 * @param int                              $rateLimit Deliveries per second.
	 * @param float                            $start     When the batch started.
	 *
	 * @return float
	 */
	private function remainingBatchBudget(array $batch, int $rateLimit, float $start): float {
		$expectedDuration = ((float)count($batch) / (float)max($rateLimit, 1));
		$elapsed = (microtime(true) - $start);
		return ($expectedDuration - $elapsed);
	}//end remainingBatchBudget()

	/**
	 * Create a sibling variant-B Blast cloned from the parent.
	 *
	 * The child copies the parent's segmentId / templateId / channel and
	 * sets `abVariantOf = parentBlastId`. The name is suffixed (default
	 * ` (Variant B)`) so dashboards distinguish the pair at a glance.
	 * Callers may override `templateId` / `name` / suffix via
	 * `$variantData`.
	 *
	 * @param string $parentBlastId Parent Blast UUID or slug.
	 * @param array<string, mixed> $variantData Override fields:
	 *                                          `templateId`, `name`, `suffix`.
	 *
	 * @return string New Blast UUID/slug or empty on failure.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function createAbVariant(string $parentBlastId, array $variantData): string {
		$parent = $this->loadBlast(blastId: $parentBlastId);
		if ($parent === null) {
			return '';
		}

		$parent['uuid'] ??= $parentBlastId;

		$created = $this->objectStore()->save(
			payload: $this->abVariantPayload(parent: $parent, variantData: $variantData),
			schemaSlug: $this->getBlastSchemaSlug(),
		);
		if ($created === null) {
			return '';
		}

		return $this->extractId(payload: $created);
	}//end createAbVariant()

	/**
	 * The draft child blast of an A/B variant: the parent's audience and routing, its own name and template.
	 *
	 * @param array<string, mixed> $parent      The parent blast, with `uuid` set.
	 * @param array<string, mixed> $variantData The variant overrides (name, suffix, templateId).
	 *
	 * @return array<string, mixed>
	 */
	private function abVariantPayload(array $parent, array $variantData): array {
		return [
			'name' => $this->abVariantName(parent: $parent, variantData: $variantData),
			'segmentId' => (string)($parent['segmentId'] ?? ''),
			'templateId' => (string)($variantData['templateId'] ?? ($parent['templateId'] ?? '')),
			'channel' => (string)($parent['channel'] ?? 'email'),
			'status' => 'draft',
			'abVariantOf' => (string)($parent['@self']['uuid'] ?? $parent['uuid']),
			'connectorSourceId' => (string)($parent['connectorSourceId'] ?? ''),
			'transportId' => (string)($parent['transportId'] ?? ''),
			'totals' => $this->emptyTotals(),
			'createdBy' => (string)($parent['createdBy'] ?? ''),
			'createdAt' => $this->nowIso(),
		];
	}//end abVariantPayload()

	/**
	 * The variant's name: the override when given, else the parent's name plus the suffix.
	 *
	 * @param array<string, mixed> $parent      The parent blast.
	 * @param array<string, mixed> $variantData The variant overrides.
	 *
	 * @return string
	 */
	private function abVariantName(array $parent, array $variantData): string {
		$override = (string)($variantData['name'] ?? '');
		if ($override !== '') {
			return $override;
		}

		return ((string)($parent['name'] ?? 'Blast') . (string)($variantData['suffix'] ?? ' (Variant B)'));
	}//end abVariantName()

	/**
	 * Recount BlastDeliveries by status and overwrite the Blast `totals` map.
	 *
	 * Called from `sendBlast()` after queueing, from
	 * `dispatchBlastDeliveries()` after a batch run, and from the
	 * webhook ingest path (member 05). The map matches the schema:
	 * `{queued, sent, delivered, bounced, opened, clicked, unsubscribed, complained}`.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	#[Override]
	public function updateBlastTotals(string $blastId): void {
		$blast = $this->loadBlast(blastId: $blastId);
		if ($blast === null) {
			return;
		}

		$deliveries = $this->loadAllDeliveriesForBlast(blastId: $blastId);
		$totals = $this->countByStatus(deliveries: $deliveries);

		$this->objectStore()->save(
			payload: $this->blastWithTotals(blast: $blast, deliveries: $deliveries, totals: $totals),
			schemaSlug: $this->getBlastSchemaSlug(),
			id: $this->extractId(payload: $blast),
		);
	}//end updateBlastTotals()

	/**
	 * The blast with its totals set, and its status settled once sending is done.
	 *
	 * @param array<string, mixed> $blast      The stored blast.
	 * @param array                $deliveries Every delivery of the blast.
	 * @param array                $totals     The delivery counts per status.
	 *
	 * @return array<string, mixed> The payload to save.
	 */
	private function blastWithTotals(array $blast, array $deliveries, array $totals): array {
		$payload = $blast;
		$payload['totals'] = $totals;
		if (($blast['status'] ?? '') === 'sending') {
			$payload['status'] = $this->sendingOutcome(deliveries: $deliveries, totals: $totals);
		}

		return $payload;
	}//end blastWithTotals()

	/**
	 * Count a blast's deliveries per known status.
	 *
	 * @param array<int, array<string, mixed>> $deliveries The blast's deliveries.
	 *
	 * @return array<string, int> The count of each status; a status outside the map is not counted.
	 */
	private function countByStatus(array $deliveries): array {
		$totals = $this->emptyTotals();
		foreach ($deliveries as $delivery) {
			$status = (string)($delivery['status'] ?? '');
			if ($status === '' || isset($totals[$status]) === false) {
				continue;
			}

			$totals[$status]++;
		}

		return $totals;
	}//end countByStatus()

	/**
	 * Where a sending blast stands once its deliveries are counted.
	 *
	 * It keeps `sending` while a delivery is still queued (or none was made
	 * yet). When none is queued it is `sent` if any delivery went out, and
	 * `failed` when every one failed, so a finished mailing no longer reads as
	 * sending for ever.
	 *
	 * @param array<int, array<string, mixed>> $deliveries The blast's deliveries.
	 * @param array<string, int>               $totals     Their counts per status.
	 *
	 * @return string `sending`, `sent` or `failed`.
	 *
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	private function sendingOutcome(array $deliveries, array $totals): string {
		if ($deliveries === [] || $totals['queued'] > 0) {
			return 'sending';
		}

		$outcome = 'failed';
		foreach ($deliveries as $delivery) {
			if ((string)($delivery['status'] ?? '') !== 'failed') {
				$outcome = 'sent';
				break;
			}
		}

		return $outcome;
	}//end sendingOutcome()

	/**
	 * Transition every queued BlastDelivery for one contact on one Blast.
	 *
	 * Wired by `ComplianceService.recordConsentWithdrawal()` (member 03):
	 * when a contact unsubscribes mid-send, every still-queued row for
	 * them on the source Blast flips to `unsubscribed-before-send`. The
	 * row STAYS — we keep audit history, we just stop the provider call.
	 *
	 * @param string $contactId Contact UUID or slug.
	 * @param string $blastId Source Blast UUID or slug.
	 * @param string $newStatus Target status (default
	 *                          `unsubscribed-before-send`).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function transitionQueuedDeliveries(string $contactId, string $blastId, string $newStatus = self::STATUS_UNSUBSCRIBED_BEFORE_SEND): void {
		$deliveries = $this->loadQueuedDeliveriesForContact(blastId: $blastId, contactId: $contactId);
		foreach ($deliveries as $delivery) {
			$payload = $delivery;
			$payload['status'] = $newStatus;
			$payload['unsubscribedAt'] = $this->nowIso();
			$this->objectStore()->save(
				payload: $payload,
				schemaSlug: $this->getBlastDeliverySchemaSlug(),
				id: $this->extractId(payload: $delivery),
			);
		}

		if ($deliveries !== []) {
			$this->updateBlastTotals(blastId: $blastId);
		}
	}//end transitionQueuedDeliveries()

	/**
	 * List Blasts with optional status filter and pagination envelope.
	 *
	 * The list scope is the Pipelinq register's `blast` schema — never the
	 * raw object table — so OpenRegister enforces the Pipelinq RBAC profile
	 * (per-schema group restrictions). The envelope shape `{data,
	 * pagination}` is the one the marketing Vue views (member 07) consume.
	 *
	 * @param string|null $status Optional `status` filter
	 *                            (`draft|scheduled|sending|sent|paused|failed|cancelled`).
	 * @param int $page 1-based page number (clamped to >= 1).
	 * @param int $limit Page size (clamped 1..100).
	 *
	 * @return array{data: array<int, array<string, mixed>>, pagination: array{page: int, limit: int, total: int, pages: int}}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListPage::clamped() is the value object's named constructor.
	 */
	#[Override]
	public function listBlasts(?string $status, int $page, int $limit): array {
		$window = ListPage::clamped(page: $page, limit: $limit);
		$filters = [];
		if ($status !== null && $status !== '') {
			$filters['status'] = $status;
		}

		$schemaSlug = $this->getBlastSchemaSlug();
		$total = $this->countObjects(schemaSlug: $schemaSlug, filters: $filters);
		// NEWEST FIRST, because every caller of this list says "recent" and none
		// of them got it. `findAll()` returns insertion order when no sort is
		// given, so a page of 50 was the fifty OLDEST blasts: on any instance
		// past its first fifty sends, the performance dashboard showed the ones
		// nobody is asking about and the send from an hour ago was unreachable.
		// It reads as an empty Attribution tab rather than as a missing row.
		$selection = ['schemaSlug' => $schemaSlug, 'filters' => $filters];
		$newest    = $this->loadNewestObjects(selection: $selection, page: $window);
		return $window->envelope(data: $newest, total: $total);
	}//end listBlasts()

	/**
	 * Public accessor returning one Blast or null.
	 *
	 * Thin wrapper around the private `loadBlast()` helper so the REST
	 * controller (member 06) can fetch one Blast without re-implementing
	 * the schema-slug resolution.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return array<string, mixed>|null Blast payload or null.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 */
	#[Override]
	public function getBlastById(string $blastId): ?array {
		if ($blastId === '') {
			return null;
		}

		return $this->loadBlast(blastId: $blastId);
	}//end getBlastById()

	/**
	 * Create a new Blast in `draft` status with server-set `createdBy`.
	 *
	 * Validates that the referenced Segment, CampaignTemplate and (when
	 * supplied) connector source identifiers are non-empty strings — the
	 * REST controller never trusts any `createdBy` value supplied in the
	 * request body (ADR-005). Returns either `{blast: array}` on success
	 * or `{error: string}` on invalid input so the controller can map
	 * each branch to an HTTP status.
	 *
	 * @param array<string, mixed> $payload Inbound payload.
	 * @param string $createdByUid Authenticated user id.
	 *
	 * @return array{blast?: array<string, mixed>, error?: string}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 */
	#[Override]
	public function createDraftBlast(array $payload, string $createdByUid): array {
		$error = $this->validateDraftBlastPayload(payload: $payload);
		if ($error !== null) {
			return ['error' => $error];
		}

		$object = $this->draftBlastObject(payload: $payload, createdByUid: $createdByUid);
		if (isset($payload['scheduledFor']) === true && is_string($payload['scheduledFor']) === true) {
			$object['scheduledFor'] = $payload['scheduledFor'];
		}

		$saved = $this->objectStore()->save(payload: $object, schemaSlug: $this->getBlastSchemaSlug());
		if ($saved === null) {
			return ['error' => 'Could not create blast'];
		}

		return ['blast' => $saved];
	}//end createDraftBlast()

	/**
	 * A new draft blast from a validated payload.
	 *
	 * @param array<string, mixed> $payload      The validated payload.
	 * @param string               $createdByUid The creating user.
	 *
	 * @return array<string, mixed>
	 */
	private function draftBlastObject(array $payload, string $createdByUid): array {
		$now = $this->nowIso();

		return [
			'name' => (string)$payload['name'],
			...$this->draftBlastRouting(payload: $payload),
			'status' => 'draft',
			'totals' => $this->emptyTotals(),
			'createdBy' => $createdByUid,
			'createdAt' => $now,
			'updatedAt' => $now,
		];
	}//end draftBlastObject()

	/**
	 * Audience, template and transport of a new draft blast.
	 *
	 * @param array<string, mixed> $payload The validated payload.
	 *
	 * @return array<string, string>
	 */
	private function draftBlastRouting(array $payload): array {
		return [
			'segmentId' => (string)($payload['segmentId'] ?? ''),
			'listId' => (string)($payload['listId'] ?? ''),
			'templateId' => (string)$payload['templateId'],
			'channel' => (string)$payload['channel'],
			'connectorSourceId' => (string)($payload['connectorSourceId'] ?? ''),
			'transportId' => (string)($payload['transportId'] ?? ''),
		];
	}//end draftBlastRouting()

	/**
	 * Validate the inbound payload for createDraftBlast.
	 *
	 * @param array<string, mixed> $payload Inbound payload.
	 *
	 * @return string|null Error message or null when valid.
	 */
	private function validateDraftBlastPayload(array $payload): ?string {
		$name = (string)($payload['name'] ?? '');
		if (trim($name) === '') {
			return 'Invalid name';
		}

		$audienceError = $this->validateAudience(payload: $payload);
		if ($audienceError !== null) {
			return $audienceError;
		}

		$templateId = (string)($payload['templateId'] ?? '');
		if (trim($templateId) === '' || $this->loadTemplate(templateId: $templateId) === null) {
			return 'Invalid template';
		}

		$channel = strtolower((string)($payload['channel'] ?? ''));
		if (in_array($channel, ['email', 'sms'], true) === false) {
			return 'Invalid channel';
		}

		return null;
	}//end validateDraftBlastPayload()

	/**
	 * Validate the audience half of a draft-blast payload.
	 *
	 * A blast names exactly one audience. Naming both would leave the send
	 * path to pick, and whichever it picked would surprise the marketer who
	 * named the other one; naming neither is the `no-audience` refusal
	 * `sendBlast()` would otherwise reach much later, with a draft already
	 * stored.
	 *
	 * @param array<string, mixed> $payload Inbound payload.
	 *
	 * @return string|null Error message, or null when the audience is usable.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-blast-may-target-a-mailing-list
	 */
	private function validateAudience(array $payload): ?string {
		$segmentId = trim((string)($payload['segmentId'] ?? ''));
		$listId = trim((string)($payload['listId'] ?? ''));

		if ($segmentId !== '' && $listId !== '') {
			return 'Choose either a segment or a mailing list, not both';
		}

		if ($segmentId === '' && $listId === '') {
			return 'Choose a segment or a mailing list';
		}

		return $this->audienceExistsRefusal(segmentId: $segmentId, listId: $listId);
	}//end validateAudience()

	/**
	 * The refusal when the one named audience (a mailing list, else a segment) does not exist, or null.
	 *
	 * @param string $segmentId The trimmed segment id, '' when a list is named.
	 * @param string $listId    The trimmed mailing list id, '' when a segment is named.
	 *
	 * @return string|null Error message, or null when the audience exists.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-blast-may-target-a-mailing-list
	 */
	private function audienceExistsRefusal(string $segmentId, string $listId): ?string {
		if ($listId !== '') {
			if ($this->loadOne(id: $listId, schemaSlug: $this->getMailingListSchemaSlug()) === null) {
				return 'Invalid mailing list';
			}

			return null;
		}

		if ($this->loadOne(id: $segmentId, schemaSlug: $this->segmentService->getSegmentSchemaSlugPublic()) === null) {
			return 'Invalid segment';
		}

		return null;
	}//end audienceExistsRefusal()

	/**
	 * Resolve the MailingList schema slug from app config.
	 *
	 * @return string Schema slug.
	 */
	private function getMailingListSchemaSlug(): string {
		$slug = $this->configuredAppValue(key: 'mailing_list_schema', default: '');
		if ($slug !== '') {
			return $slug;
		}

		return 'mailingList';
	}//end getMailingListSchemaSlug()

	/**
	 * Patch the editable Blast fields. Only `name` is editable post-create.
	 *
	 * Re-derives `updatedAt`; ignores any client-supplied `createdBy` or
	 * status to preserve the server-authoritative lifecycle (ADR-005).
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param string $name New name (validated non-empty).
	 *
	 * @return array<string, mixed>|null Saved Blast or null on failure.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 */
	#[Override]
	public function patchBlastName(string $blastId, string $name): ?array {
		if (trim($name) === '') {
			return null;
		}

		$blast = $this->loadBlast(blastId: $blastId);
		if ($blast === null) {
			return null;
		}

		$payload = $blast;
		$payload['name'] = $name;
		$payload['updatedAt'] = $this->nowIso();
		return $this->objectStore()->save(
			payload: $payload,
			schemaSlug: $this->getBlastSchemaSlug(),
			id: $this->extractId(payload: $blast),
		);
	}//end patchBlastName()

	/**
	 * Cancel a Blast: transition status → `cancelled` and flip every
	 * queued BlastDelivery row to `unsubscribed-before-send`.
	 *
	 * Idempotent: a Blast already in a terminal status (`sent`, `failed`,
	 * `cancelled`) is returned unchanged with a no-op summary so retries
	 * are safe. Member-05 background jobs will skip cancelled blasts on
	 * the next tick.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return array{status: string, cancelledDeliveries: int} Summary.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 */
	#[Override]
	public function cancelBlast(string $blastId): array {
		$blast = $this->loadBlast(blastId: $blastId);
		if ($blast === null) {
			return ['status' => 'not-found', 'cancelledDeliveries' => 0];
		}

		$current = (string)($blast['status'] ?? 'draft');
		if (in_array($current, ['sent', 'failed', 'cancelled'], true) === true) {
			return ['status' => 'noop-' . $current, 'cancelledDeliveries' => 0];
		}

		$queued = $this->loadQueuedDeliveries(blastId: $blastId);
		foreach ($queued as $delivery) {
			$row = $delivery;
			$row['status'] = self::STATUS_UNSUBSCRIBED_BEFORE_SEND;
			$row['unsubscribedAt'] = $this->nowIso();
			$this->objectStore()->save(
				payload: $row,
				schemaSlug: $this->getBlastDeliverySchemaSlug(),
				id: $this->extractId(payload: $delivery),
			);
		}

		$this->updateBlastStatus(blastId: $blastId, newStatus: 'cancelled');
		$this->updateBlastTotals(blastId: $blastId);
		return ['status' => 'cancelled', 'cancelledDeliveries' => count($queued)];
	}//end cancelBlast()

	/**
	 * List BlastDelivery rows for a Blast with pagination.
	 *
	 * Scoped to the supplied blast id so callers cannot pull the entire
	 * BlastDelivery table by passing an empty/wildcard id (IDOR
	 * prevention).
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param int $page 1-based page (clamped).
	 * @param int $limit Page size (clamped 1..100).
	 *
	 * @return array{data: array<int, array<string, mixed>>, pagination: array{page: int, limit: int, total: int, pages: int}}
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListPage::clamped() is the value object's named constructor.
	 */
	#[Override]
	public function listDeliveriesForBlast(string $blastId, int $page, int $limit): array {
		$window = ListPage::clamped(page: $page, limit: $limit);
		if ($blastId === '') {
			return $window->envelope(data: [], total: 0);
		}

		$filters = ['blastId' => $blastId];
		$total = $this->countDeliveries(filters: $filters);
		return $window->envelope(data: $this->loadDeliveries(filters: $filters, page: $window), total: $total);
	}//end listDeliveriesForBlast()

	/**
	 * Load one page of a schema's objects, newest first.
	 *
	 * @param array{schemaSlug: string, filters: array<string, mixed>} $selection The schema and its field filters.
	 * @param ListPage                                                 $page      The page asked for.
	 *
	 * @return array<int, array<string, mixed>> The rows, or none when OpenRegister is unavailable or the query fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-06-rest-controllers/tasks.md#blastcontroller-task-2.6-of-giant
	 */
	private function loadNewestObjects(array $selection, ListPage $page): array {
		$target = $this->objectTarget(schemaSlug: $selection['schemaSlug']);
		if ($target === null) {
			return [];
		}

		[$register, $objectService] = $target;
		$config = $page->newestFirst(filters: array_merge(['register' => $register, 'schema' => $selection['schemaSlug']], $selection['filters']));
		return $this->objectStore()->findRows(
			objectService: $objectService,
			config: $config,
			failure: 'BlastService.loadObjects: findAll failed',
			logContext: ['schema' => $selection['schemaSlug']]
		);
	}//end loadNewestObjects()

	/**
	 * Count objects of a schema matching the given filters via OpenRegister.
	 *
	 * Pushes the COUNT down into the OR query engine so paginated list
	 * endpoints can report a total without fetching every matching row.
	 *
	 * @param string $schemaSlug The schema slug.
	 * @param array<string, mixed> $filters Field filter map.
	 *
	 * @return int The matching row count, or 0 when OR is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-query-pushdown-batch-1/tasks.md#task-5
	 */
	private function countObjects(string $schemaSlug, array $filters): int {
		$target = $this->objectTarget(schemaSlug: $schemaSlug);
		if ($target === null) {
			return 0;
		}

		[$register, $objectService] = $target;
		try {
			return $objectService->count(
				config: [
					'filters' => array_merge(['register' => $register, 'schema' => $schemaSlug], $filters),
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastService.countObjects: count failed',
				['schema' => $schemaSlug, 'exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end countObjects()

	/**
	 * Slice the recipient list into A/B variants deterministically.
	 *
	 * The slicer is exposed as a separate method so member-09 tests can
	 * verify same-input → same-output across runs without instantiating
	 * the full send pipeline.
	 *
	 * @param array<int, array<string, string>> $members Recipient rows.
	 * @param int|null $abSplitPercent A/B percent (0-100).
	 * @param string $parentBlastId Parent Blast id.
	 * @param string|null $variantBlastId Variant B Blast id.
	 *
	 * @return array<int, array{member: array<string, string>, variant: string, blastId: string}>
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function sliceMembersForAb(array $members, ?int $abSplitPercent, string $parentBlastId, ?string $variantBlastId): array {
		$sliced = [];
		foreach ($members as $member) {
			$contactId = (string)($member['contactId'] ?? '');
			if ($contactId === '') {
				continue;
			}

			$variant = $this->variantFor(contactId: $contactId, abSplitPercent: $abSplitPercent);
			$targetId = $parentBlastId;
			if ($variant === 'B' && $variantBlastId !== null && $variantBlastId !== '') {
				$targetId = $variantBlastId;
			}

			$sliced[] = [
				'member' => $member,
				'variant' => $variant,
				'blastId' => $targetId,
			];
		}

		return $sliced;
	}//end sliceMembersForAb()

	/**
	 * Resolve the audience a Blast names, whether that is a Segment or a
	 * mailing list.
	 *
	 * A Segment is a saved query over people the tenant already holds, so
	 * its members are gated by the channel-wide ConsentRecord. A mailing
	 * list is something a person joined, so its members are the confirmed
	 * subscriptions whose LIST consent stands. Both are evaluated at send
	 * time and both come back in the same shape, so nothing downstream
	 * branches on where the recipients came from.
	 *
	 * @param string $segmentId Segment UUID or slug, empty when a list is named.
	 * @param string $listId MailingList UUID or slug, empty when a segment is named.
	 * @param string $channel Channel ("email" / "sms").
	 *
	 * @return array{members: array<int, array<string, mixed>>, missingConsent: array<int, string>, suppressed: array<int, string>}
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-blast-may-target-a-mailing-list
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	protected function resolveAudience(string $segmentId, string $listId, string $channel): array {
		if ($listId !== '') {
			return $this->resolveListAudience(listId: $listId);
		}

		return $this->resolveSegmentAudience(segmentId: $segmentId, channel: $channel);
	}//end resolveAudience()

	/**
	 * The members of a Segment that may receive this send on the channel.
	 *
	 * @param string $segmentId Segment UUID or slug.
	 * @param string $channel   Channel ("email" / "sms").
	 *
	 * @return array{members: array<int, array<string, mixed>>, missingConsent: array<int, string>, suppressed: array<int, string>}
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	private function resolveSegmentAudience(string $segmentId, string $channel): array {
		$complianceResult = $this->checkSegmentCompliance(segmentId: $segmentId, channel: $channel);
		// A suppressed contact is dropped from the audience just as firmly
		// as one without consent, and is counted separately so the send
		// summary can say "skipped because they owe us money" rather than
		// reporting a lawful basis that is actually there.
		$excluded = array_flip(array_merge($complianceResult['missingConsent'], $complianceResult['suppressed']));
		// Integriq's link for each member, so a segment send carries one too
		// (opt-out-before-send REQ-CII-004). Empty before the cutover.
		$links = ($complianceResult['unsubscribe'] ?? []);

		$members = [];
		foreach ($this->segmentService->getMembersForBlast(segmentId: $segmentId) as $member) {
			$contactId = (string)($member['contactId'] ?? '');
			if ($contactId === '' || isset($excluded[$contactId]) === true) {
				continue;
			}

			$members[] = $this->withUnsubscribeLink(member: $member, link: (string)($links[$contactId] ?? ''));
		}

		return ['members' => $members, 'missingConsent' => $complianceResult['missingConsent'], 'suppressed' => $complianceResult['suppressed']];
	}//end resolveSegmentAudience()

	/**
	 * A segment member with Integriq's unsubscribe link when it carries none of its own.
	 *
	 * @param array<string, mixed> $member The segment member.
	 * @param string               $link   Integriq's link for this member, empty when there is none.
	 *
	 * @return array<string, mixed> The member, with the link filled in when it was missing.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#requirement-a-blast-may-target-a-mailing-list
	 */
	private function withUnsubscribeLink(array $member, string $link): array {
		if ((string)($member['unsubscribeUrl'] ?? '') === '' && $link !== '') {
			$member['unsubscribeUrl'] = $link;
		}

		return $member;
	}//end withUnsubscribeLink()

	/**
	 * The recipients a send to this audience would queue now.
	 *
	 * Runs `resolveAudience()`, the gate the send runs, and keeps only its
	 * members: nothing is queued or written.
	 *
	 * @param string $segmentId Segment UUID or slug, empty when a list is named.
	 * @param string $listId    MailingList UUID or slug, empty when a segment is named.
	 * @param string $channel   Channel ("email" / "sms").
	 *
	 * @return array<int, array<string, mixed>> The recipient rows.
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-002
	 */
	#[Override]
	public function audienceRecipients(string $segmentId, string $listId, string $channel): array {
		if ($segmentId === '' && $listId === '') {
			return [];
		}

		return $this->resolveAudience(segmentId: $segmentId, listId: $listId, channel: $channel)['members'];
	}//end audienceRecipients()

	/**
	 * Resolve a mailing list's audience through SubscriptionQueryService.
	 *
	 * Fails closed when that service cannot be resolved: an empty
	 * audience leaves the Blast in draft, which is the same outcome the
	 * segment path already produces when compliance is unavailable.
	 *
	 * `missingConsent` carries every membership that was NOT queued, so the
	 * send summary's `skippedNoConsent` counts a pending or unsubscribed
	 * member exactly as it counts a contact without a ConsentRecord.
	 *
	 * @param string $listId MailingList UUID or slug.
	 *
	 * @return array{members: array<int, array<string, mixed>>, missingConsent: array<int, string>, suppressed: array<int, string>}
	 *
	 * @spec openspec/specs/marketing-lists/spec.md#requirement-a-pending-subscription-never-receives-a-blast
	 */
	protected function resolveListAudience(string $listId): array {
		$audience = $this->fetchListAudience(listId: $listId);
		if (is_array($audience) === false) {
			return ['members' => [], 'missingConsent' => [], 'suppressed' => []];
		}

		$members = $this->listAudienceMembers(rows: ($audience['members'] ?? []));
		$skipped = $this->listAudienceSkipped(contactIds: ($audience['skipped'] ?? []));

		return ['members' => $members, 'missingConsent' => $skipped, 'suppressed' => []];
	}//end resolveListAudience()

	/**
	 * Ask SubscriptionQueryService for a list's audience; null when it cannot be asked.
	 *
	 * @param string $listId MailingList UUID or slug.
	 *
	 * @return mixed The service's answer, or null.
	 */
	private function fetchListAudience(string $listId): mixed {
		$service = $this->subscriptionQueryService(listId: $listId);
		if ($service === null) {
			return null;
		}

		try {
			$audience = $service->getBlastAudienceForList($listId);
		} catch (Throwable $e) {
			$this->logger->warning('BlastService.resolveListAudience: call failed — failing closed', ['listId' => $listId, 'exception' => $e->getMessage()]);
			return null;
		}

		return $audience;
	}//end fetchListAudience()

	/**
	 * Resolve SubscriptionQueryService, logging when it is unavailable.
	 *
	 * @param string $listId MailingList UUID or slug.
	 *
	 * @return mixed The service, or null.
	 */
	private function subscriptionQueryService(string $listId): mixed {
		try {
			return $this->container->get('OCA\\Pipelinq\\Service\\Marketing\\SubscriptionQueryService');
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastService.resolveListAudience: SubscriptionQueryService unavailable — failing closed',
				['listId' => $listId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end subscriptionQueryService()

	/**
	 * The queueable members of a list audience.
	 *
	 * @param mixed $rows The audience's `members`.
	 *
	 * @return array<int, array{contactId: string, email: string, unsubscribeUrl: string}>
	 */
	private function listAudienceMembers(mixed $rows): array {
		$members = [];
		foreach ($rows as $row) {
			if (is_array($row) === false) {
				continue;
			}

			$members[] = [
				'contactId' => (string)($row['contactId'] ?? ''),
				'email' => (string)($row['email'] ?? ''),
				'unsubscribeUrl' => (string)($row['unsubscribeUrl'] ?? ''),
			];
		}

		return $members;
	}//end listAudienceMembers()

	/**
	 * The contact ids a list audience did not queue.
	 *
	 * @param mixed $contactIds The audience's `skipped`.
	 *
	 * @return array<int, string>
	 */
	private function listAudienceSkipped(mixed $contactIds): array {
		$skipped = [];
		foreach ($contactIds as $contactId) {
			if (is_scalar($contactId) === true) {
				$skipped[] = (string)$contactId;
			}
		}

		return $skipped;
	}//end listAudienceSkipped()

	/**
	 * Wrap the ComplianceService call so this service compiles before
	 * member 03 lands. When ComplianceService is unavailable in the
	 * container we fail closed: every member is treated as missing
	 * consent so nothing is sent.
	 *
	 * @param string $segmentId Segment UUID or slug.
	 * @param string $channel Channel ("email" / "sms").
	 *
	 * @return array<string, mixed> `{compliant, missingConsent[], missingCount, suppressed[]}`.
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#requirement-blast-cannot-send-without-lawful-basis
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	protected function checkSegmentCompliance(string $segmentId, string $channel): array {
		try {
			$service = $this->container->get('OCA\\Pipelinq\\Service\\ComplianceService');
		} catch (Throwable $e) {
			return $this->complianceUnavailable(segmentId: $segmentId, e: $e);
		}

		$result = $this->callComplianceService(service: $service, segmentId: $segmentId, channel: $channel);
		if ($result === null) {
			return ['compliant' => false, 'missingConsent' => [], 'missingCount' => 0, 'suppressed' => []];
		}

		return $this->complianceAnswer(result: $result);
	}//end checkSegmentCompliance()

	/**
	 * Fail closed without ComplianceService: every segment member counts as missing consent.
	 *
	 * @param string    $segmentId Segment UUID or slug.
	 * @param Throwable $e         Why the service could not be resolved.
	 *
	 * @return array<string, mixed>
	 */
	private function complianceUnavailable(string $segmentId, Throwable $e): array {
		$this->logger->info(
			'BlastService.checkSegmentCompliance: ComplianceService unavailable',
			['exception' => $e->getMessage()]
		);
		$members = $this->segmentService->getMembersForBlast(segmentId: $segmentId);
		$missingConsent = $this->memberContactIds(members: $members);

		return [
			'compliant' => false,
			'missingConsent' => $missingConsent,
			'missingCount' => count($missingConsent),
			'suppressed' => [],
		];
	}//end complianceUnavailable()

	/**
	 * The non-empty contact ids of segment members.
	 *
	 * @param iterable<array<string, mixed>> $members The segment members.
	 *
	 * @return array<int, string>
	 */
	private function memberContactIds(iterable $members): array {
		$missingConsent = [];
		foreach ($members as $member) {
			$contactId = (string)($member['contactId'] ?? '');
			if ($contactId !== '') {
				$missingConsent[] = $contactId;
			}
		}

		return $missingConsent;
	}//end memberContactIds()

	/**
	 * Run ComplianceService's segment check, or null to fail closed.
	 *
	 * @param mixed  $service   ComplianceService.
	 * @param string $segmentId Segment UUID or slug.
	 * @param string $channel   Channel ("email" / "sms").
	 *
	 * @return array<string, mixed>|null
	 */
	private function callComplianceService(mixed $service, string $segmentId, string $channel): array|null {
		try {
			$result = $service->checkSegmentCompliance($segmentId, $channel);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastService.checkSegmentCompliance: call failed — failing closed',
				['segmentId' => $segmentId, 'channel' => $channel, 'exception' => $e->getMessage()]
			);
			return null;
		}

		if (is_array($result) === false) {
			return null;
		}

		return $result;
	}//end callComplianceService()

	/**
	 * Shape ComplianceService's answer.
	 *
	 * @param array<string, mixed> $result The service's answer.
	 *
	 * @return array<string, mixed> `{compliant, missingConsent[], missingCount, suppressed[], unsubscribe}`.
	 */
	private function complianceAnswer(array $result): array {
		$missingScalars = $this->contactIdsOf(value: ($result['missingConsent'] ?? []));
		$suppressedScalars = $this->contactIdsOf(value: ($result['suppressed'] ?? []));
		$links = $this->unsubscribeLinks(links: (array)($result['unsubscribe'] ?? []));

		return [
			'compliant' => (bool)($result['compliant'] ?? false),
			'missingConsent' => $missingScalars,
			'missingCount' => (int)($result['missingCount'] ?? count($missingScalars)),
			'suppressed' => $suppressedScalars,
			'unsubscribe' => $links,
		];
	}//end complianceAnswer()

	/**
	 * The non-empty unsubscribe links, keyed by contact id.
	 *
	 * @param array<mixed, mixed> $links The service's `unsubscribe` map.
	 *
	 * @return array<string, string>
	 */
	private function unsubscribeLinks(array $links): array {
		$out = [];
		foreach ($links as $contactId => $url) {
			if (is_string($url) === true && $url !== '') {
				$out[(string)$contactId] = $url;
			}
		}

		return $out;
	}//end unsubscribeLinks()

	/**
	 * Reduce whatever the compliance gate returned to a list of contact ids.
	 *
	 * @param mixed $value The raw list.
	 *
	 * @return array<int, string> The ids.
	 *
	 * @spec openspec/specs/marketing-integrated-campaigns/spec.md#requirement-a-promotional-send-skips-a-customer-in-dunning
	 */
	private function contactIdsOf(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$ids = [];
		foreach ($value as $id) {
			if (is_scalar($id) === true) {
				$ids[] = (string)$id;
			}
		}

		return $ids;
	}//end contactIdsOf()

	/**
	 * Deterministic A/B assignment from contactId.
	 *
	 * Uses `crc32` (cheap, deterministic) modulo 100 against the split.
	 * Returns "B" when the result is strictly below `abSplitPercent`,
	 * otherwise "A". `null` / out-of-range `abSplitPercent` collapses to
	 * "A" (single-variant blast).
	 *
	 * @param string $contactId Contact id.
	 * @param int|null $abSplitPercent Split (0-100).
	 *
	 * @return string "A" or "B".
	 *
	 * @spec openspec/changes/archive/2026-06-14-marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
	 */
	public function variantFor(string $contactId, ?int $abSplitPercent): string {
		if ($abSplitPercent === null || $abSplitPercent <= 0 || $abSplitPercent > 100) {
			return 'A';
		}

		$bucket = (crc32($contactId) % 100);
		if ($bucket < $abSplitPercent) {
			return 'B';
		}

		return 'A';
	}//end variantFor()

	/**
	 * Persist a queued BlastDelivery row.
	 *
	 * @param BlastSendRun         $run The send, for its channel.
	 * @param array<string, mixed> $row A row from sliceMembersForAb(): target `blastId` and `member`.
	 *
	 * @return bool True when the row was persisted.
	 */
	private function persistQueuedDelivery(BlastSendRun $run, array $row): bool {
		$member = $row['member'];
		$payload = [
			'blastId' => $row['blastId'],
			'contactId' => (string)($member['contactId'] ?? ''),
			'email' => (string)($member['email'] ?? ''),
			'status' => 'queued',
		];
		$unsubscribeUrl = (string)($member['unsubscribeUrl'] ?? '');
		if ($unsubscribeUrl !== '') {
			$payload['unsubscribeUrl'] = $unsubscribeUrl;
		}

		if ($run->channel === 'sms') {
			$payload['phone'] = (string)($member['phone'] ?? '');
		}

		$created = $this->objectStore()->save(
			payload: $payload,
			schemaSlug: $this->getBlastDeliverySchemaSlug(),
		);
		return ($created !== null);
	}//end persistQueuedDelivery()

	/**
	 * Append `utm_*` campaign parameters to the template body's links via
	 * {@see CampaignLinkDecorator::decorate()}.
	 *
	 * The blast's campaign is loaded first, so a blast that belongs to one
	 * carries the campaign's source, medium and campaign value instead of
	 * the per-blast defaults. A blast that belongs to none is decorated
	 * exactly as before.
	 *
	 * Resolved lazily through the container like the tracking service, so
	 * an install whose container cannot build the decorator (or a test
	 * that never registered it) sends the body as authored. Fails soft:
	 * a decorator fault never blocks a send.
	 *
	 * @param array<string, mixed> $blast The blast row.
	 * @param array<string, mixed> $template The template row; its `bodyHtml` is decorated.
	 *
	 * @return string The decorated HTML, or the original on failure.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-tracked-link-is-minted-from-the-campaign-when-there-is-one
	 */
	private function decorateCampaignLinks(array $blast, array $template): string {
		$html = (string)($template['bodyHtml'] ?? '');
		if ($html === '') {
			return $html;
		}

		try {
			return $this->decorateWithCampaign(blast: $blast, template: $template);
		} catch (Throwable $e) {
			$this->logger->info(
				'BlastService.decorateCampaignLinks: decorator unavailable or failed, sending links as authored',
				['exception' => $e->getMessage()]
			);
			return $html;
		}
	}//end decorateCampaignLinks()

	/**
	 * Decorate the template body's links with the blast's campaign through
	 * the container's CampaignLinkDecorator.
	 *
	 * @param array<string, mixed> $blast    The blast row.
	 * @param array<string, mixed> $template The template row; its `bodyHtml` is decorated.
	 *
	 * @return string The decorated HTML.
	 */
	private function decorateWithCampaign(array $blast, array $template): string {
		$decorator = $this->container->get('OCA\\Pipelinq\\Service\\CampaignLinkDecorator');
		return $decorator->decorate(
			html: (string)($template['bodyHtml'] ?? ''),
			blast: $blast,
			template: $template,
			campaign: $this->campaignForBlast(blast: $blast),
		);
	}//end decorateWithCampaign()

	/**
	 * The campaign a blast belongs to, or an empty array.
	 *
	 * Lazy and fail-soft for the same reason as the decorator itself: a
	 * campaign that cannot be read must cost the blast its campaign
	 * parameters, never its send.
	 *
	 * @param array<string, mixed> $blast The blast row.
	 *
	 * @return array<string, mixed> The campaign, or an empty array.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-tracked-link-is-minted-from-the-campaign-when-there-is-one
	 */
	private function campaignForBlast(array $blast): array {
		if (trim((string)($blast['campaignId'] ?? '')) === '') {
			return [];
		}

		try {
			$campaigns = $this->container->get('OCA\\Pipelinq\\Service\\CampaignService');
			return $campaigns->forBlast(blast: $blast);
		} catch (Throwable $e) {
			$this->logger->info(
				'BlastService.campaignForBlast: campaign unavailable, using the per-blast parameters',
				['exception' => $e->getMessage()]
			);
			return [];
		}
	}//end campaignForBlast()

	/**
	 * Sleep for `$seconds` (float). Indirected to a method so tests can
	 * stub it out without sleeping.
	 *
	 * @param float $seconds How long to sleep.
	 *
	 * @return void
	 */
	protected function throttle(float $seconds): void {
		$micro = (int)round(($seconds * 1_000_000.0));
		if ($micro > 0) {
			usleep($micro);
		}
	}//end throttle()

	/**
	 * Resolve the dispatch batch size from app config.
	 *
	 * @return int Batch size.
	 */
	private function resolveBatchSize(): int {
		$configured = $this->configuredAppValue(
			key: 'blast.dispatch_batch_size',
			default: (string)self::DEFAULT_DISPATCH_BATCH_SIZE,
		);
		if ($configured === '' || is_numeric($configured) === false) {
			return self::DEFAULT_DISPATCH_BATCH_SIZE;
		}

		$size = (int)$configured;
		if ($size <= 0) {
			return self::DEFAULT_DISPATCH_BATCH_SIZE;
		}

		return $size;
	}//end resolveBatchSize()

	/**
	 * Load one Blast payload.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return array<string, mixed>|null Blast payload or null.
	 */
	private function loadBlast(string $blastId): ?array {
		return $this->loadOne(id: $blastId, schemaSlug: $this->getBlastSchemaSlug());
	}//end loadBlast()

	/**
	 * Load one CampaignTemplate payload.
	 *
	 * @param string $templateId Template UUID or slug.
	 *
	 * @return array<string, mixed>|null Template payload or null.
	 */
	private function loadTemplate(string $templateId): ?array {
		if ($templateId === '') {
			return null;
		}

		return $this->loadOne(id: $templateId, schemaSlug: $this->getCampaignTemplateSchemaSlug());
	}//end loadTemplate()

	/**
	 * Load one object by id and schema slug.
	 *
	 * @param string $id Object UUID or slug.
	 * @param string $schemaSlug Schema slug.
	 *
	 * @return array<string, mixed>|null Payload or null.
	 */
	private function loadOne(string $id, string $schemaSlug): ?array {
		return $this->objectStore()->load(id: $id, schemaSlug: $schemaSlug);
	}//end loadOne()

	/**
	 * The store that reads and writes the Blast objects through OpenRegister.
	 *
	 * @return BlastObjectStore
	 */
	private function objectStore(): BlastObjectStore {
		$this->objectStore ??= new BlastObjectStore(container: $this->container, logger: $this->logger, registerResolver: $this->registerResolver);
		return $this->objectStore;
	}//end objectStore()

	/**
	 * The register slug and ObjectService to read or write a schema through, or null when either is missing.
	 *
	 * @param string $schemaSlug Schema slug.
	 *
	 * @return array{0: string, 1: mixed}|null
	 */
	private function objectTarget(string $schemaSlug): array|null {
		return $this->objectStore()->objectTarget(schemaSlug: $schemaSlug);
	}//end objectTarget()

	/**
	 * Load every BlastDelivery row for a Blast.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return array<int, array<string, mixed>> Delivery rows.
	 */
	private function loadAllDeliveriesForBlast(string $blastId): array {
		return $this->loadDeliveries(filters: ['blastId' => $blastId]);
	}//end loadAllDeliveriesForBlast()

	/**
	 * Load queued BlastDelivery rows for a Blast.
	 *
	 * @param string $blastId Blast UUID or slug.
	 *
	 * @return array<int, array<string, mixed>> Queued rows.
	 */
	private function loadQueuedDeliveries(string $blastId): array {
		return $this->loadDeliveries(filters: ['blastId' => $blastId, 'status' => 'queued']);
	}//end loadQueuedDeliveries()

	/**
	 * Load queued rows for one contact on one blast.
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param string $contactId Contact UUID or slug.
	 *
	 * @return array<int, array<string, mixed>> Queued rows for the contact.
	 */
	private function loadQueuedDeliveriesForContact(string $blastId, string $contactId): array {
		return $this->loadDeliveries(
			filters: ['blastId' => $blastId, 'contactId' => $contactId, 'status' => 'queued'],
		);
	}//end loadQueuedDeliveriesForContact()

	/**
	 * Run a findAll against BlastDelivery with the given filters.
	 *
	 * @param array<string, mixed> $filters Filter map.
	 * @param ListPage|null        $page    Optional page pushed to OR.
	 *
	 * @return array<int, array<string, mixed>> Matching rows.
	 */
	private function loadDeliveries(array $filters, ?ListPage $page = null): array {
		$schema = $this->getBlastDeliverySchemaSlug();
		$target = $this->objectTarget(schemaSlug: $schema);
		if ($target === null) {
			return [];
		}

		[$register, $objectService] = $target;

		$config = ['filters' => array_merge(['register' => $register, 'schema' => $schema], $filters)] + ($page?->window() ?? []);
		return $this->objectStore()->findRows(
			objectService: $objectService,
			config: $config,
			failure: 'BlastService.loadDeliveries: findAll failed',
			logContext: ['filters' => $filters]
		);
	}//end loadDeliveries()

	/**
	 * Count BlastDelivery rows matching the given filters via OpenRegister.
	 *
	 * @param array<string, mixed> $filters Filter map.
	 *
	 * @return int Matching row count, or 0 when OR is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-06-21-pipelinq-query-pushdown-batch-1/tasks.md#task-5
	 */
	private function countDeliveries(array $filters): int {
		$schema = $this->getBlastDeliverySchemaSlug();
		$target = $this->objectTarget(schemaSlug: $schema);
		if ($target === null) {
			return 0;
		}

		[$register, $objectService] = $target;

		try {
			return $objectService->count(
				config: [
					'filters' => array_merge(['register' => $register, 'schema' => $schema], $filters),
				]
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'BlastService.countDeliveries: count failed',
				['filters' => $filters, 'exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end countDeliveries()

	/**
	 * Store on the Blast how many contacts a real send left out: without
	 * consent for the channel, and on the suppression list. The newsletters
	 * list sums them as "Blocked by consent", so the refusal is visible after
	 * the send and not only in its response.
	 *
	 * @param BlastSendRun $run The send, with its skip counts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-analytics/spec.md#requirement-overview-metrics-table
	 */
	private function recordSkips(BlastSendRun $run): void {
		$blast = $this->loadBlast(blastId: $run->blastId);
		if ($blast === null) {
			return;
		}

		$blast['skippedNoConsent'] = $run->noConsent();
		$blast['skippedSuppressed'] = $run->suppressed();
		$this->objectStore()->save(
			payload: $blast,
			schemaSlug: $this->getBlastSchemaSlug(),
			id: $this->extractId(payload: $blast),
		);
	}//end recordSkips()

	/**
	 * Keep the subject and bodies a blast is sent with on the blast itself.
	 *
	 * Taken once, when the blast starts sending, from the template it uses, so
	 * changing or deleting that template later never changes what the blast
	 * shows it sent. A blast that already holds a snapshot keeps it. OpenRegister
	 * answers every declared property, an empty one as null, so a snapshot is a
	 * value, not a key.
	 *
	 * @param array<string, mixed> $blast The blast payload.
	 *
	 * @return array<string, mixed> The payload with `sentSubject`, `sentHtml` and `sentText`.
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-004
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	private function withSentContent(array $blast): array {
		if (($blast['sentSubject'] ?? null) !== null || ($blast['sentHtml'] ?? null) !== null) {
			return $blast;
		}

		$template = $this->loadTemplate(templateId: (string)($blast['templateId'] ?? ''));
		if ($template === null) {
			return $blast;
		}

		$blast['sentSubject'] = (string)($template['subject'] ?? '');
		$blast['sentHtml'] = (string)($template['bodyHtml'] ?? '');
		$blast['sentText'] = (string)($template['bodyText'] ?? '');

		return $blast;
	}//end withSentContent()

	/**
	 * Update only the `status` field on a Blast (and, on `sending`, keep the
	 * content it is sent with).
	 *
	 * @param string $blastId Blast UUID or slug.
	 * @param string $newStatus New status.
	 *
	 * @return void
	 */
	private function updateBlastStatus(string $blastId, string $newStatus): void {
		$blast = $this->loadBlast(blastId: $blastId);
		if ($blast === null) {
			return;
		}

		$payload = $blast;
		$payload['status'] = $newStatus;
		if ($newStatus === 'sending' && empty($blast['sentAt']) === true) {
			$payload['sentAt'] = $this->nowIso();
		}

		if ($newStatus === 'sending') {
			$payload = $this->withSentContent(blast: $payload);
		}

		$this->objectStore()->save(
			payload: $payload,
			schemaSlug: $this->getBlastSchemaSlug(),
			id: $this->extractId(payload: $blast),
		);
	}//end updateBlastStatus()

	/**
	 * Extract `abSplitPercent` from a Blast payload.
	 *
	 * @param array<string, mixed> $blast Blast payload.
	 *
	 * @return int|null Split or null if absent.
	 */
	private function extractAbSplitPercent(array $blast): ?int {
		$raw = ($blast['abSplitPercent'] ?? null);
		if ($raw === null || is_numeric($raw) === false) {
			return null;
		}

		$value = (int)$raw;
		if ($value < 0 || $value > 100) {
			return null;
		}

		return $value;
	}//end extractAbSplitPercent()

	/**
	 * Default-zero `totals` map matching the Blast schema's keys.
	 *
	 * @return array<string, int> Totals map.
	 */
	private function emptyTotals(): array {
		return [
			'queued' => 0,
			'sent' => 0,
			'delivered' => 0,
			'bounced' => 0,
			'opened' => 0,
			'clicked' => 0,
			'unsubscribed' => 0,
			'complained' => 0,
		];
	}//end emptyTotals()

	/**
	 * Empty send summary skeleton.
	 *
	 * @param string $status Status label.
	 *
	 * @return array<string, mixed> Summary.
	 */
	private function emptySummary(string $status): array {
		return [
			'queued' => 0,
			'skippedNoConsent' => 0,
			'skippedSuppressed' => 0,
			'variantA' => 0,
			'variantB' => 0,
			'variantBlastId' => null,
			'status' => $status,
		];
	}//end emptySummary()

	/**
	 * Resolve the Blast schema slug from app config.
	 *
	 * @return string Slug.
	 */
	private function getBlastSchemaSlug(): string {
		$slug = $this->configuredAppValue(key: 'blast_schema', default: '');
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_BLAST_SCHEMA_SLUG;
	}//end getBlastSchemaSlug()

	/**
	 * Resolve the CampaignTemplate schema slug from app config.
	 *
	 * @return string Slug.
	 */
	private function getCampaignTemplateSchemaSlug(): string {
		$slug = $this->configuredAppValue(key: 'campaignTemplate_schema', default: '');
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_CAMPAIGN_TEMPLATE_SCHEMA_SLUG;
	}//end getCampaignTemplateSchemaSlug()

	/**
	 * Current time as an ISO-8601 string.
	 *
	 * @return string Timestamp.
	 */
	private function nowIso(): string {
		return gmdate('Y-m-d\TH:i:s\Z');
	}//end nowIso()
}//end class
