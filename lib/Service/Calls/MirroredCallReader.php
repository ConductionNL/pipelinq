<?php

/**
 * Pipelinq MirroredCallReader.
 *
 * Finds the open mirrored call of one agent.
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

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The one way a mirrored call reaches a signed-in user.
 *
 * No user reads the `mirroredCall` schema, so the read runs as the background
 * service account with OpenRegister's access checks on. What decides who gets
 * a call is this class: an agent gets a call only when the row names that
 * agent, compared again here after the store answered. The card gets the
 * number and the times of the call and nothing else; the agent panel also gets
 * what the telephony source said about the caller and where the caller is
 * known in other apps (display name and location only). The clients, contacts
 * and tickets the mirror found for the number were read without access
 * checks, so they are never handed on: the card looks the number up again as
 * the agent.
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-incoming-call-card-also-shows-a-mirrored-call
 */
class MirroredCallReader {
	use SerialisedToArray;
	use ContainerObjectServiceLookup;

	/**
	 * How long after it started a call can still be incoming, in seconds.
	 */
	public const MAX_AGE_SECONDS = 7200;

	/**
	 * How many of the agent's newest call events are read.
	 */
	private const LOOKBACK = 40;

	/**
	 * The kinds that end a call for the agent it rang for.
	 */
	private const CLOSING = ['ended', 'transferred'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Reads which register and schema hold the mirror.
	 * @param ContainerInterface $container Finds OpenRegister's object service at run time.
	 * @param BackgroundServiceAccount $account The account the read runs as.
	 * @param LoggerInterface $logger Logger. A caller's number MUST NOT be written here.
	 */
	public function __construct(
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private BackgroundServiceAccount $account,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether calls are mirrored on this instance: the schema is there and the account can be used.
	 *
	 * Asked on every poll of the card, so it logs nothing.
	 *
	 * @return bool True when a mirrored call can be read.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-incoming-call-card-also-shows-a-mirrored-call
	 */
	public function isActive(): bool {
		if ($this->appConfig->getValueString(Application::APP_ID, 'register', '') === '') {
			return false;
		}

		if ($this->appConfig->getValueString(Application::APP_ID, 'mirroredCall_schema', '') === '') {
			return false;
		}

		return $this->account->status()['usable'] === true;
	}//end isActive()

	/**
	 * The newest call that rang for this agent and has not ended.
	 *
	 * @param string $agentId The agent's user id.
	 * @param int|null $now Unix time to measure against; null is the clock.
	 *
	 * @return array{id: string, fromNumber: string, startedAt: string, answeredAt: string}|null The call, or null.
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-incoming-call-card-also-shows-a-mirrored-call
	 */
	public function openCallFor(string $agentId, ?int $now = null): ?array {
		$calls = $this->openCallsFor(agentId: $agentId, now: $now);
		if ($calls === []) {
			return null;
		}

		return [
			'id' => $calls[0]['id'],
			'fromNumber' => $calls[0]['fromNumber'],
			'startedAt' => $calls[0]['startedAt'],
			'answeredAt' => $calls[0]['answeredAt'],
		];
	}//end openCallFor()

	/**
	 * Every call that rang for this agent and has not ended, newest first, for the agent panel.
	 *
	 * Beside the number and the times it carries what the telephony source said
	 * about the caller (`callerName`, `openCases`) and where the caller is known
	 * in other apps (`elsewhere`: the app, the row and its display name only,
	 * as OpenRegister's identifier match answers it). The clients, contacts and
	 * tickets the mirror found in pipelinq are never handed on.
	 *
	 * @param string $agentId The agent's user id.
	 * @param int|null $now Unix time to measure against; null is the clock.
	 *
	 * @return array<int, array<string, mixed>> Per call: id, callId, fromNumber, callerName, startedAt,
	 *     answeredAt, openCases (reference and source) and elsewhere (app, register, schema, id, name).
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
	 */
	public function openCallsFor(string $agentId, ?int $now = null): array {
		if ($agentId === '' || $this->isActive() === false) {
			return [];
		}

		try {
			$rows = $this->account->runAs(operation: fn (): array => $this->mirrorRows(agentId: $agentId));
		} catch (Throwable $e) {
			$this->logger->warning('MirroredCallReader: the mirror could not be read', ['exception' => $e->getMessage()]);
			return [];
		}//end try

		return $this->openCalls(rows: $rows, agentId: $agentId, now: ($now ?? time()));
	}//end openCallsFor()

	/**
	 * The agent's newest call events from the mirror, read as the user.
	 *
	 * @param string $agentId The agent's user id.
	 *
	 * @return array<int, mixed> The call events; none when OpenRegister is unavailable.
	 */
	private function mirrorRows(string $agentId): array {
		$objectService = $this->objectServiceOrNull(failure: 'MirroredCallReader: OpenRegister is unavailable', errorKey: 'exception');
		if ($objectService === null) {
			return [];
		}

		return (array)$objectService->findAll(config: $this->mirrorQuery(agentId: $agentId), _rbac: true, _multitenancy: false);
	}//end mirrorRows()

	/**
	 * The query for an agent's newest call events: configured register and schema, newest first.
	 *
	 * @param string $agentId The agent's user id.
	 *
	 * @return array<string, mixed> The findAll config.
	 */
	private function mirrorQuery(string $agentId): array {
		return [
			'filters' => [
				'register' => $this->appConfig->getValueString(Application::APP_ID, 'register', ''),
				'schema' => $this->appConfig->getValueString(Application::APP_ID, 'mirroredCall_schema', ''),
				'agentId' => $agentId,
			],
			'limit' => self::LOOKBACK,
			'sort' => ['mirroredAt' => 'desc'],
		];
	}//end mirrorQuery()

	/**
	 * The open calls of this agent that rang less than two hours ago, newest first.
	 *
	 * @param array<int, mixed> $rows The agent's newest call events.
	 * @param string $agentId The agent's user id.
	 * @param int $now Unix time.
	 *
	 * @return array<int, array<string, mixed>> The calls, see {@see self::openCallsFor()}.
	 */
	private function openCalls(array $rows, string $agentId, int $now): array {
		$open = [];
		foreach ($this->eventsPerCall(rows: $rows, agentId: $agentId) as $events) {
			$ringing = $events['ringing'];
			$started = strtotime((string)($ringing['mirroredAt'] ?? ''));
			$id = (string)($ringing['id'] ?? ($ringing['uuid'] ?? ''));
			if ($started === false || ($now - $started) > self::MAX_AGE_SECONDS || $id === '') {
				continue;
			}

			$open[] = [
				'started' => $started,
				'call' => $this->callOf(events: $events, id: $id),
			];
		}//end foreach

		usort($open, static fn (array $a, array $b): int => ($b['started'] <=> $a['started']));

		return array_map(static fn (array $entry): array => $entry['call'], $open);
	}//end openCalls()

	/**
	 * One open call as the agent panel gets it.
	 *
	 * @param array<string, mixed> $events The call's ringing and answered events.
	 * @param string $id The ringing event's id.
	 *
	 * @return array<string, mixed> The call, see {@see self::openCallsFor()}.
	 */
	private function callOf(array $events, string $id): array {
		$ringing = $events['ringing'];

		return [
			'id' => $id,
			'callId' => (string)($ringing['callId'] ?? ''),
			'fromNumber' => (string)($ringing['callerNumber'] ?? ''),
			'callerName' => (string)($ringing['callerName'] ?? ''),
			'startedAt' => (string)$ringing['mirroredAt'],
			'answeredAt' => (string)($events['answered']['mirroredAt'] ?? ''),
			'openCases' => self::openCasesOf(value: ($ringing['openCases'] ?? [])),
			'elsewhere' => self::elsewhereOf(value: ($ringing['elsewhere'] ?? [])),
		];
	}//end callOf()

	/**
	 * The case references of a row, as reference and source only.
	 *
	 * @param mixed $value The row's openCases.
	 *
	 * @return array<int, array{reference: string, source: string}>
	 */
	private static function openCasesOf(mixed $value): array {
		$cases = [];
		if (is_array($value) === false) {
			return $cases;
		}

		foreach ($value as $case) {
			if (is_array($case) === false || is_string($case['reference'] ?? null) === false || $case['reference'] === '') {
				continue;
			}

			$cases[] = ['reference' => $case['reference'], 'source' => (string)($case['source'] ?? '')];
		}

		return $cases;
	}//end openCasesOf()

	/**
	 * The matches elsewhere of a row: the app, the row, its display name and the owning app's page, if any.
	 *
	 * @param mixed $value The row's elsewhere.
	 *
	 * @return array<int, array{app: string, register: string, schema: string, id: string, name: string, url?: string}>
	 */
	private static function elsewhereOf(mixed $value): array {
		$matches = [];
		if (is_array($value) === false) {
			return $matches;
		}

		foreach ($value as $match) {
			if (is_array($match) === false || (string)($match['app'] ?? '') === '' || (string)($match['id'] ?? '') === '') {
				continue;
			}

			$matches[] = self::elsewhereEntry(match: $match);
		}

		return $matches;
	}//end elsewhereOf()

	/**
	 * One match elsewhere as the panel shows it, with the owning app's page only when it is a path on this instance.
	 *
	 * @param array<string, mixed> $match The stored match (`app` and `id` present).
	 *
	 * @return array{app: string, register: string, schema: string, id: string, name: string, url?: string}
	 */
	private static function elsewhereEntry(array $match): array {
		$entry = [
			'app' => (string)$match['app'],
			'register' => (string)($match['register'] ?? ''),
			'schema' => (string)($match['schema'] ?? ''),
			'id' => (string)$match['id'],
			'name' => (string)($match['name'] ?? ''),
		];
		// The owning app's page, as the mirror kept it (a path on this instance).
		$url = (string)($match['url'] ?? '');
		if (str_starts_with($url, '/') === true && str_starts_with($url, '//') === false) {
			$entry['url'] = $url;
		}

		return $entry;
	}//end elsewhereEntry()

	/**
	 * The agent's call events per call, without the calls a later event closed or that never rang.
	 *
	 * @param array<int, mixed> $rows The agent's newest call events.
	 * @param string $agentId The agent's user id.
	 *
	 * @return array<string, array<string, array<string, mixed>>> Per call, its events by kind.
	 */
	private function eventsPerCall(array $rows, string $agentId): array {
		$calls = [];
		foreach ($rows as $row) {
			$data = $this->toArray(value: $row);
			// Compared again: a store that ignored the filter must not hand an agent a colleague's call.
			if (($data['agentId'] ?? null) !== $agentId) {
				continue;
			}

			$call = (string)($data['callId'] ?? '') . '|' . (string)($data['sourceId'] ?? '');
			$kind = (string)($data['kind'] ?? '');
			$calls[$call][$kind] = $data;
		}

		return array_filter(
			$calls,
			static fn (array $events): bool => isset($events['ringing']) === true && array_intersect(self::CLOSING, array_keys($events)) === []
		);
	}//end eventsPerCall()
}//end class
