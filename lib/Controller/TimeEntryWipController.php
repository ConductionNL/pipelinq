<?php

/**
 * Pipelinq TimeEntryWipController.
 *
 * Admin-only manual re-dispatch of a failed Shillinq Work-In-Progress sync.
 * The endpoint re-fetches the time entry, re-dispatches the WIP event
 * through the WIP service and records the new outcome on the entry.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\ShillinqWipServiceInterface;
use OCA\Pipelinq\Settings\AdminSettings;
use OCA\Pipelinq\Util\ContainerObjectFind;
use OCA\Pipelinq\Util\ContainerObjectSave;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Manual WIP re-dispatch controller.
 *
 * Gated with #[AuthorizedAdminSetting] on AdminSettings; only Nextcloud administrators,
 * and users an administrator delegated Pipelinq's admin settings to, can
 * trigger a re-dispatch of a time entry to the Shillinq WIP ledger. Idempotent
 * for entries already marked `synced` (returns the existing status without
 * dispatching a duplicate event).
 *
 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
 */
class TimeEntryWipController extends Controller {
	use ContainerObjectFind;
	use ContainerObjectSave;

	/**
	 * Log line when reading the object fails.
	 *
	 * @var string
	 */
	private const FETCH_FAILURE_MESSAGE = 'Pipelinq: failed to load time entry for WIP retry';

	/**
	 * Log line when saving the object fails.
	 *
	 * @var string
	 */
	private const PERSIST_FAILURE_MESSAGE = 'Pipelinq: failed to persist time entry WIP retry status';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ShillinqWipServiceInterface $wipService The Shillinq WIP service.
	 * @param ContainerInterface $container The DI container (OpenRegister ObjectService lookup).
	 * @param IAppConfig $appConfig The app configuration.
	 * @param LoggerInterface $logger The logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		IRequest $request,
		private ShillinqWipServiceInterface $wipService,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Manually re-dispatch a time entry to the Shillinq WIP ledger.
	 *
	 * Returns the new sync status as JSON. Errors are surfaced with appropriate
	 * HTTP codes: 400 when the integration is unconfigured, 404 when the entry
	 * cannot be found, 502 when dispatch fails.
	 *
	 * @param string $uuid The time entry UUID to re-dispatch.
	 *
	 * @return JSONResponse The new WIP sync status, or an error.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function retry(string $uuid): JSONResponse {
		if ($this->wipService->shouldDispatch() === false) {
			return new JSONResponse(['error' => 'Shillinq is not installed.'], 400);
		}

		$target = $this->wipTarget(uuid: $uuid);
		if ($target === null) {
			return new JSONResponse(['error' => 'Time entry configuration is incomplete.'], 400);
		}

		[$register, $schema] = $target;
		$entry = $this->findObjectData(register: $register, schema: $schema, uuid: $uuid);
		if ($entry === null) {
			return new JSONResponse(['error' => 'Time entry not found.'], 404);
		}

		return $this->redispatch(register: $register, schema: $schema, uuid: $uuid, entry: $entry);
	}//end retry()

	/**
	 * The configured register and time entry schema, or null when the configuration or uuid is incomplete.
	 *
	 * @param string $uuid The time entry UUID.
	 *
	 * @return array{0: string, 1: string}|null
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function wipTarget(string $uuid): array|null {
		$register = $this->registerResolver->resolve();
		$schema = $this->appConfig->getValueString(AppIdentity::APP_ID, 'timeEntry_schema', '');
		if ($register === '' || $schema === '' || $uuid === '') {
			return null;
		}

		return [$register, $schema];
	}//end wipTarget()

	/**
	 * Re-dispatch a loaded time entry and persist each status it passes through.
	 *
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 * @param string $uuid The time entry UUID.
	 * @param array<string, mixed> $entry The time entry data.
	 *
	 * @return JSONResponse The new WIP sync status.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function redispatch(string $register, string $schema, string $uuid, array $entry): JSONResponse {
		// Idempotency: already synced entries are returned as-is without re-dispatch
		// (REQ-WIP-001 idempotent scenario). The caller sees the current status,
		// no duplicate event is emitted.
		if (($entry['wipSyncStatus'] ?? null) === 'synced') {
			return $this->alreadySynced(entry: $entry);
		}

		// Reset to pending before re-dispatch (REQ-WIP-003 manual retry).
		$entry['wipSyncStatus'] = 'pending';
		$this->saveObjectData(register: $register, schema: $schema, uuid: $uuid, data: $entry);

		if ($this->dispatchEntry(entry: $entry) === true) {
			return $this->markSynced(register: $register, schema: $schema, uuid: $uuid, entry: $entry);
		}

		return $this->markFailed(register: $register, schema: $schema, uuid: $uuid, entry: $entry);
	}//end redispatch()

	/**
	 * The response for an entry that is already synced.
	 *
	 * @param array<string, mixed> $entry The time entry data.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function alreadySynced(array $entry): JSONResponse {
		return new JSONResponse(
			[
				'status' => 'synced',
				'wipSyncStatus' => 'synced',
				'wipSyncedAt' => (string)($entry['wipSyncedAt'] ?? ''),
			]
		);
	}//end alreadySynced()

	/**
	 * Dispatch the WIP event for an entry with its approval details.
	 *
	 * @param array<string, mixed> $entry The time entry data.
	 *
	 * @return bool Whether the dispatch succeeded.
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function dispatchEntry(array $entry): bool {
		$approvedBy = (string)($entry['approvedBy'] ?? '');
		$approvedAt = (string)($entry['approvedAt'] ?? '');

		return $this->wipService->dispatchWipEvent(
			timeEntry: $entry,
			approvedBy: $approvedBy,
			approvedAt: $approvedAt
		);
	}//end dispatchEntry()

	/**
	 * Mark an entry synced, persist it and build the response.
	 *
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 * @param string $uuid The time entry UUID.
	 * @param array<string, mixed> $entry The time entry data.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function markSynced(string $register, string $schema, string $uuid, array $entry): JSONResponse {
		$entry['wipSyncStatus'] = 'synced';
		$entry['wipSyncedAt'] = $this->wipService->now();
		$this->saveObjectData(register: $register, schema: $schema, uuid: $uuid, data: $entry);

		return new JSONResponse(
			[
				'status' => 'synced',
				'wipSyncStatus' => 'synced',
				'wipSyncedAt' => $entry['wipSyncedAt'],
			]
		);
	}//end markSynced()

	/**
	 * Mark an entry failed, persist it and build the 502 response.
	 *
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 * @param string $uuid The time entry UUID.
	 * @param array<string, mixed> $entry The time entry data.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-06-14-pipelinq-time-to-shillinq-wip/specs/pipelinq-time-to-shillinq-wip/spec.md#REQ-WIP-003
	 */
	private function markFailed(string $register, string $schema, string $uuid, array $entry): JSONResponse {
		$entry['wipSyncStatus'] = 'failed';
		$this->saveObjectData(register: $register, schema: $schema, uuid: $uuid, data: $entry);

		return new JSONResponse(
			[
				'status' => 'failed',
				'wipSyncStatus' => 'failed',
				'message' => 'WIP dispatch failed.',
			],
			502
		);
	}//end markFailed()
}//end class
