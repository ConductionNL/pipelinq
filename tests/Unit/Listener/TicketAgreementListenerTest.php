<?php

/**
 * Tests for TicketAgreementListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-reads-how-far-the-agreed-term-of-its-request-has-run
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Pipelinq\Listener\TicketAgreementListener;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A ticket keeps a client-safe summary of its agreed term, never the SLA envelope.
 */
class TicketAgreementListenerTest extends TestCase {

	/**
	 * The listener, with ticket schema '40'.
	 *
	 * @return TicketAgreementListener
	 */
	private function listener(): TicketAgreementListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (['ticket_schema' => '40'][$key] ?? $default)
		);

		return new TicketAgreementListener($config);
	}//end listener()

	/**
	 * An object entity of the given schema.
	 *
	 * @param string               $schema The schema id.
	 * @param array<string, mixed> $data   The object.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('t-1');
		$entity->setSchema($schema);
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * An slaStatus envelope with a first-response and a resolution target.
	 *
	 * @param string|null $pausedAt When the clock was paused, or null.
	 *
	 * @return array<string, mixed>
	 */
	private function slaStatus(?string $pausedAt): array {
		return [
			'policyId' => 'policy-uuid',
			'startedAt' => '2026-12-09T11:20:00+01:00',
			'pausedAt' => $pausedAt,
			'totalPausedMs' => 0,
			'currentEscalationLevel' => 1,
			'targets' => [
				['kind' => 'firstResponse', 'duration' => 'PT4H', 'dueAt' => '2026-12-09T15:20:00+01:00', 'consumedPercentage' => 100.0, 'status' => 'met', 'breachEventIds' => []],
				['kind' => 'resolution', 'duration' => 'P2D', 'dueAt' => '2026-12-11T11:20:00+01:00', 'consumedPercentage' => 55.4, 'status' => 'on-track', 'breachEventIds' => ['b-1']],
			],
		];
	}//end slaStatus()

	/**
	 * A paused ticket stores the resolution target's summary and nothing of the envelope.
	 *
	 * @return void
	 */
	public function testAPausedTicketKeepsTheResolutionSummary(): void {
		$stored = ['status' => 'in_progress', 'slaStatus' => $this->slaStatus(null)];
		$new    = ['status' => 'awaiting_customer', 'slaStatus' => $this->slaStatus('2026-12-14T16:12:00+01:00')];
		$event  = new ObjectUpdatingEvent($this->entity('40', $new), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(
			['agreement' => ['kind' => 'resolution', 'duration' => 'P2D', 'progress' => 55, 'paused' => true, 'state' => 'on-track']],
			$event->getModifiedData()
		);
		$this->assertStringNotContainsString('policy-uuid', (string)json_encode($event->getModifiedData()));
		$this->assertStringNotContainsString('b-1', (string)json_encode($event->getModifiedData()));
	}//end testAPausedTicketKeepsTheResolutionSummary()

	/**
	 * An envelope set by an earlier hook counts, and other modified data is kept.
	 *
	 * @return void
	 */
	public function testAnEnvelopeAnEarlierHookSetCounts(): void {
		$event = new ObjectCreatingEvent($this->entity('40', ['status' => 'new']));
		$event->setModifiedData(['slaStatus' => $this->slaStatus(null), 'reference' => 'PQ-1']);

		$this->listener()->handle($event);

		$data = $event->getModifiedData();
		$this->assertSame('PQ-1', $data['reference']);
		$this->assertSame(['kind' => 'resolution', 'duration' => 'P2D', 'progress' => 55, 'paused' => false, 'state' => 'on-track'], $data['agreement']);
	}//end testAnEnvelopeAnEarlierHookSetCounts()

	/**
	 * Without a policy or a dated target the summary is empty; odd values are bounded.
	 *
	 * @return void
	 */
	public function testSummaryEdges(): void {
		$this->assertSame([], TicketAgreementListener::summaryOf(null));
		$this->assertSame([], TicketAgreementListener::summaryOf(['policyId' => '', 'targets' => []]));
		$this->assertSame([], TicketAgreementListener::summaryOf(['policyId' => 'p', 'targets' => [['kind' => 'resolution']]]));
		$this->assertSame(
			['kind' => 'acknowledgement', 'duration' => 'PT1H', 'progress' => 100, 'paused' => false, 'state' => 'on-track'],
			TicketAgreementListener::summaryOf(['policyId' => 'p', 'targets' => [['kind' => 'acknowledgement', 'duration' => 'PT1H', 'dueAt' => 'x', 'consumedPercentage' => 140, 'status' => 'weird']]])
		);
	}//end testSummaryEdges()

	/**
	 * An empty pausedAt is not a pause, a negative progress reads 0, a known state is kept and a blank deadline adds no dueAt.
	 *
	 * @return void
	 */
	public function testSummaryLowerEdges(): void {
		$target = ['kind' => 'acknowledgement', 'dueAt' => 'x', 'consumedPercentage' => -5, 'status' => 'breached'];
		$status = ['policyId' => 'p', 'pausedAt' => '', 'targets' => [$target]];
		$summary = TicketAgreementListener::summaryOf(slaStatus: $status, deadline: '  ');

		$this->assertSame(
			expected: ['kind' => 'acknowledgement', 'duration' => '', 'progress' => 0, 'paused' => false, 'state' => 'breached'],
			actual: $summary
		);
	}//end testSummaryLowerEdges()

	/**
	 * The summary names the day the answer is due from the ticket's slaDeadline,
	 * and only a moment: no actor or engine field comes with it.
	 *
	 * @return void
	 */
	public function testTheSummaryNamesWhenTheAnswerIsDue(): void {
		$event = new ObjectCreatingEvent(
			$this->entity('40', ['status' => 'in_progress', 'slaStatus' => $this->slaStatus(null), 'slaDeadline' => ' 2026-12-11T17:00:00+01:00 '])
		);

		$this->listener()->handle($event);

		$this->assertSame(
			['kind' => 'resolution', 'duration' => 'P2D', 'progress' => 55, 'paused' => false, 'state' => 'on-track', 'dueAt' => '2026-12-11T17:00:00+01:00'],
			$event->getModifiedData()['agreement']
		);
		$this->assertArrayNotHasKey('dueAt', TicketAgreementListener::summaryOf($this->slaStatus(null), ''));
		$this->assertArrayNotHasKey('dueAt', TicketAgreementListener::summaryOf($this->slaStatus(null), 42));
		$this->assertSame([], TicketAgreementListener::summaryOf(null, '2026-12-11T17:00:00+01:00'));
	}//end testTheSummaryNamesWhenTheAnswerIsDue()

	/**
	 * A ticket that loses its policy clears the summary.
	 *
	 * @return void
	 */
	public function testLosingThePolicyClearsTheSummary(): void {
		$stored = ['agreement' => ['kind' => 'resolution', 'duration' => 'P2D', 'progress' => 10, 'paused' => false, 'state' => 'on-track']];
		$event  = new ObjectUpdatingEvent($this->entity('40', $stored), $this->entity('40', $stored));

		$this->listener()->handle($event);

		$this->assertSame(['agreement' => []], $event->getModifiedData());
	}//end testLosingThePolicyClearsTheSummary()

	/**
	 * Nothing is written when the summary holds, for other schemas, or other events.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWhenNothingChanges(): void {
		$sla    = $this->slaStatus(null);
		$stored = ['slaStatus' => $sla, 'agreement' => TicketAgreementListener::summaryOf($sla)];
		foreach ([
			new ObjectUpdatingEvent($this->entity('40', array_merge($stored, ['title' => 'Nieuw'])), $this->entity('40', $stored)),
			new ObjectCreatingEvent($this->entity('40', ['title' => 'Vraag'])),
			new ObjectCreatingEvent($this->entity('41', ['slaStatus' => $sla])),
		] as $event) {
			$this->listener()->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->listener()->handle(new Event());
		$this->addToAssertionCount(1);
	}//end testNothingIsWrittenWhenNothingChanges()
}//end class
