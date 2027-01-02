<?php

/**
 * Pipelinq CallMirror.
 *
 * Keeps one row per call event that reached pipelinq, whichever telephony source it came from.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Calls
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-12-04-kcc-agent-panel/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Calls;

use OCA\Pipelinq\Kernel\Contracts\CallMirrorInterface;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Service\ServiceAccountUnavailableException;
use OCA\Pipelinq\Util\RegisterOptions;
use OCP\App\IAppManager;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The call mirror: a short-lived copy of each call event, with who the caller is in pipelinq.
 *
 * It knows no telephony platform. Whatever delivers a call hands it the same
 * plain fields, so an adapter in another app and a future one in this app
 * write the same row.
 *
 * A call arrives with no user signed in: it starts at a telephony platform's
 * signed webhook in another app. Rows are written, read back and removed as
 * the background service account, with OpenRegister's access checks on. The
 * `mirroredCall` schema grants that account's group create, read and delete,
 * and grants nobody else anything. Without a usable account the mirror writes
 * nothing and removes nothing; it never switches the access checks off.
 *
 * What an event says comes from outside. Every field is checked against the
 * bounds of the `mirroredCall` schema before the row is saved, and one event
 * writes one row of a bounded size.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
 */
class CallMirror implements CallMirrorInterface {

	use ResolvesRegister;

	/**
	 * What can happen to a call.
	 */
	public const KINDS = MirroredCallRow::KINDS;

	/**
	 * How long a mirrored call is kept, in days.
	 */
	public const RETENTION_DAYS = 30;

	/**
	 * How many rows one retention run reads.
	 */
	private const PURGE_BATCH = 1000;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Reads which register and schema hold the mirror.
	 * @param ContainerInterface $container Finds OpenRegister's object service at run time.
	 * @param CallerResolver $resolver Resolves the caller once, when the row is written.
	 * @param MirroredCallRow $row Brings an event's fields inside the schema's bounds.
	 * @param BackgroundServiceAccount $account The account every write and removal runs as.
	 * @param LoggerInterface $logger Logger. A caller's number MUST NOT be written here.
	 * @param IAppManager $appManager Tells whether OpenRegister is installed.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private CallerResolver $resolver,
		private MirroredCallRow $row,
		private BackgroundServiceAccount $account,
		private LoggerInterface $logger,
		private IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Mirror one call event. A second delivery of the same event writes nothing.
	 *
	 * @param array<string, mixed> $call The event: callId, kind, callerNumber, callerName, openCases, agentId, sourceId, at, durationSeconds.
	 * @param int|null $now Unix time the row is stamped with; null is the clock.
	 *
	 * @return string|null The row's id (the existing one on a repeat), or null when nothing was written.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
	 */
	#[Override]
	public function mirror(array $call, ?int $now = null): ?string {
		[$register, $schema] = $this->location();
		$key = $this->row->key(call: $call);
		if ($key === null || $schema === '') {
			return null;
		}

		return $this->writeAsServiceAccount(call: $call, key: $key, location: [$register, $schema], now: ($now ?? time()));
	}//end mirror()

	/**
	 * Write the call event's row as the background service account, or null when that fails.
	 *
	 * @param array<string, mixed>        $call     The event.
	 * @param array<string, string>       $key      The call id, kind and source that make the event unique.
	 * @param array{0: string, 1: string} $location The register and schema.
	 * @param int                         $now      Unix time the row is stamped with.
	 *
	 * @return string|null The row's id, or null when nothing was written.
	 */
	private function writeAsServiceAccount(array $call, array $key, array $location, int $now): ?string {
		try {
			// The account is asked for first: without one nothing is read either.
			return $this->account->runAs(
				operation: fn (): string => $this->writeOnce(call: $call, key: $key, location: $location, now: $now)
			);
		} catch (ServiceAccountUnavailableException $e) {
			// BackgroundServiceAccount::refuse() has logged why. Nothing was read or written.
			return null;
		} catch (Throwable $e) {
			$this->logger->error('CallMirror: a call event is not mirrored', ['kind' => $key['kind'], 'exception' => $e->getMessage()]);
			return null;
		}//end try
	}//end writeAsServiceAccount()

	/**
	 * Write the call event's row, or answer the id of the row already written for it.
	 *
	 * @param array<string, mixed>  $call     The event.
	 * @param array<string, string> $key      The call id, kind and source that make the event unique.
	 * @param array{0: string, 1: string} $location The register and schema.
	 * @param int                   $now      Unix time the row is stamped with.
	 *
	 * @return string The row's id.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	private function writeOnce(array $call, array $key, array $location, int $now): string {
		[$register, $schema] = $location;
		if ($this->appManager->isInstalled('openregister') === false) {
			throw new ServiceAccountUnavailableException(message: 'OpenRegister is not installed.');
		}

		$objects = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		$existing = $this->existingId(objects: $objects, register: $register, schema: $schema, key: $key);
		if ($existing !== null) {
			return $existing;
		}

		$saved = $objects->saveObject(
			object: $this->payload(call: $call, now: $now),
			options: (new RegisterOptions(register: $register))->saveOptions(schema: $schema),
			_rbac: true,
			_multitenancy: false
		);
		$data = $this->toArray(row: $saved);
		return (string)($data['id'] ?? ($data['uuid'] ?? ''));
	}//end writeOnce()

	/**
	 * The id of the row already written for this call event, if there is one.
	 *
	 * @param object $objects OpenRegister's object service.
	 * @param string $register The register.
	 * @param string $schema The schema.
	 * @param array<string, string> $key The call id, kind and source that make an event unique.
	 *
	 * @return string|null The id, or null when the event is new.
	 */
	private function existingId(object $objects, string $register, string $schema, array $key): ?string {
		$rows = $objects->findAll(
			config: [
				'filters' => array_merge(['register' => $register, 'schema' => $schema], $key),
				'limit' => 1,
			],
			_rbac: true,
			_multitenancy: false,
		);
		foreach ((array)$rows as $row) {
			$data = $this->toArray(row: $row);
			// Compared again: a store that ignored a filter must not make a new event look delivered.
			$same = true;
			foreach ($key as $field => $value) {
				$same = $same && (($data[$field] ?? null) === $value);
			}

			if ($same === true) {
				return (string)($data['id'] ?? ($data['uuid'] ?? ''));
			}
		}

		return null;
	}//end existingId()

	/**
	 * The row written for one call event: the event's fields inside the schema's bounds, with the caller resolved.
	 *
	 * `callerIdentifiers` (the BSN/KVK numbers integriq resolved) are used to
	 * find the "Elsewhere" matches and are not stored.
	 *
	 * @param array<string, mixed> $call The event.
	 * @param int $now Unix time.
	 *
	 * @return array<string, mixed> The payload, valid against the mirroredCall schema.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	public function payload(array $call, int $now): array {
		$row = $this->row->build(call: $call, now: $now);
		$row['inPipelinq'] = array_slice($this->resolver->inPipelinq(e164: $row['callerNumber']), 0, MirroredCallRow::MAX_MATCHES);
		// The identifiers are asked for and dropped: only where a match lives is stored.
		$identifiers = [];
		if (is_array($call['callerIdentifiers'] ?? null) === true) {
			$identifiers = $call['callerIdentifiers'];
		}

		$row['elsewhere'] = $this->resolver->elsewhere(e164: $row['callerNumber'], identifiers: $identifiers);

		return $row;
	}//end payload()

	/**
	 * Remove mirrored calls older than the retention period.
	 *
	 * @param int|null $now Unix time to measure against; null is the clock.
	 *
	 * @return int How many rows were removed.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	#[Override]
	public function purgeExpired(?int $now = null): int {
		$location = $this->location();
		if ($location[1] === '') {
			return 0;
		}

		$removed = 0;
		try {
			$this->purgeAsServiceAccount(location: $location, cutoff: (($now ?? time()) - (self::RETENTION_DAYS * 86400)), removed: $removed);
		} catch (ServiceAccountUnavailableException $e) {
			// BackgroundServiceAccount::refuse() has logged why. Nothing was removed.
			return 0;
		} catch (Throwable $e) {
			$this->logger->error('CallMirror: the retention run stopped', ['removed' => $removed, 'exception' => $e->getMessage()]);
		}//end try

		return $removed;
	}//end purgeExpired()

	/**
	 * Remove the expired mirrored calls as the background service account.
	 *
	 * @param array{0: string, 1: string} $location Register and schema of the mirror.
	 * @param int                         $cutoff   Unix time; rows mirrored before it are removed.
	 * @param int                         $removed  Counts the rows removed, also when a later delete throws.
	 *
	 * @return void
	 */
	private function purgeAsServiceAccount(array $location, int $cutoff, int &$removed): void {
		$this->account->runAs(
			operation: function () use ($location, $cutoff, &$removed): void {
				$this->purgeBatch(
					objects: $this->container->get('OCA\\OpenRegister\\Service\\ObjectService'),
					location: $location,
					cutoff: $cutoff,
					removed: $removed,
				);
			}
		);
	}//end purgeAsServiceAccount()

	/**
	 * Remove one batch of mirrored calls older than the cutoff.
	 *
	 * @param object                      $objects  OpenRegister's object service.
	 * @param array{0: string, 1: string} $location Register and schema of the mirror.
	 * @param int                         $cutoff   Unix time; rows mirrored before it are removed.
	 * @param int                         $removed  Counts the rows removed, also when a later delete throws.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	private function purgeBatch(object $objects, array $location, int $cutoff, int &$removed): void {
		[$register, $schema] = $location;
		$rows = $objects->findAll(
			config: [
				'filters' => ['register' => $register, 'schema' => $schema],
				'limit' => self::PURGE_BATCH,
				'sort' => ['mirroredAt' => 'asc'],
			],
			_rbac: true,
			_multitenancy: false,
		);
		foreach ((array)$rows as $row) {
			$data = $this->toArray(row: $row);
			$id = (string)($data['id'] ?? ($data['uuid'] ?? ''));
			$mirroredAt = strtotime((string)($data['mirroredAt'] ?? ''));
			// A row without a readable date is kept: removing what cannot be dated is a guess.
			if ($id === '' || $mirroredAt === false || $mirroredAt >= $cutoff) {
				continue;
			}

			$deletion = (new RegisterOptions(register: $register))->permanentDeletion(uuid: $id, schema: $schema);
			if ($objects->deleteObject(deletion: $deletion, _rbac: true, _multitenancy: false) === true) {
				$removed++;
			}
		}
	}//end purgeBatch()

	/**
	 * Where the mirror lives.
	 *
	 * @return array{0: string, 1: string} Register and schema; the schema is '' when either is not configured.
	 */
	private function location(): array {
		return $this->resolvedLocation(schemaKey: 'mirroredCall_schema');
	}//end location()

	/**
	 * A row as a plain array.
	 *
	 * @param mixed $row An OpenRegister entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end toArray()
}//end class
