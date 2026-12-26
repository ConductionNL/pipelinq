<?php

/**
 * Unit tests for the CallReviewStore trait: a call review is loaded and saved in its own register and schema.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Storage helper of the call review controller, the call review spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Support\CallReviewStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The storage of a call review.
 */
class CallReviewStoreTest extends TestCase {

	/**
	 * A host of the trait over the object service and logger.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return object The host with `load` and `save`.
	 */
	private function host(ObjectServiceInterface $objects, LoggerInterface $logger): object {
		return new class ($objects, $logger) {
			use CallReviewStore;

			public function __construct(
				private ObjectServiceInterface $objectService,
				private LoggerInterface $logger,
			) {
			}

			public function load(string $id, array $where): ?array {
				return $this->loadReview($id, $where);
			}

			public function save(array $review, string $id, array $where): ?object {
				return $this->saveReview($review, $id, $where);
			}
		};
	}

	/**
	 * Without a register or schema nothing is looked up.
	 *
	 * @return void
	 */
	public function testLoadWithoutRegisterOrSchemaIsNull(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');
		$host = $this->host($objects, $this->createMock(LoggerInterface::class));

		$this->assertNull($host->load('r1', ['register' => '', 'schema' => 's1']));
		$this->assertNull($host->load('r1', ['register' => 'reg', 'schema' => '']));
	}

	/**
	 * A found review is returned as its data, in the configured register and schema.
	 *
	 * @return void
	 */
	public function testLoadReturnsTheReviewData(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['id' => 'r1', 'points' => []]);
		$seen = null;
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($entity, &$seen) {
				$seen = [$id, $options->register, $options->schema];

				return $entity;
			}
		);

		$review = $this->host($objects, $this->createMock(LoggerInterface::class))->load('r1', ['register' => 'reg', 'schema' => 'sch']);

		$this->assertSame(['id' => 'r1', 'points' => []], $review);
		$this->assertSame(['r1', 'reg', 'sch'], $seen);
	}

	/**
	 * A missing review and a failing lookup both read as no review.
	 *
	 * @return void
	 */
	public function testMissingOrFailingLookupIsNull(): void {
		$missing = $this->createMock(ObjectServiceInterface::class);
		$missing->method('find')->willReturn(null);
		$failing = $this->createMock(ObjectServiceInterface::class);
		$failing->method('find')->willThrowException(new RuntimeException('down'));
		$where = ['register' => 'reg', 'schema' => 'sch'];

		$this->assertNull($this->host($missing, $this->createMock(LoggerInterface::class))->load('r1', $where));
		$this->assertNull($this->host($failing, $this->createMock(LoggerInterface::class))->load('r1', $where));
	}

	/**
	 * A review is saved under its uuid in the configured register and schema.
	 *
	 * @return void
	 */
	public function testSaveWritesUnderTheUuid(): void {
		$saved = $this->createMock(ObjectEntityInterface::class);
		$seen = null;
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use ($saved, &$seen) {
				$seen = [$object, $options->uuid, $options->target->register, $options->target->schema];

				return $saved;
			}
		);

		$result = $this->host($objects, $this->createMock(LoggerInterface::class))->save(['agreed' => true], 'r1', ['register' => 'reg', 'schema' => 'sch']);

		$this->assertSame($saved, $result);
		$this->assertSame([['agreed' => true], 'r1', 'reg', 'sch'], $seen);
	}

	/**
	 * A save that fails is logged with the review id and answers null.
	 *
	 * @return void
	 */
	public function testFailedSaveIsLoggedAndNull(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('coaching point'),
			['reviewId' => 'r1', 'exception' => 'locked']
		);

		$this->assertNull($this->host($objects, $logger)->save([], 'r1', ['register' => 'reg', 'schema' => 'sch']));
	}
}//end class
