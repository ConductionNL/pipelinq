<?php

/**
 * Verifies the node that resolves the addressbook identity a client or contact needs.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Flow
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-enquiry-intake/specs/website-enquiry-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\Pipelinq\Flow\PipelinqFlowNodeListener;
use OCA\Pipelinq\Flow\ProvisionContactIdentityNode;
use OCA\Pipelinq\Service\ContactVcardService;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;

/**
 * This node exists because `contactsUid` is REQUIRED on client and contact and
 * its own description says it is "never minted locally". These tests hold that
 * line: the node must ask the vCard service, and must refuse rather than
 * invent a value or pass the item along without one.
 */
class ProvisionContactIdentityNodeTest extends TestCase {

	private ContactVcardService $vcards;

	private IURLGenerator $urls;

	private ProvisionContactIdentityNode $node;

	/**
	 * Build the node with a mocked vCard service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->vcards = $this->createStub(ContactVcardService::class);
		$this->urls = $this->createStub(IURLGenerator::class);
		$this->urls->method('imagePath')->willReturn('/img/app.svg');
		$this->urls->method('getAbsoluteURL')->willReturnArgument(0);

		$this->node = new ProvisionContactIdentityNode($this->vcards, $this->urls);
	}//end setUp()

	/**
	 * Swap the vCard service for a mock a test sets call expectations on, and rebuild the node over it.
	 *
	 * @return MockObject
	 */
	private function expectingVcards(): MockObject {
		$mock = $this->createMock(ContactVcardService::class);
		$this->vcards = $mock;
		$this->node = new ProvisionContactIdentityNode($mock, $this->urls);

		return $mock;
	}//end expectingVcards()

	/**
	 * One item carrying the given record.
	 *
	 * @param array<string, mixed> $json The record.
	 *
	 * @return array<int, array> One item.
	 */
	private function items(array $json): array {
		return [['json' => $json]];
	}

	/**
	 * The type string the shipped flow names. A rename here silently unwires
	 * every flow declaring the old one.
	 *
	 * @return void
	 */
	public function testIdentifiesItselfAsTheTypeTheShippedFlowNames(): void {
		$this->assertSame('pipelinq.provision-contact-identity', $this->node->getId());
	}//end testIdentifiesItselfAsTheTypeTheShippedFlowNames()

	/**
	 * Without registration the node is unreachable and a flow naming it is
	 * refused at save.
	 *
	 * @return void
	 */
	public function testTheListenerContributesTheNode(): void {
		$this->assertContains(
			ProvisionContactIdentityNode::class,
			PipelinqFlowNodeListener::nodeClasses()
		);
	}//end testTheListenerContributesTheNode()

	/**
	 * The uid comes from the vCard service and is written to the configured key.
	 *
	 * @return void
	 */
	public function testPutsTheResolvedUidOnTheItem(): void {
		$this->expectingVcards()->expects($this->once())
			->method('provisionContactFromForm')
			->willReturn(['contactsUid' => 'uid-123', 'name' => 'Acme BV', 'email' => '', 'phone' => '']);

		$out = $this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'clientContactsUid'], context: []));

		$this->assertSame('uid-123', $out[0]['json']['clientContactsUid']);
		$this->assertSame('Acme BV', $out[0]['json']['organisation'], 'the incoming record survives');
	}//end testPutsTheResolvedUidOnTheItem()

	/**
	 * A client is an ORGANISATION to the matcher, which is what makes it match
	 * on ORG rather than falling through to a person.
	 *
	 * @return void
	 */
	public function testAClientIsProvisionedAsAnOrganisation(): void {
		$seen = [];
		$this->vcards->method('provisionContactFromForm')
			->willReturnCallback(function (array $form, string $type) use (&$seen): array {
				$seen = ['form' => $form, 'type' => $type];

				return ['contactsUid' => 'uid-1', 'name' => '', 'email' => '', 'phone' => ''];
			});

		$this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'u'], context: []));

		$this->assertSame('organization', $seen['form']['type']);
		$this->assertSame('client', $seen['type']);
	}//end testAClientIsProvisionedAsAnOrganisation()

	/**
	 * A contact is a person, so it matches on email.
	 *
	 * @return void
	 */
	public function testAContactIsProvisionedAsAPerson(): void {
		$seen = [];
		$this->vcards->method('provisionContactFromForm')
			->willReturnCallback(function (array $form, string $type) use (&$seen): array {
				$seen = ['form' => $form, 'type' => $type];

				return ['contactsUid' => 'uid-2', 'name' => '', 'email' => '', 'phone' => ''];
			});

		$this->node->execute(new FlowNodeCall(items: $this->items(['contactName' => 'Jane Doe', 'contactEmail' => 'jane@x.test']), config: [
				'objectType' => 'contact',
				'nameFrom' => 'contactName',
				'emailFrom' => 'contactEmail',
				'output' => 'u',
			], context: []));

		$this->assertSame('person', $seen['form']['type']);
		$this->assertSame('jane@x.test', $seen['form']['email']);
	}//end testAContactIsProvisionedAsAPerson()

	/**
	 * 🔴 The regression that shipped silently on a live rig: provisioning the
	 * COMPANY with the person's email made the matcher search EMAIL first and
	 * return the PERSON's vCard, so client and contact came back with the same
	 * uid and one addressbook identity stood for both. The company identity is
	 * matched on its name; a field the config does not name is never invented.
	 *
	 * @return void
	 */
	public function testDoesNotSendAnEmailItWasNotGiven(): void {
		$seen = [];
		$this->vcards->method('provisionContactFromForm')
			->willReturnCallback(function (array $form) use (&$seen): array {
				$seen = $form;

				return ['contactsUid' => 'uid-3', 'name' => '', 'email' => '', 'phone' => ''];
			});

		$this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV', 'contactEmail' => 'jane@x.test']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'u'], context: []));

		$this->assertSame('', $seen['email'], 'an unnamed field must not reach the matcher');
		$this->assertSame('Acme BV', $seen['name']);
	}//end testDoesNotSendAnEmailItWasNotGiven()

	/**
	 * Null means Contacts was unavailable or the write failed. Carrying on
	 * would hand the next write an item with no uid and a validation error
	 * naming the wrong thing.
	 *
	 * @return void
	 */
	public function testThrowsWhenTheIdentityCannotBeProvisioned(): void {
		$this->vcards->method('provisionContactFromForm')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'u'], context: []));
	}//end testThrowsWhenTheIdentityCannotBeProvisioned()

	/**
	 * An empty uid is the same failure wearing a different shape, and a blank
	 * string would pass a naive truthiness check downstream.
	 *
	 * @return void
	 */
	public function testThrowsOnAnEmptyUid(): void {
		$this->vcards->method('provisionContactFromForm')
			->willReturn(['contactsUid' => '  ', 'name' => '', 'email' => '', 'phone' => '']);

		$this->expectException(RuntimeException::class);
		$this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'u'], context: []));
	}//end testThrowsOnAnEmptyUid()

	/**
	 * Nothing to identify anyone by is refused before Contacts is touched.
	 *
	 * @return void
	 */
	public function testRefusesAnItemWithNoNameAndNoEmail(): void {
		$this->expectingVcards()->expects($this->never())->method('provisionContactFromForm');

		$this->expectException(RuntimeException::class);
		$this->node->execute(new FlowNodeCall(items: $this->items(['message' => 'hello']), config: ['objectType' => 'client', 'nameFrom' => 'organisation', 'output' => 'u'], context: []));
	}//end testRefusesAnItemWithNoNameAndNoEmail()

	/**
	 * ContactVcardService only provisions for client and contact.
	 *
	 * @return void
	 */
	public function testRefusesAnUnknownObjectType(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig(['objectType' => 'lead', 'nameFrom' => 'x', 'output' => 'u']);
	}//end testRefusesAnUnknownObjectType()

	/**
	 * Without an output key the uid has nowhere to go and the next step fails
	 * on a missing property instead of on the real cause.
	 *
	 * @return void
	 */
	public function testRefusesAMissingOutputKey(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig(['objectType' => 'client', 'nameFrom' => 'organisation']);
	}//end testRefusesAMissingOutputKey()

	/**
	 * `validateConfig()` only runs on SAVE, and a flow materialised from an
	 * `x-openregister-flows` declaration reaches `execute()` unvalidated, so
	 * execute must check again rather than assume.
	 *
	 * @return void
	 */
	public function testExecuteRevalidatesTheConfig(): void {
		$this->expectingVcards()->expects($this->never())->method('provisionContactFromForm');

		$this->expectException(UnexpectedValueException::class);
		$this->node->execute(new FlowNodeCall(items: $this->items(['organisation' => 'Acme BV']), config: ['objectType' => 'nonsense'], context: []));
	}//end testExecuteRevalidatesTheConfig()

	/**
	 * The palette entry is filled in, or the builder shows a nameless step.
	 *
	 * @return void
	 */
	public function testThePaletteEntryIsFilledIn(): void {
		$this->assertNotSame('', trim($this->node->getDisplayName()));
		$this->assertNotSame('', trim($this->node->getDescription()));
		$this->assertNotSame('', trim($this->node->getIcon()));
	}//end testThePaletteEntryIsFilledIn()

	/**
	 * The node is offered in every scope and names the keys it reads.
	 *
	 * @return void
	 */
	public function testIsOfferedEverywhereAndNamesItsKeys(): void {
		$this->assertTrue($this->node->isAvailableForScope(0));
		$this->assertTrue($this->node->isAvailableForScope(1));
		$this->assertSame(['objectType', 'nameFrom', 'emailFrom', 'phoneFrom', 'output'], $this->node->configKeys());
	}//end testIsOfferedEverywhereAndNamesItsKeys()

	/**
	 * A configuration without a name field is refused.
	 *
	 * @return void
	 */
	public function testRefusesAMissingNameField(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('"nameFrom" must name the item field holding the name.');

		$this->node->validateConfig(['objectType' => 'contact', 'nameFrom' => '  ', 'output' => 'uid']);
	}//end testRefusesAMissingNameField()

	/**
	 * Dotted paths reach nested fields; a path ending on a non-scalar reads
	 * as empty rather than as "Array".
	 *
	 * @return void
	 */
	public function testReadsNestedFieldsAndIgnoresNonScalars(): void {
		$seen = null;
		$this->expectingVcards()->expects($this->once())
			->method('provisionContactFromForm')
			->willReturnCallback(function (array $form) use (&$seen): array {
				$seen = $form;
				return ['contactsUid' => 'uid-9'];
			});

		$this->node->execute(new FlowNodeCall(items: $this->items(['person' => ['name' => '  Jan Jansen ', 'email' => ['work' => 'jan@example.org']]]), config: [
				'objectType' => 'contact',
				'nameFrom' => 'person.name',
				'emailFrom' => 'person.email',
				'output' => 'uid',
			], context: []));

		$this->assertSame('Jan Jansen', $seen['name']);
		$this->assertSame('', $seen['email']);
		$this->assertSame('', $seen['phone']);
		$this->assertSame('person', $seen['type']);
	}//end testReadsNestedFieldsAndIgnoresNonScalars()
}//end class
