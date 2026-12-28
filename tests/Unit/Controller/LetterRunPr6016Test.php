<?php

/**
 * Unit tests for LetterRun.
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

use OCA\Pipelinq\Controller\LetterRun;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * What one letter request is made from.
 */
class LetterRunPr6016Test extends TestCase
{

    /**
     * A new run knows its client and template and holds nothing read yet.
     *
     * @return void
     */
    public function testNewRunHoldsOnlyTheRequest(): void
    {
        $run = new LetterRun('client-1', 'template-9');

        $this->assertSame('client-1', $run->clientId);
        $this->assertSame('template-9', $run->templateId);
        $this->assertSame([], $run->records);
        $this->assertSame([], $run->template);
        $this->assertSame('', $run->filename);
    }//end testNewRunHoldsOnlyTheRequest()

    /**
     * The request is fixed, the read results are filled in afterwards.
     *
     * @return void
     */
    public function testRequestIsReadOnlyAndResultsAreFilled(): void
    {
        $this->assertTrue((new ReflectionProperty(LetterRun::class, 'clientId'))->isReadOnly());
        $this->assertTrue((new ReflectionProperty(LetterRun::class, 'templateId'))->isReadOnly());

        $run           = new LetterRun('c', 't');
        $run->records  = ['client' => ['id' => 'c']];
        $run->template = ['id' => 't'];
        $run->filename = 'letter-c';

        $this->assertSame(['client' => ['id' => 'c']], $run->records);
        $this->assertSame(['id' => 't'], $run->template);
        $this->assertSame('letter-c', $run->filename);
    }//end testRequestIsReadOnlyAndResultsAreFilled()
}//end class
