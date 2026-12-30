<?php

/**
 * Tests for HandlerNotes.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\HandlerNotes;
use PHPUnit\Framework\TestCase;

/**
 * The handler's answers on a request ticket, as the notes a resident reads.
 */
class HandlerNotesTest extends TestCase {

	/**
	 * Dated answers with a message become notes; empty and malformed entries are left out.
	 *
	 * @return void
	 */
	public function testDatedAnswersWithAMessageBecomeNotes(): void {
		$notes = (new HandlerNotes())->fromRequest(request: [
			'portalAnswers' => [
				['message' => ' Eerste antwoord ', 'createdAt' => '2026-01-02T10:00:00Z'],
				['message' => '   ', 'createdAt' => '2026-01-03T10:00:00Z'],
				'not an answer',
			],
		]);

		self::assertSame(
			[['author' => 'handler', 'message' => 'Eerste antwoord', 'createdAt' => '2026-01-02T10:00:00Z']],
			$notes
		);
	}//end testDatedAnswersWithAMessageBecomeNotes()

	/**
	 * The latest answer is added, dated by the ticket's update, when no dated answer holds it.
	 *
	 * @return void
	 */
	public function testTheLatestAnswerIsAddedWhenNotYetDated(): void {
		$notes = (new HandlerNotes())->fromRequest(request: [
			'portalAnswers' => 'not a list',
			'customerMessage' => 'Losse reactie',
			'@self' => ['updated' => '2026-01-05T09:00:00Z'],
		]);

		self::assertSame(
			[['author' => 'handler', 'message' => 'Losse reactie', 'createdAt' => '2026-01-05T09:00:00Z']],
			$notes
		);
	}//end testTheLatestAnswerIsAddedWhenNotYetDated()

	/**
	 * The latest answer is not repeated when a dated answer already holds it.
	 *
	 * @return void
	 */
	public function testTheLatestAnswerIsNotRepeated(): void {
		$notes = (new HandlerNotes())->fromRequest(request: [
			'portalAnswers' => [['message' => 'Zelfde', 'createdAt' => '2026-01-02T10:00:00Z']],
			'customerMessage' => 'Zelfde',
		]);

		self::assertCount(1, $notes);
		self::assertSame([], (new HandlerNotes())->fromRequest(request: []));
	}//end testTheLatestAnswerIsNotRepeated()
}//end class
