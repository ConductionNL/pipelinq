<?php

/**
 * Contract of the blast dispatch step
 *
 * What the send job needs: hand a blast's queued deliveries to the channel and
 * refresh the blast totals. Split from BlastServiceInterface so the job does not
 * depend on the whole blast surface.
 *
 * @category  Kernel
 * @package   OCA\Pipelinq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Kernel\Contracts;

/**
 * Dispatches a blast's deliveries and refreshes its totals.
 *
 * @category Kernel
 * @package  OCA\Pipelinq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface BlastDispatchInterface {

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
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Sequential throttle/dispatch guard
	 *  clauses over the delivery batch; extraction adds no clarity.
	 * @SuppressWarnings(PHPMD.NPathComplexity) Measured 320, threshold 200. Same
	 *  cause as the cyclomatic suppression above: the guards are INDEPENDENT, so
	 *  NPath multiplies out even though no two of them nest.
	 */
	public function dispatchBlastDeliveries(string $blastId, int $maxPerSecond = 100): int;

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
	public function updateBlastTotals(string $blastId): void;
}//end interface
