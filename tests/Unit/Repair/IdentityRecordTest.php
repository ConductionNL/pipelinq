<?php

/**
 * Unit tests for IdentityRecord.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/unify-client-contact/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\Pipelinq\Repair\IdentityRecord;
use PHPUnit\Framework\TestCase;

/**
 * An identity record keeps the object and the UUID it is saved under.
 */
class IdentityRecordTest extends TestCase {
	/**
	 * A record with a UUID keeps both values.
	 *
	 * @return void
	 */
	public function testKeepsTheObjectAndTheUuid(): void {
		$record = new IdentityRecord(object: ['id' => 'o1', 'name' => 'Acme'], uuid: 'o1');

		$this->assertSame(['id' => 'o1', 'name' => 'Acme'], $record->object);
		$this->assertSame('o1', $record->uuid);
	}//end testKeepsTheObjectAndTheUuid()

	/**
	 * A record without a UUID is a new object.
	 *
	 * @return void
	 */
	public function testWithoutAUuidIsANewObject(): void {
		$this->assertNull((new IdentityRecord(object: ['new' => true]))->uuid);
	}//end testWithoutAUuidIsANewObject()
}//end class
