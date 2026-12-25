<?php

/**
 * Unit tests for SlaPolicyChange.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Service\Sla\SlaPolicyChange;
use OCA\Pipelinq\Service\Sla\SlaPolicyHistory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The operation and justification of an SLA policy write.
 */
#[CoversClass(SlaPolicyChange::class)]
#[UsesClass(SlaPolicyHistory::class)]
class SlaPolicyChangeTest extends TestCase {

	/**
	 * Without an id the write is a create; with one it is an update.
	 *
	 * @return void
	 */
	public function testTheIdDecidesTheAction(): void {
		$this->assertSame(expected: 'create', actual: (new SlaPolicyChange(payload: [], register: 'r', schema: 's'))->action());
		$this->assertSame(expected: 'update', actual: (new SlaPolicyChange(payload: [], register: 'r', schema: 's', id: 'p1'))->action());
	}//end testTheIdDecidesTheAction()

	/**
	 * The justification is read from the payload, empty when it carries none.
	 *
	 * @return void
	 */
	public function testTheJustificationComesFromThePayload(): void {
		$change = new SlaPolicyChange(payload: ['justification' => 'audit'], register: 'r', schema: 's');
		$this->assertSame(expected: 'audit', actual: $change->justification());
		$this->assertSame(expected: '', actual: (new SlaPolicyChange(payload: [], register: 'r', schema: 's'))->justification());
	}//end testTheJustificationComesFromThePayload()

	/**
	 * The audit context carries the action, actor, justification, both sides and a timestamp.
	 *
	 * @return void
	 */
	public function testTheAuditContext(): void {
		$change = new SlaPolicyChange(payload: ['justification' => 'audit', 'name' => 'new'], register: 'r', schema: 's', id: 'p1');

		$context = $change->auditContext(actorId: 'anouk', before: ['name' => 'old']);
		$timestamp = $context['timestamp'];
		unset($context['timestamp']);

		$this->assertSame(
			expected: [
				'action' => 'update',
				'actor' => 'anouk',
				'justification' => 'audit',
				'before' => ['name' => 'old'],
				'after' => ['justification' => 'audit', 'name' => 'new'],
			],
			actual: $context
		);
		$this->assertNotFalse(condition: \DateTimeImmutable::createFromFormat(format: \DateTimeInterface::ATOM, datetime: $timestamp));
	}//end testTheAuditContext()
	/**
	 * Scenarios "An update records what changed and why" and "A client cannot
	 * write the history": saving PT40H -> PT32H with a justification stores the
	 * previous history plus exactly one server-written entry, whatever history
	 * the client sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sla-engine-and-escalation/spec.md
	 */
	public function testASaveAppendsOneServerEntryAndIgnoresAClientHistory(): void {
		$targets = static fn (string $resolution): array => [
			['kind' => 'firstResponse', 'duration' => 'PT4H', 'calendar' => 'business-hours'],
			['kind' => 'resolution', 'duration' => $resolution, 'calendar' => 'business-hours'],
		];
		$earlier = ['at' => '2026-06-03T10:00:00+00:00', 'actor' => 'jan', 'actorName' => 'Jan', 'justification' => 'Start', 'changes' => []];
		$before = ['name' => 'Standaard', 'targets' => $targets('PT40H'), 'history' => [$earlier]];
		$payload = [
			'name' => 'Standaard',
			'targets' => $targets('PT32H'),
			'justification' => 'Nieuwe servicenormen',
			'history' => [['actor' => 'mallory', 'justification' => 'forged']],
		];

		$policy = (new SlaPolicyChange(payload: $payload, register: 'r', schema: 's', id: 'p1'))
			->withHistory(before: $before, actorId: 'anouk', actorName: 'Anouk Bakker');

		$this->assertCount(expectedCount: 2, haystack: $policy['history']);
		$this->assertSame(expected: $earlier, actual: $policy['history'][0]);
		$newest = $policy['history'][1];
		$this->assertSame(expected: 'anouk', actual: $newest['actor']);
		$this->assertSame(expected: 'Anouk Bakker', actual: $newest['actorName']);
		$this->assertSame(expected: 'Nieuwe servicenormen', actual: $newest['justification']);
		$this->assertSame(expected: [['field' => 'resolution', 'from' => 'PT40H', 'to' => 'PT32H']], actual: $newest['changes']);
		$this->assertNotFalse(condition: \DateTimeImmutable::createFromFormat(format: \DateTimeInterface::ATOM, datetime: $newest['at']));
		$this->assertNotContains(needle: 'mallory', haystack: array_column($policy['history'], 'actor'));
	}//end testASaveAppendsOneServerEntryAndIgnoresAClientHistory()
}//end class
