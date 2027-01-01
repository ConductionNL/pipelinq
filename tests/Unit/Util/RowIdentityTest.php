<?php

/**
 * Behavioural tests for the RowIdentity trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\RowIdentity;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * A row's identity is its @self id or uuid, then its own id or uuid, else null.
 */
#[CoversTrait(RowIdentity::class)]
class RowIdentityTest extends TestCase {

	/**
	 * Read a row's identity through a host that uses the trait.
	 *
	 * @param array<string,mixed> $row The row.
	 *
	 * @return string|null The identity.
	 */
	private function identity(array $row): ?string {
		$host = new class {
			use RowIdentity;

			/**
			 * Expose the trait method.
			 *
			 * @param array<string,mixed> $row The row.
			 *
			 * @return string|null The identity.
			 */
			public function read(array $row): ?string {
				return $this->rowIdentity(row: $row);
			}
		};

		return $host->read(row: $row);
	}//end identity()

	/**
	 * The @self id wins over every other field.
	 *
	 * @return void
	 */
	public function testSelfIdWinsOverEverythingElse(): void {
		$row = ['@self' => ['id' => 'self-id', 'uuid' => 'self-uuid'], 'id' => 'row-id', 'uuid' => 'row-uuid'];

		$this->assertSame('self-id', $this->identity(row: $row));
	}//end testSelfIdWinsOverEverythingElse()

	/**
	 * Without a @self id, the @self uuid is used.
	 *
	 * @return void
	 */
	public function testSelfUuidIsUsedWhenSelfHasNoId(): void {
		$this->assertSame('self-uuid', $this->identity(row: ['@self' => ['uuid' => 'self-uuid'], 'id' => 'row-id']));
	}//end testSelfUuidIsUsedWhenSelfHasNoId()

	/**
	 * A @self block without an identity falls back to the row's own id.
	 *
	 * @return void
	 */
	public function testRowIdIsUsedWhenSelfCarriesNoIdentity(): void {
		$this->assertSame('row-id', $this->identity(row: ['@self' => ['created' => 'x'], 'id' => 'row-id', 'uuid' => 'row-uuid']));
	}//end testRowIdIsUsedWhenSelfCarriesNoIdentity()

	/**
	 * A @self that is not an array is ignored; the uuid is the last resort.
	 *
	 * @return void
	 */
	public function testNonArraySelfIsIgnoredAndUuidIsTheLastResort(): void {
		$this->assertSame('row-uuid', $this->identity(row: ['@self' => 'not-an-array', 'uuid' => 'row-uuid']));
	}//end testNonArraySelfIsIgnoredAndUuidIsTheLastResort()

	/**
	 * A numeric id is returned as a string.
	 *
	 * @return void
	 */
	public function testNumericIdIsCastToString(): void {
		$this->assertSame('42', $this->identity(row: ['id' => 42]));
		$this->assertSame('7', $this->identity(row: ['@self' => ['id' => 7]]));
	}//end testNumericIdIsCastToString()

	/**
	 * A row with no identity anywhere gives null.
	 *
	 * @return void
	 */
	public function testRowWithoutIdentityGivesNull(): void {
		$this->assertNull($this->identity(row: []));
		$this->assertNull($this->identity(row: ['@self' => [], 'name' => 'x']));
	}//end testRowWithoutIdentityGivesNull()
}//end class
