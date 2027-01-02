<?php

/**
 * Unit tests for the Pipelinq CommercialRecords.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/commercial-dashboard/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\CommercialRecords;
use PHPUnit\Framework\TestCase;

/**
 * The records keep leads and POS rows apart, in the order given.
 */
class CommercialRecordsTest extends TestCase {
	/**
	 * Leads and POS rows are not mixed up.
	 *
	 * @return void
	 */
	public function testKeepsLeadsAndPosRowsApart(): void {
		$records = new CommercialRecords(leads: [['id' => 1], ['id' => 2]], pos: [['total' => 9.5]]);

		$this->assertSame([['id' => 1], ['id' => 2]], $records->leads);
		$this->assertSame([['total' => 9.5]], $records->pos);
	}//end testKeepsLeadsAndPosRowsApart()

	/**
	 * The leads cannot be replaced.
	 *
	 * @return void
	 */
	public function testTheLeadsCannotBeReplaced(): void {
		$records = new CommercialRecords(leads: [], pos: []);

		$this->expectException(exception: Error::class);
		$records->leads = [['id' => 'lead-2']];
	}//end testTheLeadsCannotBeReplaced()
}//end class
