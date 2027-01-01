<?php

/**
 * Tests of the StoredObjectData and StoredReference traits.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Util
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Util;

use OCA\Pipelinq\Util\StoredObjectData;
use OCA\Pipelinq\Util\StoredReference;
use PHPUnit\Framework\TestCase;
use stdClass;
use PHPUnit\Framework\Attributes\CoversTrait;

/**
 * The row data and reference readers the quote services and listeners share.
 */
#[CoversTrait(\OCA\Pipelinq\Util\StoredObjectData::class)]
#[CoversTrait(\OCA\Pipelinq\Util\StoredReference::class)]
final class StoredRowReadsTest extends TestCase {
	/**
	 * A host class exposing both traits' private static methods.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class () {
			use StoredObjectData;
			use StoredReference;

			/**
			 * @param mixed $row A row.
			 *
			 * @return array<string, mixed> Its data.
			 */
			public function data(mixed $row): array {
				return self::dataOf(row: $row);
			}

			/**
			 * @param mixed $value A reference.
			 *
			 * @return string Its id.
			 */
			public function ref(mixed $value): string {
				return self::reference(value: $value);
			}
		};
	}//end host()

	/**
	 * An entity answering its object and uuid.
	 *
	 * @param array<string, mixed> $object The object data.
	 * @param string               $uuid   The uuid.
	 *
	 * @return object The entity.
	 */
	private function entity(array $object, string $uuid): object {
		return new class ($object, $uuid) {
			/**
			 * @param array<string, mixed> $object The object data.
			 * @param string               $uuid   The uuid.
			 */
			public function __construct(private array $object, private string $uuid) {
			}

			/**
			 * @return array<string, mixed> The object data.
			 */
			public function getObject(): array {
				return $this->object;
			}

			/**
			 * @return string The uuid.
			 */
			public function getUuid(): string {
				return $this->uuid;
			}
		};
	}//end entity()

	/**
	 * An array row passes through; an entity yields its object with its uuid as the missing id.
	 *
	 * @return void
	 */
	public function testDataOfReadsArraysAndEntities(): void {
		$host = $this->host();
		$this->assertSame(['id' => 'a', 'x' => 1], $host->data(['id' => 'a', 'x' => 1]));
		$this->assertSame(['x' => 1, 'id' => 'u-1'], $host->data($this->entity(['x' => 1], 'u-1')));
		$this->assertSame(['id' => 'kept'], $host->data($this->entity(['id' => 'kept'], 'u-2')));
		$bare = new class () {
			/**
			 * @return array<string, mixed> The object data.
			 */
			public function getObject(): array {
				return ['y' => 2];
			}
		};
		$this->assertSame(['y' => 2], $host->data($bare));
	}//end testDataOfReadsArraysAndEntities()

	/**
	 * A reference is a trimmed string, or the id (else uuid) of an array; anything else is ''.
	 *
	 * @return void
	 */
	public function testReferenceIsAPlainTrimmedId(): void {
		$host = $this->host();
		$this->assertSame('abc', $host->ref('  abc '));
		$this->assertSame('i', $host->ref(['id' => 'i', 'uuid' => 'u']));
		$this->assertSame('u', $host->ref(['uuid' => 'u']));
		$this->assertSame('', $host->ref([]));
		$this->assertSame('', $host->ref(5));
		$this->assertSame('', $host->ref(new stdClass()));
		$this->assertSame('', $host->ref(null));
	}//end testReferenceIsAPlainTrimmedId()
}//end class
