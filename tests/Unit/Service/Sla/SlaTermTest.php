<?php

/**
 * Tests for SlaTerm: which kinds are tracked and which target is the answer term.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Sla;

use OCA\Pipelinq\Kernel\Contracts\SlaEngineServiceInterface;
use OCA\Pipelinq\Service\Sla\SlaTerm;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/request-term-note/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */
class SlaTermTest extends TestCase {

	/**
	 * The rules with an engine that is never asked.
	 *
	 * @return SlaTerm
	 */
	private function terms(): SlaTerm {
		return new SlaTerm(engine: $this->createMock(originalClassName: SlaEngineServiceInterface::class));
	}//end terms()

	/**
	 * Only a request is tracked by policy.
	 *
	 * @return void
	 */
	public function testOnlyARequestIsTrackedByPolicy(): void {
		$this->assertSame(expected: 'request', actual: $this->terms()->slaTypeOf(ticketType: 'request'));
		$this->assertNull(actual: $this->terms()->slaTypeOf(ticketType: 'complaint'));
		$this->assertNull(actual: $this->terms()->slaTypeOf(ticketType: 'melding'));
		$this->assertNull(actual: $this->terms()->slaTypeOf(ticketType: 'interaction'));
	}//end testOnlyARequestIsTrackedByPolicy()

	/**
	 * Resolution is the answer term before first response and acknowledgement.
	 *
	 * @return void
	 */
	public function testResolutionIsTheAnswerTerm(): void {
		$term = $this->terms()->termOf(
			policy: ['name' => 'Verzoeken'],
			targets: [
				['kind' => 'acknowledgement', 'duration' => 'PT4H', 'calendar' => 'business', 'dueAt' => '2026-10-07T13:00:00+00:00'],
				['kind' => 'resolution', 'duration' => 'P2D', 'calendar' => 'business', 'dueAt' => '2026-10-09T09:00:00+00:00'],
				['kind' => 'firstResponse', 'duration' => 'P1D', 'calendar' => 'business', 'dueAt' => '2026-10-08T09:00:00+00:00'],
			]
		);
		$this->assertSame(
			expected: ['policy' => 'Verzoeken', 'kind' => 'resolution', 'duration' => 'P2D', 'calendar' => 'business', 'dueAt' => '2026-10-09T09:00:00+00:00'],
			actual: $term
		);
	}//end testResolutionIsTheAnswerTerm()

	/**
	 * Without an answer kind the first dated target is the term.
	 *
	 * @return void
	 */
	public function testOtherwiseTheFirstDatedTarget(): void {
		$term = $this->terms()->termOf(
			policy: [],
			targets: [
				['kind' => 'callback', 'duration' => 'P1D', 'calendar' => '24x7', 'dueAt' => ''],
				['kind' => 'callback', 'duration' => 'P3D', 'calendar' => '24x7', 'dueAt' => '2026-10-10T09:00:00+00:00'],
				'not a target',
			]
		);
		$this->assertSame(expected: 'P3D', actual: $term['duration']);
		$this->assertSame(expected: '', actual: $term['policy']);
	}//end testOtherwiseTheFirstDatedTarget()

	/**
	 * A policy without dated targets has no term.
	 *
	 * @return void
	 */
	public function testNoTargetNoTerm(): void {
		$this->assertNull(actual: $this->terms()->termOf(policy: ['name' => 'Leeg'], targets: []));
	}//end testNoTargetNoTerm()
}//end class
