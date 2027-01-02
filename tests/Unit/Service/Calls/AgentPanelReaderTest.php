<?php

/**
 * The agent panel's answer for one agent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-panel-shows-the-caller-and-their-open-items
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\Pipelinq\Service\Calls\AgentPanelReader;
use OCA\Pipelinq\Service\Calls\CallerResolver;
use OCA\Pipelinq\Service\Calls\MirroredCallReader;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Which call the panel focuses, and that the caller is looked up as the agent.
 */
#[CoversClass(\OCA\Pipelinq\Service\Calls\AgentPanelReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\Calls\AgentPanelRows::class)]
class AgentPanelReaderTest extends TestCase {
	/**
	 * One open call as MirroredCallReader::openCallsFor() answers it.
	 *
	 * @param string $callId The call id.
	 * @param string $number The caller's number.
	 *
	 * @return array<string, mixed> The call.
	 */
	private static function call(string $callId, string $number): array {
		return [
			'id' => 'row-' . $callId,
			'callId' => $callId,
			'fromNumber' => $number,
			'callerName' => '',
			'startedAt' => '2026-12-04T01:00:00Z',
			'answeredAt' => '',
			'openCases' => [],
			'elsewhere' => [],
		];
	}//end call()

	/**
	 * The reader over a mirror that holds these calls.
	 *
	 * @param array<int, array<string, mixed>> $calls The agent's open calls, newest first.
	 * @param CallerResolver $resolver The resolver.
	 * @param bool $active Whether calls are mirrored at all.
	 *
	 * @return AgentPanelReader The reader.
	 */
	private function reader(array $calls, CallerResolver $resolver, bool $active = true): AgentPanelReader {
		$mirror = $this->createMock(MirroredCallReader::class);
		$mirror->method('isActive')->willReturn($active);
		$mirror->method('openCallsFor')->willReturnCallback(fn (mixed ...$args) => ($this->assertSame(['noor'], array_slice($args, 0, count(['noor']))) ?? $calls));

		return new AgentPanelReader($mirror, $resolver);
	}//end reader()

	/**
	 * Without a callId the newest call is focused, and its number is looked up as the signed-in agent.
	 *
	 * @return void
	 */
	public function testTheNewestCallIsFocusedAndLookedUpAsTheAgent(): void {
		$match = [['type' => 'client', 'id' => 'c1', 'name' => 'Sanne de Vries', 'openTickets' => []]];
		$resolver = $this->createMock(CallerResolver::class);
		$resolver->expects($this->once())->method('inPipelinqForSignedInUser')->with('+31612345678')->willReturn($match);

		$answer = $this->reader(calls: [self::call('42', '+31612345678'), self::call('41', '+31301234567')], resolver: $resolver)->forAgent(userId: 'noor');

		$this->assertTrue($answer['enabled']);
		$this->assertSame(['42', '41'], array_column($answer['calls'], 'callId'));
		$this->assertSame(['callId', 'fromNumber', 'startedAt'], array_keys($answer['calls'][0]), 'The list carries no caller data.');
		$this->assertSame('42', $answer['call']['callId']);
		$this->assertSame($match, $answer['call']['inPipelinq']);
		$this->assertSame(['caller', 'items'], array_keys($answer['panel']));
	}//end testTheNewestCallIsFocusedAndLookedUpAsTheAgent()

	/**
	 * A callId that names one of the agent's calls focuses it, whichever is newer; an unknown one focuses the newest.
	 *
	 * @return void
	 */
	public function testACallIdFocusesThatCall(): void {
		$resolver = $this->createMock(CallerResolver::class);
		$resolver->method('inPipelinqForSignedInUser')->willReturn([]);
		$calls = [self::call('42', '+31612345678'), self::call('41', '+31301234567')];

		$this->assertSame('41', $this->reader(calls: $calls, resolver: $resolver)->forAgent(userId: 'noor', callId: '41')['call']['callId']);
		$this->assertSame('42', $this->reader(calls: $calls, resolver: $resolver)->forAgent(userId: 'noor', callId: 'someone-elses')['call']['callId']);
	}//end testACallIdFocusesThatCall()

	/**
	 * No call, and no mirror at all, answer without a call and without a lookup.
	 *
	 * @return void
	 */
	public function testNoCallAndNoMirrorAnswerWithoutACall(): void {
		$resolver = $this->createMock(CallerResolver::class);
		$resolver->expects($this->never())->method('inPipelinqForSignedInUser');

		$idle = $this->reader(calls: [], resolver: $resolver)->forAgent(userId: 'noor');
		$off  = $this->reader(calls: [], resolver: $resolver, active: false)->forAgent(userId: 'noor');

		$this->assertSame(['enabled' => true, 'calls' => [], 'call' => null], array_diff_key($idle, ['panel' => 1]));
		$this->assertSame(['enabled' => false, 'calls' => [], 'call' => null], array_diff_key($off, ['panel' => 1]));
		$this->assertSame('No active call. The panel fills when a call comes in.', $idle['panel']['caller']['name']);
		$this->assertSame('Calls are not mirrored on this instance, so the panel has nothing to show.', $off['panel']['caller']['name']);
		$this->assertSame([], $idle['panel']['items']);
	}//end testNoCallAndNoMirrorAnswerWithoutACall()
}//end class
