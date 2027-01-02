<?php

/**
 * Tests for QuoteLeadAccess.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteLeadAccess;
use PHPUnit\Framework\TestCase;

/**
 * A quote follows its lead's access; a quote without a lead is open.
 */
class QuoteLeadAccessTest extends TestCase {

	/**
	 * The lead reads, as the lead schema, from these leads.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $leads = ['l-1' => ['assignee' => 'alice'], 'l-2' => ['id' => 'l-2b', 'assignee' => 'bob']];

	/**
	 * The calls the policy saw, as [uid, object].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $asked = [];

	/**
	 * The access check, with a policy that lets alice act on alice's leads.
	 *
	 * @return QuoteLeadAccess
	 */
	private function access(): QuoteLeadAccess {
		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturnCallback(
			fn (string $id, string $schemaKey): ?array => ($schemaKey === 'lead_schema' ? ($this->leads[$id] ?? null) : null)
		);
		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('mayAccess')->willReturnCallback(
			function (string $uid, array $object, string $ownerField): bool {
				$this->asked[] = [$uid, $object];
				return ($object[$ownerField] ?? '') === $uid;
			}
		);
		return new QuoteLeadAccess($reader, $policy);
	}//end access()

	/**
	 * A quote without a lead, or with an unusable lead value, is open to every user.
	 *
	 * @return void
	 */
	public function testAQuoteWithoutALeadIsOpen(): void {
		foreach ([[], ['lead' => ''], ['lead' => 7], ['lead' => []], ['lead' => ['name' => 'x']]] as $quote) {
			$this->assertTrue($this->access()->mayUseLead(uid: 'eve', quote: $quote), json_encode($quote));
		}

		$this->assertSame([], $this->asked);
	}//end testAQuoteWithoutALeadIsOpen()

	/**
	 * The lead's owner may act, another user may not.
	 *
	 * @return void
	 */
	public function testTheLeadsAccessDecides(): void {
		$this->assertTrue($this->access()->mayUseLead(uid: 'alice', quote: ['lead' => 'l-1']));
		$this->assertFalse($this->access()->mayUseLead(uid: 'eve', quote: ['lead' => 'l-1']));
		$this->assertSame(['alice', ['assignee' => 'alice', 'id' => 'l-1']], $this->asked[0]);
	}//end testTheLeadsAccessDecides()

	/**
	 * An embedded lead is found by id, else by uuid; the lead keeps its own id.
	 *
	 * @return void
	 */
	public function testAnEmbeddedLeadIsFoundByIdThenUuid(): void {
		$this->assertTrue($this->access()->mayUseLead(uid: 'alice', quote: ['lead' => ['id' => 'l-1', 'uuid' => 'zz']]));
		$this->assertTrue($this->access()->mayUseLead(uid: 'alice', quote: ['lead' => ['uuid' => 'l-1']]));
		$this->assertTrue($this->access()->mayUseLead(uid: 'bob', quote: ['lead' => 'l-2']));
		$this->assertSame('l-2b', $this->asked[2][1]['id']);
	}//end testAnEmbeddedLeadIsFoundByIdThenUuid()

	/**
	 * A lead the caller cannot read refuses.
	 *
	 * @return void
	 */
	public function testAnUnreadableLeadRefuses(): void {
		$this->assertFalse($this->access()->mayUseLead(uid: 'alice', quote: ['lead' => 'gone']));
		$this->assertSame([], $this->asked);
	}//end testAnUnreadableLeadRefuses()
}//end class
