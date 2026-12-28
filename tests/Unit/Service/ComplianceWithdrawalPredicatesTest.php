<?php

/**
 * Unit tests for the delivery and record predicates of the ComplianceWithdrawal trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Support\ComplianceWithdrawal;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A withdrawal moves only a queued delivery of the sourcing blast, and a record
 * counts as withdrawn only when it carries a non-blank withdrawal time.
 */
class ComplianceWithdrawalPredicatesTest extends TestCase
{
    /**
     * Call one private predicate of the trait on a bare host class.
     *
     * @param string $method The predicate name.
     * @param mixed  ...$args The predicate arguments.
     *
     * @return mixed The predicate's result.
     */
    private function call(string $method, mixed ...$args): mixed
    {
        $host = new class {
            use ComplianceWithdrawal;

            private const QUEUED_DELIVERY_STATUSES = ['queued'];
        };

        $reflection = new ReflectionMethod($host, $method);

        return $reflection->invoke($host, ...$args);
    }//end call()

    /**
     * A queued delivery moves when no sourcing blast is pinned.
     *
     * @return void
     */
    public function testQueuedDeliveryMovesWithoutASourceBlast(): void
    {
        $this->assertTrue($this->call('isTransitionable', ['status' => 'queued'], null));
        $this->assertTrue($this->call('isTransitionable', ['status' => 'Queued'], ''));
    }//end testQueuedDeliveryMovesWithoutASourceBlast()

    /**
     * An empty delivery and a delivery that already left the queue stay put.
     *
     * @return void
     */
    public function testEmptyAndSentDeliveriesStayPut(): void
    {
        $this->assertFalse($this->call('isTransitionable', [], null));
        $this->assertFalse($this->call('isTransitionable', ['status' => 'sent'], null));
        $this->assertFalse($this->call('isTransitionable', ['blastId' => 'b1'], 'b1'));
    }//end testEmptyAndSentDeliveriesStayPut()

    /**
     * A queued delivery of another blast is left alone, the sourcing blast's moves.
     *
     * @return void
     */
    public function testDeliveryOfAnotherBlastIsLeftAlone(): void
    {
        $this->assertFalse($this->call('isTransitionable', ['status' => 'queued', 'blastId' => 'b2'], 'b1'));
        $this->assertTrue($this->call('isTransitionable', ['status' => 'queued', 'blastId' => 'b1'], 'b1'));
        $this->assertTrue($this->call('isTransitionable', ['status' => 'queued'], 'b1'));
    }//end testDeliveryOfAnotherBlastIsLeftAlone()

    /**
     * Only a differing, non-empty blast id on a pinned blast counts as another blast.
     *
     * @return void
     */
    public function testOtherBlastNeedsAPinnedAndADifferingId(): void
    {
        $this->assertFalse($this->call('isOtherBlast', ['blastId' => 'b2'], null));
        $this->assertFalse($this->call('isOtherBlast', ['blastId' => 'b2'], ''));
        $this->assertFalse($this->call('isOtherBlast', ['blastId' => ''], 'b1'));
        $this->assertFalse($this->call('isOtherBlast', [], 'b1'));
        $this->assertTrue($this->call('isOtherBlast', ['blastId' => 'b2'], 'b1'));
    }//end testOtherBlastNeedsAPinnedAndADifferingId()

    /**
     * A record is withdrawn only with a non-blank string withdrawal time.
     *
     * @return void
     */
    public function testRecordIsWithdrawnOnlyWithANonBlankTime(): void
    {
        $this->assertTrue($this->call('isWithdrawnRecord', ['withdrawnAt' => '2026-12-27T10:00:00Z']));
        $this->assertFalse($this->call('isWithdrawnRecord', ['withdrawnAt' => '   ']));
        $this->assertFalse($this->call('isWithdrawnRecord', ['withdrawnAt' => null]));
        $this->assertFalse($this->call('isWithdrawnRecord', ['withdrawnAt' => 1234]));
        $this->assertFalse($this->call('isWithdrawnRecord', []));
    }//end testRecordIsWithdrawnOnlyWithANonBlankTime()
}//end class
