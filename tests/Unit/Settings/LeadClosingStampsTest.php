<?php

/**
 * Register fragment test: what the win, lose and reopen transitions of a lead stamp and clear.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The close dates and the lost reason are declared on the lead lifecycle, so they run for
 * every way the status changes. The engine that runs the declaration is OpenRegister's.
 *
 * @spec openspec/specs/commercial-dashboard/spec.md
 */
#[CoversNothing]
class LeadClosingStampsTest extends TestCase {
	private const FRAGMENT = '/../../../lib/Settings/register.d/99-zzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzzz-lead-closed-at.json';

	/**
	 * The field values a transition's set-fields action writes.
	 *
	 * @param string $transition The transition name.
	 *
	 * @return array<string, mixed> The values, with null meaning cleared.
	 */
	private function setFields(string $transition): array {
		$document = json_decode((string) file_get_contents(__DIR__ . self::FRAGMENT), true);
		$this->assertIsArray($document);

		$lifecycle = $document['components']['schemas']['lead']['configuration']['x-openregister-lifecycle'];
		$actions = $lifecycle['transitions'][$transition]['actions'] ?? [];
		$this->assertCount(1, $actions, 'the ' . $transition . ' transition declares one action');
		$this->assertSame('set-fields', $actions[0]['action']);

		return $actions[0]['actionParameters'];
	}//end setFields()

	/**
	 * Winning a lead stamps both dates with the moment and leaves no lost reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#scenario-a-lead-is-won
	 */
	public function testWinningStampsBothDates(): void {
		$fields = $this->setFields(transition: 'win');

		$this->assertSame('@now', $fields['wonAt']);
		$this->assertSame('@now', $fields['closedAt']);
		$this->assertNull($fields['lostReason']);
		$this->assertNull($fields['lostReasonNote']);
	}//end testWinningStampsBothDates()

	/**
	 * Losing a lead stamps the close date only, and asks for a reason and a note without requiring them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#scenario-a-lead-is-lost-without-a-reason
	 */
	public function testLosingStampsTheCloseDateAndRequiresNoReason(): void {
		$fields = $this->setFields(transition: 'lose');
		$this->assertSame('@now', $fields['closedAt']);
		$this->assertNull($fields['wonAt']);
		$this->assertArrayNotHasKey('lostReason', $fields, 'losing must not clear the reason it was given');

		$document = json_decode((string) file_get_contents(__DIR__ . self::FRAGMENT), true);
		$inputs = $document['components']['schemas']['lead']['configuration']['x-openregister-lifecycle']['transitions']['lose']['inputs'];
		$this->assertSame(['lostReason', 'lostReasonNote'], array_column($inputs, 'field'));
		$this->assertSame([false, false], array_column($inputs, 'required'));
		$this->assertSame(
			['price', 'competitor', 'timing', 'no_budget', 'no_decision', 'requirements', 'other'],
			array_column($inputs[0]['options'], 'value')
		);
	}//end testLosingStampsTheCloseDateAndRequiresNoReason()

	/**
	 * Reopening a lead clears both dates and the lost reason with its note.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/commercial-dashboard/spec.md#scenario-a-won-lead-is-reopened
	 * @spec openspec/specs/commercial-dashboard/spec.md#scenario-a-lost-lead-is-reopened
	 */
	public function testReopeningClearsTheDatesAndTheReason(): void {
		$this->assertSame(
			['wonAt' => null, 'closedAt' => null, 'lostReason' => null, 'lostReasonNote' => null],
			$this->setFields(transition: 'reopen')
		);
	}//end testReopeningClearsTheDatesAndTheReason()
}//end class
