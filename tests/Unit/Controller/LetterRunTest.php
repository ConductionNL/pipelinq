<?php

/**
 * Unit tests for the Pipelinq LetterRun.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-letters/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\LetterRun;
use PHPUnit\Framework\TestCase;

/**
 * A letter run starts empty and keeps the ids it was asked for.
 */
class LetterRunTest extends TestCase {
	/**
	 * The asked-for ids are kept and nothing is read yet.
	 *
	 * @return void
	 */
	public function testStartsEmptyWithTheAskedForIds(): void {
		$run = new LetterRun(clientId: 'c-1', templateId: 't-1');

		$this->assertSame('c-1', $run->clientId);
		$this->assertSame('t-1', $run->templateId);
		$this->assertSame([], $run->records);
		$this->assertSame([], $run->template);
		$this->assertSame('', $run->filename);
	}//end testStartsEmptyWithTheAskedForIds()

	/**
	 * The ids cannot be changed, the read results can.
	 *
	 * @return void
	 */
	public function testIdsAreReadOnlyButReadResultsAreFilledIn(): void {
		$run           = new LetterRun(clientId: 'c-1', templateId: 't-1');
		$run->filename = 'brief';
		$run->records  = ['client' => ['name' => 'X']];

		$this->assertSame('brief', $run->filename);
		$this->assertSame('X', $run->records['client']['name']);

		$this->expectException(\Error::class);
		$run->clientId = 'c-2'; // @phpstan-ignore-line
	}//end testIdsAreReadOnlyButReadResultsAreFilledIn()
}//end class
