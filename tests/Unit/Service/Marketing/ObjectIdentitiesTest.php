<?php

/**
 * Tests for ObjectIdentities.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/marketing-articles/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\Marketing\ObjectIdentities;
use PHPUnit\Framework\TestCase;

/**
 * Every identity an object answers to, each once.
 */
class ObjectIdentitiesTest extends TestCase {

	/**
	 * Uuid, id and slug, top level before `@self`, without blanks or repeats.
	 *
	 * @return void
	 */
	public function testEveryIdentityOnceInOrder(): void {
		$object = [
			'uuid'  => 'u-1',
			'id'    => 7,
			'slug'  => '',
			'@self' => ['uuid' => 'u-1', 'id' => 'self-id', 'slug' => 'welkom'],
		];

		$this->assertSame(['u-1', '7', 'self-id', 'welkom'], ObjectIdentities::all(object: $object));
	}//end testEveryIdentityOnceInOrder()

	/**
	 * Non-scalar values and a non-array `@self` are ignored.
	 *
	 * @return void
	 */
	public function testIgnoresWhatIsNoIdentity(): void {
		$this->assertSame([], ObjectIdentities::all(object: ['uuid' => ['x'], 'id' => null, '@self' => 'nope']));
		$this->assertSame(['s'], ObjectIdentities::all(object: ['@self' => ['slug' => 's', 'name' => 'n']]));
		$this->assertSame([], ObjectIdentities::all(object: []));
	}//end testIgnoresWhatIsNoIdentity()
}//end class
