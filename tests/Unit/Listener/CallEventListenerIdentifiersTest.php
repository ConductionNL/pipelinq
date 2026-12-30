<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Integriq\Event\CallEvent;
use OCA\Pipelinq\Kernel\Contracts\CallMirrorInterface;
use OCA\Pipelinq\Listener\CallEventListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use PHPUnit\Framework\Attributes\CoversClass;

// Declares nothing when integriq's real class is there; needed under the bare bootstrap.
require_once __DIR__ . '/../../Stubs/Integriq/Event/CallEvent.php';

/**
 * The BSN and KVK numbers the listener hands on for the "Elsewhere" match.
 *
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
#[CoversClass(\OCA\Pipelinq\Listener\CallEventListener::class)]
class CallEventListenerIdentifiersTest extends TestCase {

	/**
	 * The identifiers the mirror receives for a call from this party.
	 *
	 * @param array<string, mixed>|null $caller The resolved party.
	 *
	 * @return mixed
	 */
	private function identifiersHandedFor(?array $caller): mixed {
		$handed = null;
		$mirror = $this->createMock(originalClassName: CallMirrorInterface::class);
		$mirror->method('mirror')->willReturnCallback(
			function (array $call) use (&$handed): string {
				$handed = $call;
				return 'row-1';
			}
		);

		$event = new CallEvent(
			kind: 'ringing',
			callId: '42',
			callerNumber: '+31612345678',
			caller: $caller,
			openCases: [],
			agentId: '',
			sourceId: 'source-1',
			at: ''
		);
		(new CallEventListener(mirror: $mirror, logger: new NullLogger()))->handle(event: $event);

		return ($handed['callerIdentifiers'] ?? null);
	}//end identifiersHandedFor()

	/**
	 * Nested and flat entries are read; other kinds and malformed entries are not asked for.
	 *
	 * @return void
	 */
	public function testTheIdentifiersOfAResolvedParty(): void {
		$caller = [
			'naam' => 'Sanne de Vries',
			'partijIdentificatoren' => [
				['partijIdentificator' => ['codeSoortObjectId' => 'bsn', 'objectId' => '999993653']],
				['partijIdentificator' => ['codeSoortObjectId' => 'kvk_nummer', 'objectId' => '12345678']],
				['partijIdentificator' => ['codeSoortObjectId' => 'vestigingsnummer', 'objectId' => '000012345678']],
				['partijIdentificator' => ['codeSoortObjectId' => 'rsin', 'objectId' => '123456789']],
				['objectId' => '123456782'],
				['objectId' => '87654321'],
				['objectId' => '12-34'],
				['objectId' => 123456782],
				['objectId' => '999993653', 'codeSoortObjectId' => 'BSN'],
				'garbage',
			],
		];

		$expected = [
			['kind' => 'bsn', 'value' => '999993653'],
			['kind' => 'kvk', 'value' => '12345678'],
			['kind' => 'bsn', 'value' => '123456782'],
			['kind' => 'kvk', 'value' => '87654321'],
		];
		$this->assertSame(expected: $expected, actual: $this->identifiersHandedFor(caller: $caller));
	}//end testTheIdentifiersOfAResolvedParty()

	/**
	 * An unknown caller, or a party without identifiers, hands on none.
	 *
	 * @return void
	 */
	public function testNoPartyHasNoIdentifiers(): void {
		$this->assertSame(expected: [], actual: $this->identifiersHandedFor(caller: null));
		$this->assertSame(expected: [], actual: $this->identifiersHandedFor(caller: ['naam' => 'x']));
		$this->assertSame(expected: [], actual: $this->identifiersHandedFor(caller: ['partijIdentificatoren' => 'nope']));
	}//end testNoPartyHasNoIdentifiers()
}//end class
