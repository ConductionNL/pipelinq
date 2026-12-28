<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Letter;

use JsonSerializable;
use OCA\Pipelinq\Service\Letter\FilinqTemplateRows;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the rows Filinq's template list and preview answer.
 *
 * @spec openspec/specs/client-letters/spec.md#requirement-a-user-makes-a-letter-for-a-client-from-a-filinq-template-req-wlt-001
 */
class FilinqTemplateRowsTest extends TestCase {

	/**
	 * A preview field keeps its label, value, source and filled flag; a field
	 * without a label is named by its path.
	 *
	 * @return void
	 */
	public function testPreviewFieldsKeepTheirLabelAndFallBackToThePath(): void {
		$fields = (new FilinqTemplateRows())->previewFields(
			result: [
				'fields' => [
					['label' => 'Client name', 'value' => 'Bakkerij De Graaf', 'source' => 'client', 'filled' => true],
					['path' => 'client.address', 'value' => null],
				],
			]
		);

		$this->assertSame(
			expected: [
				['label' => 'Client name', 'value' => 'Bakkerij De Graaf', 'source' => 'client', 'filled' => true],
				['label' => 'client.address', 'value' => '', 'source' => '', 'filled' => false],
			],
			actual: $fields
		);
	}//end testPreviewFieldsKeepTheirLabelAndFallBackToThePath()

	/**
	 * A preview without fields answers no fields.
	 *
	 * @return void
	 */
	public function testPreviewWithoutFieldsAnswersNone(): void {
		$this->assertSame(expected: [], actual: (new FilinqTemplateRows())->previewFields(result: []));
	}//end testPreviewWithoutFieldsAnswersNone()

	/**
	 * A serialisable row is read through jsonSerialize, an array row as it is.
	 *
	 * @return void
	 */
	public function testRowOfReadsASerialisableRowAndAnArray(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'tpl-1', 'name' => 'Quote'];
			}//end jsonSerialize()
		};
		$rows   = new FilinqTemplateRows();

		$this->assertSame(expected: ['id' => 'tpl-1', 'name' => 'Quote'], actual: $rows->rowOf(row: $entity));
		$this->assertSame(expected: ['id' => 'tpl-2'], actual: $rows->rowOf(row: ['id' => 'tpl-2']));
	}//end testRowOfReadsASerialisableRowAndAnArray()

	/**
	 * A template is summarised by id, name, description and slug; the id may
	 * come from @self or the uuid, and a template without a name is named by its id.
	 *
	 * @return void
	 */
	public function testSummariseNamesTheTemplateAndKeepsItsSlug(): void {
		$rows = new FilinqTemplateRows();

		$this->assertSame(
			expected: ['id' => 'tpl-1', 'name' => 'Quote', 'description' => 'A quote letter', 'slug' => 'quote'],
			actual: $rows->summarise(row: ['id' => 'tpl-1', 'name' => ' Quote ', 'description' => 'A quote letter', 'slug' => ' quote '])
		);
		$this->assertSame(
			expected: ['id' => 'tpl-2', 'name' => 'tpl-2', 'description' => ''],
			actual: $rows->summarise(row: ['@self' => ['id' => 'tpl-2'], 'name' => '  ', 'slug' => ''])
		);
		$this->assertSame(expected: 'tpl-3', actual: $rows->summarise(row: ['uuid' => 'tpl-3'])['id']);
	}//end testSummariseNamesTheTemplateAndKeepsItsSlug()

	/**
	 * A row without any id is no template.
	 *
	 * @return void
	 */
	public function testSummariseDropsARowWithoutAnId(): void {
		$this->assertNull(actual: (new FilinqTemplateRows())->summarise(row: ['name' => 'Orphan']));
	}//end testSummariseDropsARowWithoutAnId()
}//end class
