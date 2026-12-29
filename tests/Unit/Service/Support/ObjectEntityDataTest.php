<?php

/**
 * Behavioural tests for the ObjectEntityData trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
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

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\ObjectEntityData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Whatever shape an object comes in, its data comes out as a plain array.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\ObjectEntityData::class)]
class ObjectEntityDataTest extends TestCase {

	/**
	 * Read the data of an object through the trait.
	 *
	 * @param mixed $object The object, array or anything else.
	 *
	 * @return array<string, mixed>
	 */
	private function read(mixed $object): array {
		$host = new class {
			use ObjectEntityData;

			/**
			 * @param mixed $object The object.
			 *
			 * @return array<string, mixed>
			 */
			public static function read(mixed $object): array {
				return self::data($object);
			}
		};

		return $host::read($object);
	}//end read()

	/**
	 * An array passes through untouched.
	 *
	 * @return void
	 */
	public function testArrayPassesThrough(): void {
		$this->assertSame(['a' => 1], $this->read(['a' => 1]));
	}//end testArrayPassesThrough()

	/**
	 * An entity with getObject() gives its object data.
	 *
	 * @return void
	 */
	public function testGetObjectWins(): void {
		$entity = new class {
			/**
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['title' => 'from getObject'];
			}

			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['title' => 'from jsonSerialize'];
			}
		};

		$this->assertSame(['title' => 'from getObject'], $this->read($entity));
	}//end testGetObjectWins()

	/**
	 * Without getObject(), jsonSerialize() is used.
	 *
	 * @return void
	 */
	public function testJsonSerializeIsTheFallback(): void {
		$entity = new class implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['title' => 'from jsonSerialize'];
			}
		};

		$this->assertSame(['title' => 'from jsonSerialize'], $this->read($entity));
	}//end testJsonSerializeIsTheFallback()

	/**
	 * Anything else reads as empty.
	 *
	 * @return void
	 */
	public function testUnknownShapesReadAsEmpty(): void {
		$this->assertSame([], $this->read(new \stdClass()));
		$this->assertSame([], $this->read('text'));
		$this->assertSame([], $this->read(null));
	}//end testUnknownShapesReadAsEmpty()
}//end class
