<?php

/**
 * Pipelinq IncomingCallFinder.
 *
 * Answers one question for the incoming-call card: which call is on this
 * agent's line right now. It reads the contactmoment the telephony webhook
 * wrote, so it adds no store of its own.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Cti;

use OCA\Pipelinq\Kernel\Contracts\IncomingCallFinderInterface;
use OCA\Pipelinq\Service\CtiService;
use OCA\Pipelinq\Service\Calls\MirroredCallReader;
use OCA\Pipelinq\Service\TicketService;
use OCA\Pipelinq\Util\SerialisedToArray;
use Override;

/**
 * Finds the inbound call that is still open on an agent's line.
 *
 * With no telephony platform configured, or with the screen pop switched off,
 * it answers "not enabled" WITHOUT reading a single ticket: an install that
 * has no telephony pays nothing for the card.
 *
 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
 */
class IncomingCallFinder implements IncomingCallFinderInterface {
	use SerialisedToArray;

	/**
	 * A call older than this is not "incoming" any more, whatever its record
	 * says: an `ended` event that never arrived must not keep a card open.
	 */
	public const MAX_AGE_SECONDS = 7200;

	/**
	 * How many of the agent's newest telephone contactmoments are read.
	 */
	private const LOOKBACK = 5;

	/**
	 * Constructor.
	 *
	 * @param CtiService $ctiService Reads the telephony configuration.
	 * @param TicketService $ticketService Reads the contactmoments the webhook wrote.
	 * @param MirroredCallReader $mirror Reads the agent's open call from the call mirror.
	 * @param ScreenPopRecord|null $record Remembers what the configuration says, for the app page.
	 */
	public function __construct(
		private CtiService $ctiService,
		private TicketService $ticketService,
		private MirroredCallReader $mirror,
		private ?ScreenPopRecord $record = null,
	) {
	}//end __construct()

	/**
	 * The open inbound call on an agent's line, if there is one.
	 *
	 * @param string $userId The agent's Nextcloud uid.
	 * @param int|null $now Unix time to measure a call's age against; null is the clock.
	 *
	 * @return array{enabled: bool, delayMs: int, call: array<string, string>|null}
	 *
	 * @spec openspec/changes/archive/2026-11-28-screen-pop-incoming-call/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-incoming-call-card-also-shows-a-mirrored-call
	 */
	#[\Override]
	public function forAgent(string $userId, ?int $now = null): array {
		$config   = $this->ctiService->loadConfig();
		$this->record?->remember(config: $config);
		$mirrored = $this->mirror->isActive();
		if ($userId === '' || self::possibleUnder(config: $config, mirrored: $mirrored) === false) {
			return ['enabled' => false, 'delayMs' => 0, 'call' => null];
		}

		$scope      = new IncomingCallScope(userId: $userId, now: ($now ?? time()));
		$own        = $this->ownCall(platform: (string)($config['platform'] ?? ''), scope: $scope);
		$fromMirror = $this->mirroredCallWhen(active: $mirrored, scope: $scope);

		return [
			'enabled' => true,
			'delayMs' => max(0, (int)($config['screen_pop_delay_ms'] ?? 0)),
			'call' => $this->newer(own: $own, mirrored: $fromMirror),
		];
	}//end forAgent()

	/**
	 * The newest open inbound call on the agent's own telephony line, or null
	 * when no telephony platform is set up.
	 *
	 * @param string            $platform The configured telephony platform, '' for none.
	 * @param IncomingCallScope $scope    The agent and the time to measure against.
	 *
	 * @return array<string, string>|null The call.
	 */
	private function ownCall(string $platform, IncomingCallScope $scope): ?array {
		if ($platform === '') {
			return null;
		}

		$rows = $this->ticketService->findByType(
			ticketType: TicketService::TYPE_CONTACTMOMENT,
			extraFilters: ['assignee' => $scope->userId, 'channel' => 'telephony', 'direction' => 'inbound'],
			limit: self::LOOKBACK,
			sort: ['started_at' => 'desc'],
		);
		return $this->newestOpenCall(rows: $rows, scope: $scope);
	}//end ownCall()

	/**
	 * The agent's call from the call mirror, or null while the mirror is off.
	 *
	 * @param bool              $active Whether the call mirror is on.
	 * @param IncomingCallScope $scope  The agent and the time to measure against.
	 *
	 * @return array<string, string>|null The call.
	 */
	private function mirroredCallWhen(bool $active, IncomingCallScope $scope): ?array {
		if ($active === false) {
			return null;
		}

		return $this->mirroredCall(userId: $scope->userId, now: $scope->now);
	}//end mirroredCallWhen()

	/**
	 * Whether the screen pop can be on for any agent of this install.
	 *
	 * No telephony platform and no call mirror, or the screen pop switched
	 * off: then `forAgent()` answers "not enabled" to everyone. The page
	 * says so as it loads, so the card does not ask (perf-K1, 7 Dec 2026).
	 *
	 * @return bool False when no agent can get a screen pop.
	 *
	 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-the-incoming-call-card-opens-the-screen-pop-req-cti-012
	 */
	#[Override]
	public function isPossible(): bool {
		$config = $this->ctiService->loadConfig();
		$this->record?->remember(config: $config);

		return self::possibleUnder(config: $config, mirrored: $this->mirror->isActive());
	}//end isPossible()

	/**
	 * Whether a telephony configuration lets the screen pop be on.
	 *
	 * @param array<string, mixed> $config   The telephony configuration.
	 * @param bool                 $mirrored Whether the call mirror is active.
	 *
	 * @return bool True when a platform or the mirror is there and the screen pop is not switched off.
	 */
	private static function possibleUnder(array $config, bool $mirrored): bool {
		if ((string)($config['platform'] ?? '') === '' && $mirrored === false) {
			return false;
		}

		return ($config['screen_pop_enabled'] ?? true) !== false;
	}//end possibleUnder()

	/**
	 * The agent's open call from the call mirror, in the card's shape.
	 *
	 * A mirrored call has no contact moment in pipelinq, so `source` tells the
	 * card there is nothing to link the opened record to.
	 *
	 * @param string $userId The agent's user id.
	 * @param int $now Unix time.
	 *
	 * @return array<string, string>|null The call, or null.
	 */
	private function mirroredCall(string $userId, int $now): ?array {
		$call = $this->mirror->openCallFor(agentId: $userId, now: $now);
		if ($call === null) {
			return null;
		}

		return [
			'id' => $call['id'],
			'source' => 'mirror',
			'fromNumber' => $call['fromNumber'],
			'queueName' => '',
			'extension' => '',
			'startedAt' => $call['startedAt'],
			'answeredAt' => $call['answeredAt'],
		];
	}//end mirroredCall()

	/**
	 * The call that started last, of pipelinq's own and the mirrored one.
	 *
	 * @param array<string, string>|null $own The call from pipelinq's own telephony.
	 * @param array<string, string>|null $mirrored The call from the call mirror.
	 *
	 * @return array<string, string>|null The newer call, or null when there is none.
	 */
	private function newer(?array $own, ?array $mirrored): ?array {
		if ($own === null || $mirrored === null) {
			return ($own ?? $mirrored);
		}

		if (strtotime($mirrored['startedAt']) > strtotime($own['startedAt'])) {
			return $mirrored;
		}

		return $own;
	}//end newer()

	/**
	 * Pick the newest call that has not ended and is not stale.
	 *
	 * The rows are checked again here against the agent, the channel and the
	 * direction. A store that ignored one of the filters would otherwise show
	 * an agent a colleague's caller.
	 *
	 * @param array<int, mixed> $rows The rows the ticket service returned.
	 * @param IncomingCallScope $scope The agent and the current time.
	 *
	 * @return array<string, string>|null The call, or null when none is open.
	 */
	private function newestOpenCall(array $rows, IncomingCallScope $scope): ?array {
		$newest = null;
		$newestStart = 0;
		foreach ($rows as $row) {
			$data = $this->toArray(value: $row);
			$started = $this->freshOpenCallStart(data: $data, scope: $scope);
			if ($started === false || $started <= $newestStart) {
				continue;
			}

			$newestStart = $started;
			$newest = $this->callSummary(data: $data);
		}

		return $this->withCallId(call: $newest);
	}//end newestOpenCall()

	/**
	 * The start time of an open call of the user that is not too old, else false.
	 *
	 * @param array<string, mixed> $data The call data.
	 * @param IncomingCallScope $scope The agent and the current time.
	 *
	 * @return int|false The start timestamp, or false.
	 */
	private function freshOpenCallStart(array $data, IncomingCallScope $scope): int|false {
		$started = strtotime((string)($data['started_at'] ?? ''));
		if ($started === false || $this->isOpenCallOf(data: $data, userId: $scope->userId) === false) {
			return false;
		}

		if (($scope->now - $started) > self::MAX_AGE_SECONDS) {
			return false;
		}

		return $started;
	}//end freshOpenCallStart()

	/**
	 * The call fields the incoming-call banner shows.
	 *
	 * @param array<string, mixed> $data The call data.
	 *
	 * @return array<string, string> The call summary.
	 */
	private function callSummary(array $data): array {
		return [
			'id' => (string)($data['id'] ?? ($data['uuid'] ?? '')),
			'source' => 'pipelinq',
			'fromNumber' => (string)($data['from_number'] ?? ''),
			'queueName' => (string)($data['queue_name'] ?? ''),
			'extension' => (string)($data['cti_extension'] ?? ''),
			'startedAt' => (string)$data['started_at'],
			'answeredAt' => (string)($data['answered_at'] ?? ''),
		];
	}//end callSummary()

	/**
	 * The call when it has an id, else null.
	 *
	 * @param array<string, string>|null $call The call summary.
	 *
	 * @return array<string, string>|null The call.
	 */
	private function withCallId(array|null $call): array|null {
		if ($call === null || $call['id'] === '') {
			return null;
		}

		return $call;
	}//end withCallId()

	/**
	 * Whether a row is an inbound telephone call of this agent that has not ended.
	 *
	 * @param array<string, mixed> $data The row.
	 * @param string $userId The agent's uid.
	 *
	 * @return bool True when it is.
	 */
	private function isOpenCallOf(array $data, string $userId): bool {
		if (($data['assignee'] ?? '') !== $userId || ($data['direction'] ?? '') !== 'inbound') {
			return false;
		}

		if (($data['channel'] ?? '') !== 'telephony') {
			return false;
		}

		return (string)($data['ended_at'] ?? '') === '';
	}//end isOpenCallOf()
}//end class
