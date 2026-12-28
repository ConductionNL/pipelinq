<?php

/**
 * Unit tests for CommercialRecords.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Error;
use OCA\Pipelinq\Service\CommercialRecords;
use PHPUnit\Framework\TestCase;

/**
 * The commercial records are the leads and the point-of-sale rows, kept apart.
 */
class CommercialRecordsPr6053Test extends TestCase {

	/**
	 * The records keep the leads and the point-of-sale rows, each in its own list.
	 *
	 * @return void
	 */
	public function testKeepsTheLeadsAndThePosRowsApart(): void {
		$leads   = [['id' => 'lead-1', 'value' => 900.0]];
		$pos     = [['id' => 'tx-1', 'total' => 45.5], ['id' => 'tx-2', 'total' => 12.0]];
		$records = new CommercialRecords(leads: $leads, pos: $pos);

		$this->assertSame(expected: $leads, actual: $records->leads);
		$this->assertSame(expected: $pos, actual: $records->pos);
	}//end testKeepsTheLeadsAndThePosRowsApart()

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
