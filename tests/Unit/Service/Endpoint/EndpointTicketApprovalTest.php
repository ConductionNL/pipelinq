<?php

/**
 * Tests for EndpointTicketApproval.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Endpoint;

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointTicketApproval;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * An organisation approves only its own requests that wait for it: the
 * approval is filed in the conversation and the ticket resumes.
 */
class EndpointTicketApprovalTest extends TestCase {

	/**
	 * The register.
	 *
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $tickets;

	/**
	 * The lifecycle engine.
	 *
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tickets = $this->createMock(MainRegisterReader::class);
		$this->engine  = $this->createMock(TransitionEngine::class);
	}//end setUp()

	/**
	 * The service with one stored ticket.
	 *
	 * @param array<string, mixed>|null $ticket The ticket `r-1`, or null.
	 *
	 * @return EndpointTicketApproval
	 */
	private function service(?array $ticket): EndpointTicketApproval {
		$this->tickets->method('find')->willReturnCallback(
			static fn (string $schemaKey, string $id): ?array => ($schemaKey === 'ticket' && $id === 'r-1') ? $ticket : null
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-11T09:30:00+00:00'));

		return new EndpointTicketApproval($this->tickets, $this->engine, $time);
	}//end service()

	/**
	 * Scenario: A contact approves a ticket that waits for them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testARequestWaitingForTheCustomerIsApproved(): void {
		$order = [];
		$this->tickets->expects($this->once())->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id, ?string $organisation) use (&$order): array {
				$order[] = 'save';
				$this->assertSame('ticket', $schemaKey);
				$this->assertNull($id);
				$this->assertSame('org-uuid', $organisation);
				$this->assertSame(
					[
						'parentTicket' => 'r-1',
						'ticketType'   => 'interaction',
						'channel'      => 'portal',
						'direction'    => 'inbound',
						'status'       => 'new',
						'client'       => 'org-1',
						'title'        => 'Akkoord: Opslag uitbreiden naar 4 TB',
						'description'  => 'Akkoord gegeven.',
						'occurredAt'   => '2026-12-11T09:30:00+00:00',
						'portalSender' => 'Jij',
						'portalReadAt' => '2026-12-11T09:30:00+00:00',
					],
					$data
				);
				return ['id' => 'm-1'];
			}
		);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('r-1', 'resume', 'pipelinq')
			->willReturnCallback(
				static function () use (&$order) {
					$order[] = 'resume';
					return new \OCA\OpenRegister\Db\ObjectEntity();
				}
			);

		$ticket = [
			'ticketType' => 'request',
			'client'     => 'org-1',
			'status'     => 'awaiting_customer',
			'title'      => 'Opslag uitbreiden naar 4 TB',
			'@self'      => ['organisation' => 'org-uuid'],
		];
		$result = $this->service($ticket)->approve('org-1', 'r-1');

		$this->assertSame(['status' => 'approved', 'id' => 'r-1', 'approvedAt' => '2026-12-11T09:30:00+00:00'], $result);
		$this->assertSame(['save', 'resume'], $order);
	}//end testARequestWaitingForTheCustomerIsApproved()

	/**
	 * The approval carries the name of the request's reporter, and none when no name is known.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testTheApprovalNamesTheReporterWhenKnown(): void {
		$saved = [];
		$this->tickets->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id, ?string $organisation) use (&$saved): array {
				$saved[] = $data;
				return ['id' => 'm-1'];
			}
		);
		$this->engine->method('transitionAsSystem')->willReturn(new \OCA\OpenRegister\Db\ObjectEntity());
		$base = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', 'title' => 'Opslag'];

		$this->service($base + ['reporterName' => 'Fatima El-Amrani'])->approve('org-1', 'r-1');

		$this->assertSame('Fatima El-Amrani', $saved[0]['reporterName']);
	}//end testTheApprovalNamesTheReporterWhenKnown()

	/**
	 * Save the approval and keep what was saved.
	 *
	 * @param array<int, array<string, mixed>> $saved The saved messages, filled by reference.
	 *
	 * @return void
	 */
	private function keepSaved(array &$saved): void {
		$this->tickets->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id, ?string $organisation) use (&$saved): array {
				$saved[] = $data;
				return ['id' => 'm-1'];
			}
		);
		$this->engine->method('transitionAsSystem')->willReturn(new \OCA\OpenRegister\Db\ObjectEntity());
	}//end keepSaved()

	/**
	 * Scenario: The agreement names the person. The client's contact person linked to the portal subject
	 * names the agreement, ahead of the request's reporter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	public function testTheContactLinkedToThePortalSubjectNamesTheAgreement(): void {
		$saved = [];
		$this->keepSaved($saved);
		$this->tickets->expects($this->once())->method('findAll')
			->with('contact', ['portalSubject' => 'sub-fatima'])
			->willReturn([['name' => 'Fatima El-Amrani', 'client' => 'org-1', 'portalSubject' => 'sub-fatima']]);
		$base = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', 'title' => 'Opslag'];

		$result = $this->service($base + ['reporterName' => 'Jan Reporter'])->withSubject('sub-fatima')->approve('org-1', 'r-1');

		$this->assertSame('approved', $result['status']);
		$this->assertSame('Fatima El-Amrani', $saved[0]['reporterName']);
		$this->assertSame('2026-12-11T09:30:00+00:00', $saved[0]['occurredAt']);
	}//end testTheContactLinkedToThePortalSubjectNamesTheAgreement()

	/**
	 * A contact of another client with the same subject never names the agreement; the reporter does.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-the-agreement-names-the-person
	 */
	public function testAContactOfAnotherClientDoesNotNameTheAgreement(): void {
		$saved = [];
		$this->keepSaved($saved);
		$this->tickets->method('findAll')
			->willReturn([['name' => 'Someone Else', 'client' => 'org-2', 'portalSubject' => 'sub-fatima']]);
		$base = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', 'title' => 'Opslag'];

		$this->service($base + ['reporterName' => 'Jan Reporter'])->withSubject('sub-fatima')->approve('org-1', 'r-1');

		$this->assertSame('Jan Reporter', $saved[0]['reporterName']);
	}//end testAContactOfAnotherClientDoesNotNameTheAgreement()

	/**
	 * Scenario: No name is known. Without a linked contact and without a reporter the approval
	 * is still recorded, without a name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-no-name-is-known
	 */
	public function testAnUnresolvedNameStillRecordsTheApproval(): void {
		$saved = [];
		$this->keepSaved($saved);
		$this->tickets->method('findAll')->willReturn([]);
		$base = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', 'title' => 'Opslag'];

		$result = $this->service($base)->withSubject('sub-unknown')->approve('org-1', 'r-1');

		$this->assertSame('approved', $result['status']);
		$this->assertCount(1, $saved);
		$this->assertArrayNotHasKey('reporterName', $saved[0]);
	}//end testAnUnresolvedNameStillRecordsTheApproval()

	/**
	 * Without a subject reference no contact is looked up.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/approval-names-the-person/specs/portal-contribution/spec.md#scenario-no-name-is-known
	 */
	public function testWithoutASubjectNoContactIsLookedUp(): void {
		$saved = [];
		$this->keepSaved($saved);
		$this->tickets->expects($this->never())->method('findAll');
		$base = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', 'title' => 'Opslag'];

		$this->service($base)->approve('org-1', 'r-1');

		$this->assertArrayNotHasKey('reporterName', $saved[0]);
	}//end testWithoutASubjectNoContactIsLookedUp()

	/**
	 * A request without an organisation files the approval in the active one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testARequestWithoutOrganisationFilesInTheActiveOne(): void {
		$this->tickets->expects($this->once())->method('save')
			->with('ticket', $this->anything(), null, null)->willReturn([]);

		$result = $this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer', '@self' => ['organisation' => '']])
			->approve('org-1', 'r-1');

		$this->assertSame('approved', $result['status']);
	}//end testARequestWithoutOrganisationFilesInTheActiveOne()

	/**
	 * Another organisation's request, a complaint, a missing one or no claim: not found.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testOnlyTheCallersOwnRequestIsFound(): void {
		$this->tickets->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$waiting = ['ticketType' => 'request', 'client' => 'org-1', 'status' => 'awaiting_customer'];
		$service = $this->service($waiting);
		$this->assertSame(['status' => 'not_found'], $service->approve('org-2', 'r-1'));
		$this->assertSame(['status' => 'not_found'], $service->approve('', 'r-1'));
		$this->assertSame(['status' => 'not_found'], $service->approve('org-1', ''));
		$this->assertSame(['status' => 'not_found'], $service->approve('org-1', 'r-2'));
	}//end testOnlyTheCallersOwnRequestIsFound()

	/**
	 * A complaint is not a request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testAComplaintIsNotApprovedHere(): void {
		$this->tickets->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$this->assertSame(
			['status' => 'not_found'],
			$this->service(['ticketType' => 'complaint', 'client' => 'org-1', 'status' => 'awaiting_customer'])->approve('org-1', 'r-1')
		);
	}//end testAComplaintIsNotApprovedHere()

	/**
	 * A request that does not wait for the customer is refused, nothing written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-approves-a-request-that-waits-for-it
	 */
	public function testARequestThatDoesNotWaitIsRefused(): void {
		foreach (['new', 'in_progress', 'resolved', 'closed', 'completed', ''] as $status) {
			$this->setUp();
			$this->tickets->expects($this->never())->method('save');
			$this->engine->expects($this->never())->method('transitionAsSystem');
			$this->assertSame(
				['status' => 'not_open'],
				$this->service(['ticketType' => 'request', 'client' => 'org-1', 'status' => $status])->approve('org-1', 'r-1'),
				$status
			);
		}
	}//end testARequestThatDoesNotWaitIsRefused()
}//end class
