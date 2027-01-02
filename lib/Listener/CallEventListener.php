<?php

/**
 * Pipelinq CallEventListener.
 *
 * Mirrors a call that another app's telephony adapter reports.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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

namespace OCA\Pipelinq\Listener;

use OCA\Pipelinq\Kernel\Contracts\CallMirrorInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hands integriq's call event to the call mirror.
 *
 * The telephony adapter lives in integriq, which dispatches one typed event
 * per call event (`CtiEventIntake::dispatchFor()`). Both apps run in the same
 * Nextcloud, so the event arrives in process: no webhook, no shared secret and
 * no subscription to provision. What the event says still comes from a
 * telephony platform's webhook, so the mirror trusts none of it: it checks
 * every field and writes as the background service account. The event class is named as a plain string and
 * read by its public properties, so pipelinq loads without integriq and
 * nothing fires when it is absent.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
class CallEventListener implements IEventListener {
	/**
	 * Klantinteracties `codeSoortObjectId` values per identifier kind.
	 */
	private const SOORT = [
		'bsn' => 'bsn',
		'kvk' => 'kvk',
		'kvk_nummer' => 'kvk',
		'kvknummer' => 'kvk',
	];

	/**
	 * Integriq's call event. A plain string, never imported.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\Integriq\Event\CallEvent';

	/**
	 * Constructor.
	 *
	 * @param CallMirrorInterface $mirror The call mirror.
	 * @param LoggerInterface $logger Logger. A caller's number MUST NOT be written here.
	 *
	 * @spec exclude constructor wiring only; it makes no decision a requirement can describe
	 */
	public function __construct(
		private readonly CallMirrorInterface $mirror,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mirror one call event. Never throws: a failed mirror must not turn a
	 * call that really happened into an error back to the telephony platform.
	 *
	 * @param Event $event Integriq's call event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	#[Override]
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT) === false) {
			return;
		}

		try {
			$this->mirror->mirror(call: $this->callOf(event: $event));
		} catch (Throwable $e) {
			$this->logger->error('CallEventListener: a call event is not mirrored', ['exception' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The call record the mirror takes, read from the event's public fields.
	 *
	 * @param Event $event Integriq's call event.
	 *
	 * @return array<string, mixed> The call.
	 */
	private function callOf(Event $event): array {
		$fields = get_object_vars($event);
		$caller = ($fields['caller'] ?? null);

		return [
			'callId' => ($fields['callId'] ?? ''),
			'kind' => ($fields['kind'] ?? ''),
			'sourceId' => ($fields['sourceId'] ?? ''),
			'callerNumber' => ($fields['callerNumber'] ?? ''),
			'callerName' => $this->nameOf(caller: $caller),
			'callerIdentifiers' => $this->identifiersOf(caller: $caller),
			'openCases' => ($fields['openCases'] ?? []),
			'agentId' => ($fields['agentId'] ?? ''),
			'at' => ($fields['at'] ?? ''),
			'durationSeconds' => ($fields['durationSeconds'] ?? 0),
		];
	}//end callOf()

	/**
	 * The name to show for the party integriq resolved, or '' for an unknown caller.
	 *
	 * @param mixed $caller The resolved party, or null.
	 *
	 * @return string The name.
	 */
	private function nameOf(mixed $caller): string {
		if (is_array($caller) === false) {
			return '';
		}

		foreach (['naam', 'name', 'volledigeNaam', 'displayName'] as $key) {
			if (is_string($caller[$key] ?? null) === true && trim($caller[$key]) !== '') {
				return trim($caller[$key]);
			}
		}

		return '';
	}//end nameOf()

	/**
	 * The BSN and KVK numbers of the party integriq resolved, for the "Elsewhere" match only.
	 *
	 * Reads Klantinteracties `partijIdentificatoren`, nested
	 * (`partijIdentificator.codeSoortObjectId` / `objectId`) or flat. An entry
	 * without a kind counts by its shape: nine digits is a BSN, eight a KVK
	 * number. Any other kind is not asked for. The mirror stores none of them.
	 *
	 * @param mixed $caller The resolved party, or null.
	 *
	 * @return array<int, array{kind: string, value: string}>
	 *
	 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
	 */
	private function identifiersOf(mixed $caller): array {
		$entries = [];
		if (is_array($caller) === true && is_array($caller['partijIdentificatoren'] ?? null) === true) {
			$entries = $caller['partijIdentificatoren'];
		}

		$found = [];
		foreach ($entries as $entry) {
			$identifier = $this->identifierOf(entry: $entry);
			if ($identifier !== null) {
				$found[$identifier['kind'] . ':' . $identifier['value']] = $identifier;
			}
		}

		return array_values($found);
	}//end identifiersOf()

	/**
	 * One identifier of a `partijIdentificatoren` entry, or null.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return array{kind: string, value: string}|null
	 */
	private function identifierOf(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$inner = $entry;
		if (is_array($entry['partijIdentificator'] ?? null) === true) {
			$inner = $entry['partijIdentificator'];
		}

		$value = ($inner['objectId'] ?? null);
		if (is_string($value) === false || preg_match('/^[0-9]{8,9}$/', $value) !== 1) {
			return null;
		}

		$kind = $this->kindOf(soort: ($inner['codeSoortObjectId'] ?? ''), value: $value);
		if ($kind === null) {
			return null;
		}

		return ['kind' => $kind, 'value' => $value];
	}//end identifierOf()

	/**
	 * The identifier kind of a `codeSoortObjectId`, or by the value's shape when it names none.
	 *
	 * @param mixed $soort The `codeSoortObjectId`.
	 * @param string $value The digits.
	 *
	 * @return string|null bsn, kvk, or null for a kind pipelinq does not ask for.
	 */
	private function kindOf(mixed $soort, string $value): ?string {
		$named = '';
		if (is_string($soort) === true) {
			$named = strtolower(trim($soort));
		}

		if ($named !== '') {
			return (self::SOORT[$named] ?? null);
		}

		if (strlen($value) === 9) {
			return 'bsn';
		}

		return 'kvk';
	}//end kindOf()
}//end class
