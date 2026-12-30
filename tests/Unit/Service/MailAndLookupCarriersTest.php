<?php

/**
 * The value carriers of the mail link, point-of-sale, BSN lookup and contact moment cases.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/email-calendar-sync/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BsnLookup;
use OCA\Pipelinq\Service\ContactMomentCases;
use OCA\Pipelinq\Service\EmailLeaf;
use OCA\Pipelinq\Service\FetchedMailMessage;
use OCA\Pipelinq\Service\MailMessageKey;
use OCA\Pipelinq\Service\MessageLinkRun;
use OCA\Pipelinq\Service\RegisterSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with and cannot be changed.
 */
#[CoversClass(\OCA\Pipelinq\Service\BsnLookup::class)]
#[CoversClass(\OCA\Pipelinq\Service\ContactMomentCases::class)]
#[CoversClass(\OCA\Pipelinq\Service\EmailLeaf::class)]
#[CoversClass(\OCA\Pipelinq\Service\MessageLinkRun::class)]
#[CoversClass(\OCA\Pipelinq\Service\RegisterSchema::class)]
#[UsesClass(\OCA\Pipelinq\Service\FetchedMailMessage::class)]
#[UsesClass(\OCA\Pipelinq\Service\MailMessageKey::class)]
class MailAndLookupCarriersTest extends TestCase {
	/**
	 * A message link run keeps its leaf and its message together.
	 *
	 * @return void
	 */
	public function testMessageLinkRunKeepsLeafAndMessage(): void {
		$service = new \stdClass();
		$leaf    = new EmailLeaf(linkService: $service, register: 'pipelinq');
		$message = new FetchedMailMessage(key: new MailMessageKey(mailAccountId: 4, mailMessageId: 77), uid: 'uid-9');
		$run     = new MessageLinkRun(leaf: $leaf, message: $message);

		$this->assertSame(expected: $leaf, actual: $run->leaf);
		$this->assertSame(expected: $service, actual: $run->leaf->linkService);
		$this->assertSame(expected: 'pipelinq', actual: $run->leaf->register);
		$this->assertSame(expected: $message, actual: $run->message);
		$this->assertSame(expected: 4, actual: $run->message->key->mailAccountId);
		$this->assertSame(expected: 77, actual: $run->message->key->mailMessageId);
		$this->assertSame(expected: 'uid-9', actual: $run->message->uid);
	}

	/**
	 * A register and schema pair names both (it replaced the point-of-sale table value object).
	 *
	 * @return void
	 */
	public function testRegisterSchemaNamesRegisterAndSchema(): void {
		$table = new RegisterSchema(register: 'pos', schema: 'transaction');

		$this->assertSame(expected: 'pos', actual: $table->register);
		$this->assertSame(expected: 'transaction', actual: $table->schema);
	}

	/**
	 * The BSN lookup carries the BSN and its masked form apart.
	 *
	 * @return void
	 */
	public function testBsnLookupKeepsBsnAndMaskedForm(): void {
		$lookup = new BsnLookup(bsn: '111222333', maskedBsn: '*****2333');

		$this->assertSame(expected: '111222333', actual: $lookup->bsn);
		$this->assertSame(expected: '*****2333', actual: $lookup->maskedBsn);
		$this->assertNotSame(expected: $lookup->bsn, actual: $lookup->maskedBsn);
	}

	/**
	 * Contact moment cases keep the whole set and the primary case.
	 *
	 * @return void
	 */
	public function testContactMomentCasesKeepSetAndPrimary(): void {
		$cases = new ContactMomentCases(set: ['case-a', 'case-b'], primary: 'case-b');

		$this->assertSame(expected: ['case-a', 'case-b'], actual: $cases->set);
		$this->assertSame(expected: 'case-b', actual: $cases->primary);
	}

	/**
	 * A carrier is read only: assigning a property throws.
	 *
	 * @return void
	 */
	public function testCarriersAreReadOnly(): void {
		$cases = new ContactMomentCases(set: ['case-a'], primary: 'case-a');

		$this->expectException(exception: \Error::class);
		// @phpstan-ignore-next-line
		$cases->primary = 'other';
	}
}
