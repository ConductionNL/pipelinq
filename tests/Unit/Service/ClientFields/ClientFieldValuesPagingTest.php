<?php

/**
 * Tests for ClientFieldValues::carriers: the clients with a value in a field
 * are read page by page, each client once, until no new client turns up.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\ClientFields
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

namespace OCA\Pipelinq\Tests\Unit\Service\ClientFields;

use OCA\Pipelinq\Service\ClientFields\ClientFieldValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Paging of the clients that carry a custom field.
 *
 *
 * @spec openspec/specs/client-management/spec.md#requirement-deleting-a-custom-client-field-names-its-cost-req-ccf-002
 */
#[CoversClass(\OCA\Pipelinq\Service\ClientFields\ClientFieldValues::class)]
#[UsesClass(\OCA\Pipelinq\Service\BookingFiguresService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedToArray::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class ClientFieldValuesPagingTest extends TestCase {
	/**
	 * A store that answers each findAll from a callback and counts the calls.
	 *
	 * @param callable(int): array<int, array<string, mixed>> $page The rows for an offset.
	 *
	 * @return object
	 */
	private static function store(callable $page): object {
		return new class($page) {
			/** @var array<int, int> */
			public array $offsets = [];

			/** @var callable */
			private $page;

			public function __construct(callable $page) {
				$this->page = $page;
			}

			public function findAll(array $config): array {
				$this->offsets[] = $config['offset'];
				return ($this->page)($config['offset']);
			}
		};
	}//end store()

	/**
	 * Rows c-<from> .. c-<from+count-1>; every third one has a value in `size`.
	 *
	 * @param int $from  The first number.
	 * @param int $count How many.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(int $from, int $count): array {
		$rows = [];
		for ($n = $from; $n < ($from + $count); $n++) {
			$rows[] = ['id' => 'c-'.$n, 'size' => (($n % 3) === 0 ? 'L' : '')];
		}

		return $rows;
	}//end rows()

	/**
	 * Full pages are followed by the next; a short page is the last one read.
	 *
	 * @return void
	 */
	public function testFullPagesAreFollowedUntilAShortOne(): void {
		$store = self::store(static fn (int $offset): array => self::rows(from: $offset, count: ($offset < 400 ? 200 : 50)));

		$found = (new ClientFieldValues(logger: new NullLogger()))->carriers(objects: $store, key: 'size');

		$this->assertSame([0, 200, 400], $store->offsets);
		$this->assertCount(150, $found);
		$this->assertSame(['id' => 'c-3', 'size' => 'L'], $found['c-3']);
	}//end testFullPagesAreFollowedUntilAShortOne()

	/**
	 * A store that ignores the offset answers the same full page again: reading
	 * stops once a page brings no new client.
	 *
	 * @return void
	 */
	public function testAPageWithoutNewClientsEndsTheRead(): void {
		$store = self::store(static fn (int $offset): array => self::rows(from: 0, count: 200));

		$found = (new ClientFieldValues(logger: new NullLogger()))->carriers(objects: $store, key: 'size');

		$this->assertSame([0, 200], $store->offsets);
		$this->assertCount(67, $found);
	}//end testAPageWithoutNewClientsEndsTheRead()

	/**
	 * The first row of a client counts; a later row of the same client is not read again.
	 *
	 * @return void
	 */
	public function testTheFirstRowOfAClientCounts(): void {
		$store = self::store(static fn (int $offset): array => [['id' => 'c-1', 'size' => ''], ['@self' => ['id' => 'c-1'], 'size' => 'XL'], ['size' => 'M']]);

		$found = (new ClientFieldValues(logger: new NullLogger()))->carriers(objects: $store, key: 'size');

		$this->assertSame([], $found);
	}//end testTheFirstRowOfAClientCounts()
}//end class
