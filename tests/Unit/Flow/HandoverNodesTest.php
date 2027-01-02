<?php

/**
 * The flow nodes the declared hand-over actions run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-to-case-conversion-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\Pipelinq\Flow\ConvertRequestToCaseNode;
use OCA\Pipelinq\Flow\ConvertTicketToRequestNode;
use OCA\Pipelinq\Flow\SendContractToInvoicingNode;
use OCA\Pipelinq\Kernel\Contracts\MainRegisterReaderInterface;
use OCA\Pipelinq\Kernel\Contracts\WooRequestConversionServiceInterface;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ConvertRequestToCaseNode and SendContractToInvoicingNode.
 */
class HandoverNodesTest extends TestCase {

	/**
	 * The hand-over service double.
	 *
	 * @var SemanticHandover&MockObject
	 */
	private SemanticHandover $handover;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
	}//end setUp()

	/**
	 * A privilege check for a privileged colleague, or one that refuses.
	 *
	 * @param bool   $privileged Whether the person holds the CRM privilege.
	 * @param string $uid        The person's id ('' for nobody).
	 *
	 * @return CrmPrivilegeCheck
	 */
	private function privilege(bool $privileged=true, string $uid='medewerker-3'): CrmPrivilegeCheck {
		$check = $this->createStub(CrmPrivilegeCheck::class);
		$check->method('refusal')->willReturn($privileged === true ? null : new JSONResponse(['error' => 'Forbidden'], 403));
		$check->method('actingUserId')->willReturn($uid);

		return $check;
	}//end privilege()

	/**
	 * Run a call and return the message it fails with.
	 *
	 * @param callable $call The call.
	 *
	 * @return string
	 */
	private function failure(callable $call): string {
		try {
			$call();
		} catch (RuntimeException $e) {
			return $e->getMessage();
		}

		self::fail('Expected the step to fail.');
	}//end failure()

	/**
	 * The request is converted with the action's inputs and the item leaves with its case reference.
	 *
	 * @return void
	 */
	public function testConvertPassesTheInputsAndCarriesTheCaseReference(): void {
		$this->handover = $this->createMock(SemanticHandover::class);
		$request = ['ticketType' => 'request', 'status' => 'in_progress', 'title' => 'Vergunning dakkapel'];
		$this->handover->expects(self::once())->method('loadRequestTicket')->with('req-1')->willReturn($request);
		$this->handover->expects(self::once())->method('convert')
			->with('req-1', $request, '0c6d5c7e-36c4-4a6e-9f4d-0d0a7b1c2e3f', true, true)
			->willReturn(['status' => 200, 'body' => ['status' => 'converted', 'caseReference' => 'case-9']]);
		$node = new ConvertRequestToCaseNode($this->handover, $this->privilege(), $this->createStub(IL10N::class), $this->createStub(IURLGenerator::class));

		$out = $node->execute(new FlowNodeCall(
			items: [['json' => ['@self' => ['id' => 'req-1']]]],
			context: ['inputs' => ['caseType' => '0c6d5c7e-36c4-4a6e-9f4d-0d0a7b1c2e3f', 'keepOpen' => true, 'informCustomer' => 'true']]
		));

		self::assertSame('case-9', $out[0]['json']['caseReference']);
	}//end testConvertPassesTheInputsAndCarriesTheCaseReference()

	/**
	 * Without the privilege, for another subtype, or when the hand-over refuses, the step fails with the reason.
	 *
	 * @return void
	 */
	public function testConvertFailsTheStepWithTheReason(): void {
		$this->handover = $this->createMock(SemanticHandover::class);
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'req-1']]]]);
		$l10n = $this->createStub(IL10N::class);
		$urls = $this->createStub(IURLGenerator::class);

		$this->handover->expects(self::never())->method('convert');
		$refused = new ConvertRequestToCaseNode($this->handover, $this->privilege(privileged: false), $l10n, $urls);
		self::assertSame('Only a CRM colleague can convert a request to a case.', $this->failure(fn () => $refused->execute($call)));

		$absent = $this->createStub(SemanticHandover::class);
		$absent->method('loadRequestTicket')->willReturn(null);
		$node = new ConvertRequestToCaseNode($absent, $this->privilege(), $l10n, $urls);
		self::assertSame('not-found', $this->failure(fn () => $node->execute($call)));

		$closed = $this->createStub(SemanticHandover::class);
		$closed->method('loadRequestTicket')->willReturn(['status' => 'closed']);
		$closed->method('convert')->willReturn(['status' => 409, 'body' => ['status' => 'invalid-status', 'message' => 'Conversion is only available from in_progress.']]);
		$node = new ConvertRequestToCaseNode($closed, $this->privilege(), $l10n, $urls);
		self::assertSame('Conversion is only available from in_progress.', $this->failure(fn () => $node->execute($call)));
	}//end testConvertFailsTheStepWithTheReason()

	/**
	 * The owner's running contract is sent and the item leaves with its invoice reference.
	 *
	 * @return void
	 */
	public function testInvoicingSendsAndCarriesTheInvoiceReference(): void {
		$this->handover = $this->createMock(SemanticHandover::class);
		$contract = ['status' => 'active', 'ownerId' => 'medewerker-3'];
		$this->handover->expects(self::once())->method('loadContract')->with('con-1')->willReturn($contract);
		$this->handover->expects(self::once())->method('mayActOnContract')->with('medewerker-3', $contract)->willReturn(true);
		$this->handover->expects(self::once())->method('invoice')->with('con-1', 'medewerker-3', $contract)
			->willReturn(['status' => 200, 'body' => ['status' => 'sent', 'invoiceReference' => 'inv-4']]);
		$node = new SendContractToInvoicingNode($this->handover, $this->privilege(), $this->createStub(IL10N::class), $this->createStub(IURLGenerator::class));

		$out = $node->execute(new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'con-1']]]]));

		self::assertSame('inv-4', $out[0]['json']['invoiceReference']);
	}//end testInvoicingSendsAndCarriesTheInvoiceReference()

	/**
	 * Someone else's contract is refused before the status gate; nobody signed in is refused at once.
	 *
	 * @return void
	 */
	public function testInvoicingAuthorisesFirst(): void {
		$this->handover = $this->createMock(SemanticHandover::class);
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'con-1']]]]);
		$this->handover->method('loadContract')->willReturn(['status' => 'draft', 'ownerId' => 'iemand-anders']);
		$this->handover->method('mayActOnContract')->willReturn(false);
		$this->handover->expects(self::never())->method('invoice');
		$l10n = $this->createStub(IL10N::class);
		$urls = $this->createStub(IURLGenerator::class);

		self::assertSame('forbidden', $this->failure(fn () => (new SendContractToInvoicingNode($this->handover, $this->privilege(), $l10n, $urls))->execute($call)));
		self::assertSame('unauthorized', $this->failure(fn () => (new SendContractToInvoicingNode($this->handover, $this->privilege(uid: ''), $l10n, $urls))->execute($call)));
	}//end testInvoicingAuthorisesFirst()

	/**
	 * A question read under the person's rights becomes a Woo request; a refusal fails the step with its status.
	 *
	 * @return void
	 */
	public function testWooRequestConvertsAndFailsWithTheStatus(): void {
		$ticket  = ['subjectReference' => ['id' => 'dos-2'], 'portalSubject' => 'Mijn bouwvergunning', 'status' => 'new'];
		$tickets = $this->createStub(MainRegisterReaderInterface::class);
		$tickets->method('findAsCaller')->willReturnCallback(static fn (string $schemaKey, string $id): ?array => $id === 'tic-1' ? $ticket : null);
		$conversion = $this->createStub(WooRequestConversionServiceInterface::class);
		$conversion->method('convert')->willReturnOnConsecutiveCalls(
			['status' => 'converted', 'caseReference' => 'woo-7'],
			['status' => 'not-available']
		);
		$l10n = $this->createStub(IL10N::class);
		$urls = $this->createStub(IURLGenerator::class);
		$node = new ConvertTicketToRequestNode($conversion, $tickets, $this->privilege(), $l10n, $urls);
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'tic-1']]]]);

		self::assertSame('woo-7', $node->execute($call)[0]['json']['caseReference']);
		self::assertSame('not-available', $this->failure(fn () => $node->execute($call)));
		self::assertSame('not-found', $this->failure(fn () => $node->execute(new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'other']]]]))));

		$refused = new ConvertTicketToRequestNode($conversion, $tickets, $this->privilege(privileged: false), $l10n, $urls);
		self::assertSame('Only a CRM colleague can turn a question into a Woo request.', $this->failure(fn () => $refused->execute($call)));
	}//end testWooRequestConvertsAndFailsWithTheStatus()
	/**
	 * The Woo request node describes itself to the flow editor, in both the
	 * admin and the user scope, and accepts any configuration.
	 *
	 * @return void
	 */
	public function testWooRequestNodeDescribesItself(): void {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/core/img/actions/external.svg');
		$node = new ConvertTicketToRequestNode(
			$this->createStub(WooRequestConversionServiceInterface::class),
			$this->createStub(MainRegisterReaderInterface::class),
			$this->privilege(),
			$l10n,
			$urls
		);

		self::assertSame('pipelinq.convert-to-woo-request', $node->getId());
		self::assertSame('Turn a question into a Woo request', $node->getDisplayName());
		self::assertStringStartsWith('Start a Woo request in the case app', $node->getDescription());
		self::assertSame('/core/img/actions/external.svg', $node->getIcon());
		self::assertTrue($node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_ADMIN));
		self::assertTrue($node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_USER));
		self::assertFalse($node->isAvailableForScope(99));
		$node->validateConfig(['anything' => true]);
	}//end testWooRequestNodeDescribesItself()

	/**
	 * The convert-to-case node describes itself to the flow editor, in both
	 * the admin and the user scope, and accepts any configuration.
	 *
	 * @return void
	 */
	public function testConvertNodeDescribesItself(): void {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/core/img/actions/external.svg');
		$node = new ConvertRequestToCaseNode($this->createStub(SemanticHandover::class), $this->privilege(), $l10n, $urls);

		self::assertSame('pipelinq.convert-to-case', $node->getId());
		self::assertSame('Convert a request to a case', $node->getDisplayName());
		self::assertSame('Hand a request over to the case app as a new case, and note the case on the request.', $node->getDescription());
		self::assertSame('/core/img/actions/external.svg', $node->getIcon());
		self::assertTrue($node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_ADMIN));
		self::assertTrue($node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_USER));
		self::assertFalse($node->isAvailableForScope(99));
		$node->validateConfig(['anything' => true]);
	}//end testConvertNodeDescribesItself()

	/**
	 * The invoicing node describes itself to the flow editor in both scopes, accepts any
	 * configuration, and fails a missing contract with not-found.
	 *
	 * @return void
	 */
	public function testInvoicingNodeDescribesItselfAndFailsAMissingContract(): void {
		$this->handover = $this->createMock(SemanticHandover::class);
		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/core/img/actions/external.svg');
		$this->handover->expects(self::once())->method('loadContract')->with('con-x')->willReturn(null);
		$this->handover->expects(self::never())->method('invoice');
		$node = new SendContractToInvoicingNode(handover: $this->handover, privilege: $this->privilege(), l10n: $l10n, urls: $urls);
		$call = new FlowNodeCall(items: [['json' => ['@self' => ['id' => 'con-x']]]]);

		self::assertSame(expected: SendContractToInvoicingNode::TYPE, actual: $node->getId());
		self::assertSame(expected: 'Send a contract to invoicing', actual: $node->getDisplayName());
		self::assertStringStartsWith(prefix: 'Hand a running contract over to the invoicing app', string: $node->getDescription());
		self::assertSame(expected: '/core/img/actions/external.svg', actual: $node->getIcon());
		self::assertTrue(condition: $node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_ADMIN));
		self::assertTrue(condition: $node->isAvailableForScope(\OCP\WorkflowEngine\IManager::SCOPE_USER));
		self::assertFalse(condition: $node->isAvailableForScope(99));
		$node->validateConfig(['anything' => true]);
		self::assertSame(expected: 'not-found', actual: $this->failure(call: fn () => $node->execute(call: $call)));
	}//end testInvoicingNodeDescribesItselfAndFailsAMissingContract()
}//end class
