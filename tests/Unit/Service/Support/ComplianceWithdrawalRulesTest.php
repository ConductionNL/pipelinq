<?php

/**
 * Unit tests for the ComplianceWithdrawal rules that decide what a consent withdrawal touches.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Consent\ConsentRecordKey;
use OCA\Pipelinq\Service\Consent\ConsentWithdrawal;
use OCA\Pipelinq\Service\Support\ComplianceWithdrawal;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests for the pure rules of ComplianceWithdrawal, run on a host class that supplies the queued status list.
 *
 * @covers \OCA\Pipelinq\Service\Support\ComplianceWithdrawal
 * @uses \OCA\Pipelinq\Service\Consent\ConsentRecordKey
 * @uses \OCA\Pipelinq\Service\Consent\ConsentWithdrawal
 */
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentRecordKey::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentWithdrawal::class)]
class ComplianceWithdrawalRulesTest extends TestCase {

	/**
	 * A host class that uses the trait and has the constant the trait reads.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use ComplianceWithdrawal;

			private const QUEUED_DELIVERY_STATUSES = ['queued'];
		};
	}//end host()

	/**
	 * Call a private trait method on a host.
	 *
	 * @param string            $method The method.
	 * @param array<int, mixed> $args   The arguments.
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$host = $this->host();
		return (new ReflectionMethod(objectOrMethod: $host, method: $method))->invokeArgs($host, $args);
	}//end call()

	/**
	 * Ask a delivery rule about a delivery and an optional sourcing blast.
	 *
	 * @param string               $method   The rule.
	 * @param array<string, mixed> $delivery The delivery payload.
	 * @param string|null          $blast    The sourcing blast.
	 *
	 * @return bool
	 */
	private function rule(string $method, array $delivery, ?string $blast): bool {
		return $this->call(method: $method, args: [$delivery, $blast]);
	}//end rule()

	/**
	 * A record is withdrawn only when withdrawnAt is a non-blank string.
	 *
	 * @return void
	 */
	public function testARecordIsWithdrawnOnlyWithANonBlankWithdrawnAt(): void {
		$this->assertTrue(condition: $this->call(method: 'isWithdrawnRecord', args: [['withdrawnAt' => '2026-12-01T10:00:00Z']]));
		$this->assertFalse(condition: $this->call(method: 'isWithdrawnRecord', args: [[]]));
		$this->assertFalse(condition: $this->call(method: 'isWithdrawnRecord', args: [['withdrawnAt' => null]]));
		$this->assertFalse(condition: $this->call(method: 'isWithdrawnRecord', args: [['withdrawnAt' => '   ']]));
		$this->assertFalse(condition: $this->call(method: 'isWithdrawnRecord', args: [['withdrawnAt' => 1764583200]]));
	}//end testARecordIsWithdrawnOnlyWithANonBlankWithdrawnAt()

	/**
	 * A delivery is another blast's only when a source blast is pinned and the delivery names a different one.
	 *
	 * @return void
	 */
	public function testADeliveryIsAnotherBlastsOnlyWhenBothBlastsAreNamedAndDiffer(): void {
		$delivery = ['blastId' => 'b-2'];

		$this->assertTrue(condition: $this->rule(method: 'isOtherBlast', delivery: $delivery, blast: 'b-1'));
		$this->assertFalse(condition: $this->rule(method: 'isOtherBlast', delivery: $delivery, blast: 'b-2'));
		$this->assertFalse(condition: $this->rule(method: 'isOtherBlast', delivery: $delivery, blast: null));
		$this->assertFalse(condition: $this->rule(method: 'isOtherBlast', delivery: $delivery, blast: ''));
		$this->assertFalse(
			condition: $this->rule(method: 'isOtherBlast', delivery: [], blast: 'b-1'),
			message: 'a delivery without a blast is not another blast\'s'
		);
	}//end testADeliveryIsAnotherBlastsOnlyWhenBothBlastsAreNamedAndDiffer()

	/**
	 * Only a queued delivery of the sourcing blast, or of any blast when none is pinned, moves on.
	 *
	 * @return void
	 */
	public function testOnlyAQueuedDeliveryOfTheSourcingBlastMovesOn(): void {
		$this->assertTrue(condition: $this->rule(method: 'isTransitionable', delivery: ['status' => 'queued', 'blastId' => 'b-1'], blast: 'b-1'));
		$this->assertTrue(
			condition: $this->rule(method: 'isTransitionable', delivery: ['status' => 'QUEUED', 'blastId' => 'b-9'], blast: null),
			message: 'status is case-insensitive and no blast is pinned'
		);
		$this->assertFalse(
			condition: $this->rule(method: 'isTransitionable', delivery: ['status' => 'queued', 'blastId' => 'b-2'], blast: 'b-1'),
			message: 'another blast'
		);
		$this->assertFalse(
			condition: $this->rule(method: 'isTransitionable', delivery: ['status' => 'sent', 'blastId' => 'b-1'], blast: 'b-1'),
			message: 'already sent'
		);
		$this->assertFalse(
			condition: $this->rule(method: 'isTransitionable', delivery: [], blast: null),
			message: 'an empty delivery'
		);
	}//end testOnlyAQueuedDeliveryOfTheSourcingBlastMovesOn()

	/**
	 * The ledger row of a withdrawal with no earlier record carries the withdrawal's own fields and no list id.
	 *
	 * @return void
	 */
	public function testTheLedgerRowCarriesTheWithdrawalsOwnFields(): void {
		$withdrawal = new ConsentWithdrawal(
			key: new ConsentRecordKey(contactId: 'c-1', channel: 'email', listId: 'l-1'),
			reason: 'unsubscribe-link',
			sourceBlastId: 'b-1',
			withdrawnAt: '2026-12-27T10:00:00Z'
		);

		$this->assertSame(
			expected: [
				'contactId' => 'c-1',
				'channel' => 'email',
				'lawfulBasis' => 'consent',
				'consentSource' => 'auto-withdrawal-ledger',
				'consentedAt' => '2026-12-27T10:00:00Z',
				'withdrawnAt' => '2026-12-27T10:00:00Z',
				'withdrawnReason' => 'unsubscribe-link',
				'softBounceCount' => 0,
			],
			actual: $this->call(method: 'withdrawalLedgerRow', args: [$withdrawal])
		);
	}//end testTheLedgerRowCarriesTheWithdrawalsOwnFields()
}//end class
