<?php

/**
 * Unit tests for QuoteLineAmounts.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use OCA\Pipelinq\Service\Quote\QuoteLineAmounts;
use PHPUnit\Framework\TestCase;

/**
 * Totals and line items of a quote's lines.
 */
class QuoteLineAmountsTest extends TestCase
{
    /**
     * A host class exposing the trait's private statics.
     *
     * @return object
     */
    private function host(): object
    {
        return new class {
            use QuoteLineAmounts;

            /**
             * @param mixed $value Reference value.
             *
             * @return string
             */
            private static function reference(mixed $value): string
            {
                if (is_string($value) === true) {
                    return trim($value);
                }

                return '';
            }

            /**
             * @param string $method Trait method.
             * @param array  $args   Arguments.
             *
             * @return mixed
             */
            public function call(string $method, array $args): mixed
            {
                return self::$method(...$args);
            }
        };

    }//end host()

    /**
     * Recurring lines go in the monthly bucket, others one-off, bundles add hours.
     *
     * @return void
     */
    public function testSumsSplitMonthlyOneOffAndHours(): void
    {
        $lines = [
            ['kind' => 'recurringMonthly', 'quantity' => 2, 'unitPrice' => 10.005],
            ['kind' => 'oneOff', 'total' => '100'],
            ['kind' => 'hoursBundle', 'quantity' => 8, 'unitPrice' => 50],
        ];

        $sums = $this->host()->call('sums', [$lines]);

        $this->assertSame(expected: ['monthly' => 20.01, 'oneOff' => 500.0, 'hours' => 8.0], actual: $sums);

    }//end testSumsSplitMonthlyOneOffAndHours()

    /**
     * An explicit numeric total wins; junk values count as zero.
     *
     * @return void
     */
    public function testLineTotalPrefersTotalAndIgnoresJunk(): void
    {
        $host = $this->host();

        $this->assertSame(expected: 7.5, actual: $host->call('lineTotal', [['total' => '7.5', 'quantity' => 9, 'unitPrice' => 9]]));
        $this->assertSame(expected: 0.0, actual: $host->call('lineTotal', [['quantity' => 'abc', 'unitPrice' => 5]]));
        $this->assertSame(expected: 5.0, actual: $host->call('lineTotal', [['unitPrice' => 5]]));
        $this->assertSame(expected: 0.0, actual: $host->call('lineTotal', [[]]));

    }//end testLineTotalPrefersTotalAndIgnoresJunk()

    /**
     * A line item uses the name, else the description, and adds a product ref only when set.
     *
     * @return void
     */
    public function testLineItemDescriptionAndProductReference(): void
    {
        $host = $this->host();

        $named = $host->call('lineItem', [['name' => ' Hosting ', 'description' => 'x', 'quantity' => 3, 'unitPrice' => 4, 'product' => ' p-1 ']]);
        $this->assertSame(expected: ['description' => 'Hosting', 'quantity' => 3.0, 'unitValue' => 4.0, 'productRef' => 'p-1'], actual: $named);

        $described = $host->call('lineItem', [['name' => '  ', 'description' => ' Setup ']]);
        $this->assertSame(expected: ['description' => 'Setup', 'quantity' => 1.0, 'unitValue' => 0.0], actual: $described);

    }//end testLineItemDescriptionAndProductReference()
}//end class
