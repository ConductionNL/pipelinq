<?php

/**
 * BillingLineBookingBackfill: read and save failures, and lines without an id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Time;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\Time\BillingLineBookingBackfill;
use OCA\Pipelinq\Service\Time\HumaniqBookingRequest;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

#[CoversClass(\OCA\Pipelinq\Service\Time\BillingLineBookingBackfill::class)]
#[UsesClass(\OCA\Pipelinq\Service\ObjectPageReader::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class BillingLineBookingBackfillCoverageTest extends TestCase {

	/**
	 * The backfill over this container answer.
	 *
	 * @param ContainerInterface   $container The container.
	 * @param LoggerInterface      $logger    The logger.
	 * @param HumaniqBookingRequest|null $bookings The booking request.
	 *
	 * @return BillingLineBookingBackfill
	 */
	private function build(ContainerInterface $container, LoggerInterface $logger, ?HumaniqBookingRequest $bookings = null): BillingLineBookingBackfill {
		if ($bookings === null) {
			$bookings = $this->createMock(HumaniqBookingRequest::class);
			$bookings->method('isAvailable')->willReturn(true);
		}
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);

		return new BillingLineBookingBackfill(container: $container, apps: $apps, bookings: $bookings, logger: $logger);
	}//end build()

	/**
	 * A container answering this object service.
	 *
	 * @param object $objects The object service.
	 *
	 * @return ContainerInterface
	 */
	private function containerWith(object $objects): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		return $container;
	}//end containerWith()

	/**
	 * A container that cannot build the object service means no OpenRegister.
	 *
	 * @return void
	 */
	public function testUnresolvableObjectServiceIsNoOpenRegister(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('nope'));

		self::assertSame(
			['status' => 'no-openregister', 'booked' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0],
			$this->build($container, $this->createMock(LoggerInterface::class))->run()
		);
	}//end testUnresolvableObjectServiceIsNoOpenRegister()

	/**
	 * A read that fails is logged and reported, with nothing booked.
	 *
	 * @return void
	 */
	public function testReadFailureIsReported(): void {
		$objects = new class extends FakeBillingLineObjects {
			/**
			 * @param array<string, mixed> $config The query.
			 * @param bool $_rbac Rights.
			 * @param bool $_multitenancy Tenancy.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new RuntimeException('db down');
			}
		};
		$bookings = $this->createMock(HumaniqBookingRequest::class);
		$bookings->method('isAvailable')->willReturn(true);
		$bookings->expects($this->never())->method('bookingFor');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'BillingLineBookingBackfill: the billing lines could not be read',
			['exception' => 'db down']
		);

		self::assertSame(
			['status' => 'read-failed', 'booked' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0],
			$this->build($this->containerWith($objects), $logger, $bookings)->run()
		);
	}//end testReadFailureIsReported()

	/**
	 * A save that throws counts as failed and is logged; a row without an id is skipped.
	 *
	 * @return void
	 */
	public function testSaveFailureAndRowWithoutId(): void {
		$objects = new class extends FakeBillingLineObjects {
			/**
			 * @param array<string, mixed> $config The query.
			 * @param bool $_rbac Rights.
			 * @param bool $_multitenancy Tenancy.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				if ((int)($config['offset'] ?? 0) > 0) {
					return [];
				}
				return [
					['uuid' => 'line-1', 'title' => 'Advies', 'hours' => 4],
					['title' => 'Geen id', 'hours' => 1],
				];
			}

			/**
			 * @param array<string, mixed> $object The data.
			 * @param ObjectSaveOptions $options The options.
			 * @param bool $_rbac Rights.
			 * @param bool $_multitenancy Tenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				throw new RuntimeException('locked');
			}
		};
		$bookings = $this->createMock(HumaniqBookingRequest::class);
		$bookings->method('isAvailable')->willReturn(true);
		$bookings->expects($this->once())->method('bookingFor')->with('line-1', ['title' => 'Advies', 'hours' => 4])
			->willReturn(['status' => 'booked', 'entryId' => 'te-1', 'reason' => '']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'BillingLineBookingBackfill: a line could not be pointed at its booking',
			['line' => 'line-1', 'exception' => 'locked']
		);

		self::assertSame(
			['status' => 'done', 'booked' => 0, 'skipped' => 1, 'refused' => 0, 'failed' => 1],
			$this->build($this->containerWith($objects), $logger, $bookings)->run()
		);
	}//end testSaveFailureAndRowWithoutId()
}//end class
