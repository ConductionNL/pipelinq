<?php

/**
 * Unit tests for FormsAnswer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use Error;
use OCA\Pipelinq\Listener\FormsAnswer;
use PHPUnit\Framework\TestCase;

/**
 * A Forms answer names the form and the submission.
 */
class FormsAnswerTest extends TestCase {

	/**
	 * The answer keeps the form id and the submission id, in that order.
	 *
	 * @return void
	 */
	public function testKeepsTheFormAndTheSubmission(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 340);

		$this->assertSame(expected: 12, actual: $answer->formId);
		$this->assertSame(expected: 340, actual: $answer->submissionId);
	}//end testKeepsTheFormAndTheSubmission()

	/**
	 * The submission cannot be changed.
	 *
	 * @return void
	 */
	public function testTheSubmissionCannotBeChanged(): void {
		$answer = new FormsAnswer(formId: 12, submissionId: 340);

		$this->expectException(exception: Error::class);
		$answer->submissionId = 341;
	}//end testTheSubmissionCannotBeChanged()
}//end class
