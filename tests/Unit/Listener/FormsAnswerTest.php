<?php

/**
 * Unit tests for FormsAnswer.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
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

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\FormsAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FormsAnswer.
 */
#[CoversClass(\OCA\Pipelinq\Listener\FormsAnswer::class)]
class FormsAnswerTest extends TestCase {

	/**
	 * The answer keeps the form and the submission it belongs to, and cannot be changed.
	 *
	 * @return void
	 */
	public function testAnswerKeepsFormAndSubmission(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 345);

		$this->assertSame(12, $answer->formId);
		$this->assertSame(345, $answer->submissionId);

		$this->expectException(\Error::class);
		$answer->formId = 1;
	}//end testAnswerKeepsFormAndSubmission()
}//end class
