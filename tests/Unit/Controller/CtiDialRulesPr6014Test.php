<?php

/**
 * Unit tests for CtiDialRules.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\CtiDialRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What click-to-dial accepts as a dial string.
 */
class CtiDialRulesPr6014Test extends TestCase
{

    /**
     * Valid numbers and extensions pass.
     *
     * @param string $number    The target number.
     * @param string $extension The extension.
     *
     * @return void
     */
    #[DataProvider('dialableProvider')]
    public function testDialablePairIsNotRefused(string $number, string $extension): void
    {
        $this->assertNull((new CtiDialRules())->refusal($number, $extension));
    }//end testDialablePairIsNotRefused()

    /**
     * Dialable pairs.
     *
     * @return array<string, array{string, string}>
     */
    public static function dialableProvider(): array
    {
        return [
            'e164'            => ['+31612345678', '101'],
            'pasted separators' => ['+31 (6) 1234-5678', '4'],
            'national'        => ['0612345678', '1234567890'],
        ];
    }//end dialableProvider()

    /**
     * An empty number or extension is a 400 with the required message.
     *
     * @return void
     */
    public function testEmptyValuesAreRefusedAsRequired(): void
    {
        foreach ([['', '101'], ['+31612345678', '']] as [$number, $extension]) {
            $response = (new CtiDialRules())->refusal($number, $extension);
            $this->assertNotNull($response);
            $this->assertSame(400, $response->getStatus());
            $this->assertSame('targetNumber and extension are required', $response->getData()['error']);
        }
    }//end testEmptyValuesAreRefusedAsRequired()

    /**
     * Anything but a dialable number never reaches the PBX.
     *
     * @param string $number The undialable target.
     *
     * @return void
     */
    #[DataProvider('undialableNumberProvider')]
    public function testUndialableNumberIsRefused(string $number): void
    {
        $response = (new CtiDialRules())->refusal($number, '101');
        $this->assertNotNull($response);
        $this->assertSame(400, $response->getStatus());
        $this->assertSame('targetNumber is not a dialable number', $response->getData()['error']);
    }//end testUndialableNumberIsRefused()

    /**
     * Undialable targets.
     *
     * @return array<string, array{string}>
     */
    public static function undialableNumberProvider(): array
    {
        return [
            'sip uri'      => ['sip:attacker@evil.example'],
            'letters'      => ['+31abc'],
            'single digit' => ['5'],
            'too long'     => ['+316123456781234567890123'],
            'newline'      => ["+31612345678\n"],
        ];
    }//end undialableNumberProvider()

    /**
     * A non-digit or over-long extension is refused with its own message.
     *
     * @param string $extension The undialable extension.
     *
     * @return void
     */
    #[DataProvider('undialableExtensionProvider')]
    public function testUndialableExtensionIsRefused(string $extension): void
    {
        $response = (new CtiDialRules())->refusal('+31612345678', $extension);
        $this->assertNotNull($response);
        $this->assertSame(400, $response->getStatus());
        $this->assertSame('extension is not a dialable extension', $response->getData()['error']);
    }//end testUndialableExtensionIsRefused()

    /**
     * Undialable extensions.
     *
     * @return array<string, array{string}>
     */
    public static function undialableExtensionProvider(): array
    {
        return [
            'letters'  => ['10a'],
            'too long' => ['12345678901'],
            'plus'     => ['+101'],
        ];
    }//end undialableExtensionProvider()
}//end class
