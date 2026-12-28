<?php

/**
 * Unit tests for LetterRun: what a letter request starts with and what a later step fills in.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\LetterRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LetterRun.
 *
 * @covers \OCA\Pipelinq\Controller\LetterRun
 */
class LetterRunPr6029Test extends TestCase {

	/**
	 * A new run keeps the client and template and has nothing read yet.
	 *
	 * @return void
	 */
	public function testNewRunHoldsTheRequestAndNoRecords(): void {
		$run = new LetterRun(clientId: 'c1', templateId: 't1');

		$this->assertSame('c1', $run->clientId);
		$this->assertSame('t1', $run->templateId);
		$this->assertSame([], $run->records);
		$this->assertSame([], $run->template);
		$this->assertSame('', $run->filename);
	}//end testNewRunHoldsTheRequestAndNoRecords()

	/**
	 * The request cannot be changed once made, the read results can.
	 *
	 * @return void
	 */
	public function testRequestIsReadonlyAndResultsAreFilled(): void {
		$run = new LetterRun(clientId: 'c1', templateId: 't1');
		$run->records = ['client' => ['name' => 'A']];
		$run->template = ['id' => 't1'];
		$run->filename = 'letter-a';

		$this->assertSame('A', $run->records['client']['name']);
		$this->assertSame('letter-a', $run->filename);

		$this->expectException(\Error::class);
		$run->clientId = 'other';
	}//end testRequestIsReadonlyAndResultsAreFilled()
}//end class
