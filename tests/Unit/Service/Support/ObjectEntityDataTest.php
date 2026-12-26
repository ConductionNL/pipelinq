<?php

/**
 * Unit tests for the ObjectEntityData trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use JsonSerializable;
use OCA\Pipelinq\Service\Support\ObjectEntityData;
use PHPUnit\Framework\TestCase;

/**
 * The trait reads the data of an object in whichever form OpenRegister hands it back.
 *
 * @spec exclude shared plumbing of the classes that use it, no spec surface of its own.
 */
final class ObjectEntityDataTest extends TestCase {

	/**
	 * Reads data through the trait's static method.
	 *
	 * @param mixed $object The object.
	 *
	 * @return array The data.
	 */
	private static function read(mixed $object): array {
		$host = new class {
			use ObjectEntityData;

			public static function of(mixed $object): array {
				return self::data($object);
			}
		};

		return $host::of($object);
	}//end read()

	/**
	 * An array is its own data.
	 *
	 * @return void
	 */
	public function testArrayIsItsOwnData(): void {
		$this->assertSame(['a' => 1], self::read(['a' => 1]));
	}//end testArrayIsItsOwnData()

	/**
	 * An entity answers its object; getObject wins over jsonSerialize.
	 *
	 * @return void
	 */
	public function testEntityAnswersItsObject(): void {
		$entity = new class implements JsonSerializable {
			public function getObject(): array {
				return ['name' => 'from getObject'];
			}

			public function jsonSerialize(): array {
				return ['name' => 'from jsonSerialize'];
			}
		};

		$this->assertSame(['name' => 'from getObject'], self::read($entity));
	}//end testEntityAnswersItsObject()

	/**
	 * A serialisable object without getObject answers its serialised form.
	 *
	 * @return void
	 */
	public function testSerialisableObjectAnswersItsJson(): void {
		$object = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['name' => 'json'];
			}
		};

		$this->assertSame(['name' => 'json'], self::read($object));
	}//end testSerialisableObjectAnswersItsJson()

	/**
	 * Anything else has no data.
	 *
	 * @return void
	 */
	public function testAnythingElseIsEmpty(): void {
		$this->assertSame([], self::read(null));
		$this->assertSame([], self::read('text'));
		$this->assertSame([], self::read(new \stdClass()));
	}//end testAnythingElseIsEmpty()
}//end class
