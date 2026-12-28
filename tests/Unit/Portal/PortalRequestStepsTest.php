<?php

/**
 * Tests for PortalRequestSteps.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Portal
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

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalRequestSteps;
use OCA\Pipelinq\Portal\PortalRequestTypes;
use PHPUnit\Framework\TestCase;

/**
 * The request form runs in three steps and takes attachments as files.
 */
class PortalRequestStepsTest extends TestCase {
	/**
	 * The form runs Soort en details, Bijlagen, then a review titled Verstuur.
	 *
	 * @return void
	 */
	public function testTheRequestRunsInThreeSteps(): void {
		$steps = PortalRequestSteps::steps();
		$this->assertSame(
			expected: ['Soort en details', 'Bijlagen', 'Verstuur'],
			actual: array_column(array: $steps, column_key: 'title')
		);
		$this->assertSame(expected: ['attachmentIds'], actual: $steps[1]['fields']);
		$this->assertTrue(condition: $steps[2]['review']);
		$this->assertArrayNotHasKey(key: 'fields', array: $steps[2]);
		$this->assertSame(expected: 'requestType', actual: $steps[0]['fields'][0]);
		$this->assertSame(expected: 'Verder naar bijlagen', actual: $steps[0]['nextLabel']);
		$this->assertArrayNotHasKey(key: 'nextLabel', array: $steps[1]);
	}//end testTheRequestRunsInThreeSteps()

	/**
	 * Every field of the action sits in exactly one step.
	 *
	 * @return void
	 */
	public function testEveryFieldSitsInOneStep(): void {
		$stepped = [];
		foreach (PortalRequestSteps::steps() as $step) {
			foreach (($step['fields'] ?? []) as $field) {
				$stepped[] = $field;
			}
		}

		$fields = ['title', 'description', 'category', ...PortalRequestTypes::fields(), PortalRequestSteps::ATTACHMENTS];
		sort($stepped);
		sort($fields);
		$this->assertSame(expected: $fields, actual: $stepped);
	}//end testEveryFieldSitsInOneStep()

	/**
	 * The attachments are the ticket's attachmentIds as a portal file field.
	 *
	 * @return void
	 */
	public function testTheAttachmentsAreAFileField(): void {
		$config = PortalRequestSteps::attachmentsConfig();
		$this->assertSame(expected: 'attachmentIds', actual: PortalRequestSteps::ATTACHMENTS);
		$this->assertSame(expected: 'file', actual: $config['type']);
		$this->assertTrue(condition: $config['multiple']);
		$this->assertSame(expected: 20, actual: $config['maxSizeMb']);
	}//end testTheAttachmentsAreAFileField()
	/**
	 * The request may be kept as a draft for thirty days, with the board's
	 * "Bewaar als concept" on its button.
	 *
	 * @return void
	 */
	public function testTheRequestKeepsADraftWithTheBoardsLabel(): void {
		$action = PortalRequestTypes::withSteps(action: ['fields' => ['title'], 'fieldConfigs' => []]);
		$this->assertSame(expected: ['retentionDays' => 30], actual: $action['draft']);
		$this->assertSame(expected: 'Bewaar als concept', actual: $action['draftLabel']);
		$this->assertSame(expected: ['title', 'attachmentIds'], actual: $action['fields']);
	}//end testTheRequestKeepsADraftWithTheBoardsLabel()

}//end class
