<?php

/**
 * Unit tests for SlaPolicyHistory.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Sla
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-a-policy-keeps-the-history-of-its-changes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaPolicyHistory;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Pipelinq\Service\Sla\SlaPolicyHistory::class)]
class SlaPolicyHistoryTest extends TestCase {

	/**
	 * A policy with a first-response and resolution target and one step.
	 *
	 * @param string $resolution The resolution duration.
	 *
	 * @return array<string, mixed> The policy.
	 */
	private function policy(string $resolution='PT40H'): array {
		return [
			'name'            => 'Standaard',
			'targets'         => [
				['kind' => 'firstResponse', 'duration' => 'PT4H', 'calendar' => 'business-hours'],
				['kind' => 'resolution', 'duration' => $resolution, 'calendar' => 'business-hours'],
			],
			'escalationChain' => [
				['triggerAt' => 0.8, 'notify' => 'team-lead', 'channel' => 'email'],
			],
		];
	}//end policy()

	/**
	 * A changed target duration is named by its kind with from and to.
	 *
	 * @return void
	 */
	public function testAChangedTargetIsNamedByItsKind(): void {
		$changes = (new SlaPolicyHistory())->changes(before: $this->policy(), after: $this->policy(resolution: 'PT32H'));

		$this->assertSame(expected: [['field' => 'resolution', 'from' => 'PT40H', 'to' => 'PT32H']], actual: $changes);
	}//end testAChangedTargetIsNamedByItsKind()

	/**
	 * A renamed policy, a new target and escalation steps added and removed are all listed.
	 *
	 * @return void
	 */
	public function testNameTargetsAndStepsAreListed(): void {
		$after = $this->policy();
		$after['name'] = 'Basis';
		$after['targets'][] = ['kind' => 'callback', 'duration' => 'PT2H', 'calendar' => '24x7'];
		$after['escalationChain'] = [['triggerAt' => 0.8, 'notify' => 'manager', 'channel' => 'email']];

		$changes = (new SlaPolicyHistory())->changes(before: $this->policy(), after: $after);

		$this->assertSame(
			expected: [
				['field' => 'name', 'from' => 'Standaard', 'to' => 'Basis'],
				['field' => 'callback', 'from' => '', 'to' => 'PT2H'],
				['field' => 'escalation', 'from' => 'team-lead@0.8', 'to' => ''],
				['field' => 'escalation', 'from' => '', 'to' => 'manager@0.8'],
			],
			actual: $changes
		);
	}//end testNameTargetsAndStepsAreListed()

	/**
	 * An unchanged policy, and malformed targets or steps, give no changes.
	 *
	 * @return void
	 */
	public function testNothingChangedGivesNoChanges(): void {
		$this->assertSame(expected: [], actual: (new SlaPolicyHistory())->changes(before: $this->policy(), after: $this->policy()));
		$this->assertSame(
			expected: [],
			actual: (new SlaPolicyHistory())->changes(
				before: ['targets' => 'x', 'escalationChain' => 'y'],
				after: ['targets' => [['duration' => 'PT1H'], 'x'], 'escalationChain' => [['triggerAt' => 1], 'x']]
			)
		);
	}//end testNothingChangedGivesNoChanges()

	/**
	 * Without a name in the submitted policy the stored name stands.
	 *
	 * @return void
	 */
	public function testAMissingNameKeepsTheStoredName(): void {
		$after = $this->policy();
		unset($after['name']);

		$this->assertSame(expected: [], actual: (new SlaPolicyHistory())->changes(before: $this->policy(), after: $after));
	}//end testAMissingNameKeepsTheStoredName()

	/**
	 * A name that is no text reads as empty, so replacing it is a rename from ''.
	 *
	 * @return void
	 */
	public function testANameThatIsNoTextReadsAsEmpty(): void {
		$before = $this->policy();
		$before['name'] = ['nl' => 'Standaard'];

		$this->assertSame(
			expected: [['field' => 'name', 'from' => '', 'to' => 'Standaard']],
			actual: (new SlaPolicyHistory())->changes(before: $before, after: $this->policy())
		);
	}//end testANameThatIsNoTextReadsAsEmpty()

	/**
	 * The new entry is appended after the stored ones with who, when, why and what.
	 *
	 * @return void
	 */
	public function testAppendAddsOneEntryAfterTheStoredHistory(): void {
		$before = $this->policy();
		$before['history'] = [['at' => '2026-06-03T10:00:00+00:00', 'actor' => 'anouk'], 'not an entry'];

		$history = (new SlaPolicyHistory())->append(
			before: $before,
			after: $this->policy(resolution: 'PT32H'),
			entry: ['at' => '2026-12-08T12:00:00+00:00', 'actor' => 'anouk', 'actorName' => 'Anouk Bakker', 'justification' => 'Nieuwe servicenormen']
		);

		$this->assertCount(expectedCount: 2, haystack: $history);
		$this->assertSame(expected: '2026-06-03T10:00:00+00:00', actual: $history[0]['at']);
		$this->assertSame(
			expected: [
				'at'            => '2026-12-08T12:00:00+00:00',
				'actor'         => 'anouk',
				'actorName'     => 'Anouk Bakker',
				'justification' => 'Nieuwe servicenormen',
				'changes'       => [['field' => 'resolution', 'from' => 'PT40H', 'to' => 'PT32H']],
			],
			actual: $history[1]
		);
	}//end testAppendAddsOneEntryAfterTheStoredHistory()

	/**
	 * Only the newest entries are kept; a stored history that is not a list starts afresh.
	 *
	 * @return void
	 */
	public function testAppendKeepsTheNewestEntries(): void {
		$before = ['history' => array_fill(0, SlaPolicyHistory::MAX_ENTRIES, ['at' => 'old'])];
		$entry  = ['at' => 'new', 'actor' => 'a', 'actorName' => 'A', 'justification' => 'r'];

		$history = (new SlaPolicyHistory())->append(before: $before, after: [], entry: $entry);

		$this->assertCount(expectedCount: SlaPolicyHistory::MAX_ENTRIES, haystack: $history);
		$this->assertSame(expected: 'new', actual: $history[(SlaPolicyHistory::MAX_ENTRIES - 1)]['at']);

		$bare = (new SlaPolicyHistory())->append(before: [], after: [], entry: []);
		$this->assertSame(
			expected: ['at' => '', 'actor' => '', 'actorName' => '', 'justification' => '', 'changes' => []],
			actual: $bare[0]
		);

		$fresh = (new SlaPolicyHistory())->append(before: ['history' => 'x'], after: [], entry: $entry);
		$this->assertCount(expectedCount: 1, haystack: $fresh);
	}//end testAppendKeepsTheNewestEntries()
}//end class
