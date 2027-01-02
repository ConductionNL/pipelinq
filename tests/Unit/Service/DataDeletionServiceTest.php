<?php

/**
 * Unit tests for DataDeletionService (AVG erasure of customer Bookings).
 *
 * These tests assert the NEW, authorized behaviour: booking erasure is routed
 * through OpenRegister's canonical, legal-hold-aware erasure
 * (`DataSubjectRequestService::erase` in `pseudonymise` mode, resolved lazily
 * from the DI container by {@see \OCA\Pipelinq\Service\DataDeletionService})
 * instead of the earlier named-field SHA-256 hashing. The critical retention
 * invariant — a Booking row held by the NL Boekhoudplicht 7-year retention
 * SURVIVES erasure — is verified here: held objects come back in the `held`
 * bucket and are never erased. The OR-absent safe path (container cannot resolve
 * the OR service) is also verified: it degrades to an empty summary.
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/pipelinq-avg-adopt-or-gdpr/design.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use OCA\Pipelinq\Kernel\Contracts\BrpCacheServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Service\BsnErasure;
use OCA\Pipelinq\Service\DataDeletionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Minimal fake of OR's GDPR capability for the DataDeletionService tests.
 *
 * Models legal-hold-aware field-level pseudonymise erasure: every matched object
 * is erased (row retained) unless its uuid is held, in which case it is reported
 * back in the `held` bucket and never mutated.
 */
class FakeBookingErase {

	/**
	 * Booking object uuids the erase will discover for the subject.
	 *
	 * @var array<int, string>
	 */
	public array $matchedUuids = [];

	/**
	 * Uuids that are held (legal hold / immutable) — reported, never erased.
	 *
	 * @var array<int, string>
	 */
	public array $heldUuids = [];

	/**
	 * Captured erase call arguments.
	 *
	 * @var array<string, mixed>|null
	 */
	public ?array $lastErase = null;

	/**
	 * Legal-hold-aware field-level pseudonymise erasure (row retained).
	 *
	 * @param ErasureRequest $request The subject, type filter, erase mode and dry-run flag.
	 *
	 * @return array<string, mixed> OR's erase summary.
	 */
	public function erase(ErasureRequest $request): array {
		$subjectId = $request->subjectId;
		$eraseMode = $request->eraseMode;
		$dryRun = $request->dryRun;
		$this->lastErase = ['subjectId' => $subjectId, 'type' => $request->type, 'eraseMode' => $eraseMode, 'dryRun' => $dryRun];

		$erased = [];
		$held = [];
		foreach ($this->matchedUuids as $uuid) {
			if (in_array($uuid, $this->heldUuids, true) === true) {
				$held[] = ['uuid' => $uuid, 'reason' => 'legal-hold'];
				continue;
			}

			$erased[] = ['uuid' => $uuid];
		}

		return [
			'subject' => $subjectId,
			'eraseMode' => $eraseMode,
			'dryRun' => $dryRun,
			'matchedCount' => count($this->matchedUuids),
			'erased' => $erased,
			'held' => $held,
			'failed' => [],
			'complete' => true,
		];
	}//end erase()
}//end class

/**
 * Tests for DataDeletionService.
 */
#[CoversClass(\OCA\Pipelinq\Service\DataDeletionService::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnErasure::class)]
class DataDeletionServiceTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var DataDeletionService
	 */
	private DataDeletionService $service;

	/**
	 * The fake OR erase backing the service.
	 *
	 * @var FakeBookingErase
	 */
	private FakeBookingErase $erase;

	/**
	 * Set up the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->erase = new FakeBookingErase();

		$container = self::containerResolving($this->erase);
		$this->service = new DataDeletionService(container: $container, logger: new NullLogger());
	}//end setUp()

	/**
	 * Build a DI container that resolves OR's request service to $fake, or, when
	 * $fake is null, models OR-absent by throwing for every id.
	 *
	 * @param FakeBookingErase|null $fake The fake OR erase, or null for OR-absent.
	 *
	 * @return ContainerInterface The container.
	 */
	private static function containerResolving(?FakeBookingErase $fake): ContainerInterface {
		return new class($fake) implements ContainerInterface {
			/**
			 * @param FakeBookingErase|null $fake The fake erase, or null for OR-absent.
			 */
			public function __construct(
				private ?FakeBookingErase $fake,
			) {
			}

			/**
			 * @param string $id The service id.
			 *
			 * @return mixed The service.
			 */
			public function get(string $id): mixed {
				if ($this->fake !== null && $id === DataDeletionService::OR_REQUEST_SERVICE) {
					return $this->fake;
				}

				throw new \RuntimeException('not found: ' . $id);
			}

			/**
			 * @param string $id The service id.
			 *
			 * @return bool Whether the service exists.
			 */
			public function has(string $id): bool {
				return ($this->fake !== null && $id === DataDeletionService::OR_REQUEST_SERVICE);
			}
		};
	}//end containerResolving()

	/**
	 * Returns the empty summary when the customer id is blank (no erase call).
	 *
	 * @return void
	 */
	public function testRejectsEmptyCustomerId(): void {
		$summary = $this->service->pseudonymizeCustomerBookings('');

		$this->assertSame(['bookings' => 0, 'held' => 0], $summary);
		$this->assertNull($this->erase->lastErase, 'No erase should occur for an empty id.');
	}//end testRejectsEmptyCustomerId()

	/**
	 * Delegates to OR's erase in pseudonymise mode with the customer as subject.
	 *
	 * @return void
	 */
	public function testDelegatesToOrEraseInPseudonymiseMode(): void {
		$this->erase->matchedUuids = ['b1', 'b2'];

		$summary = $this->service->pseudonymizeCustomerBookings('cust-7');

		$this->assertSame(2, $summary['bookings']);
		$this->assertSame(0, $summary['held']);
		$this->assertNotNull($this->erase->lastErase);
		$this->assertSame('cust-7', $this->erase->lastErase['subjectId']);
		$this->assertSame('pseudonymise', $this->erase->lastErase['eraseMode']);
		$this->assertFalse($this->erase->lastErase['dryRun']);
	}//end testDelegatesToOrEraseInPseudonymiseMode()

	/**
	 * CRITICAL retention invariant: a Booking held by the Boekhoudplicht 7-year
	 * retention (legal hold / immutable) SURVIVES erasure — it is reported in the
	 * `held` bucket and never erased. The row is retained; only unheld objects'
	 * PII is removed. This is the legal floor that must hold.
	 *
	 * @return void
	 */
	public function testHeldBookingRowSurvivesErasure(): void {
		$this->erase->matchedUuids = ['b1', 'b2-held'];
		$this->erase->heldUuids = ['b2-held'];

		$summary = $this->service->pseudonymizeCustomerBookings('cust-7');

		// The unheld booking is erased; the held (Boekhoudplicht) booking is kept.
		$this->assertSame(1, $summary['bookings'], 'Only the unheld booking is erased.');
		$this->assertSame(1, $summary['held'], 'The held Boekhoudplicht booking survives.');
	}//end testHeldBookingRowSurvivesErasure()

	/**
	 * A dry run reports matches/holds without mutating (dryRun passed through).
	 *
	 * @return void
	 */
	public function testDryRunPassesThroughWithoutMutating(): void {
		$this->erase->matchedUuids = ['b1'];

		$summary = $this->service->pseudonymizeCustomerBookings('cust-7', dryRun: true);

		$this->assertSame(1, $summary['bookings']);
		$this->assertNotNull($this->erase->lastErase);
		$this->assertTrue($this->erase->lastErase['dryRun']);
	}//end testDryRunPassesThroughWithoutMutating()

	/**
	 * OR-absent safe path: when the container cannot resolve OR's request
	 * service, erasure degrades to an empty summary instead of throwing.
	 *
	 * @return void
	 */
	public function testOrAbsentDegradesToEmptySummary(): void {
		$service = new DataDeletionService(
			container: self::containerResolving(null),
			logger: new NullLogger()
		);

		$summary = $service->pseudonymizeCustomerBookings('cust-7');

		$this->assertSame(['bookings' => 0, 'held' => 0], $summary);
	}//end testOrAbsentDegradesToEmptySummary()

	/**
	 * An OR erase that throws is logged and degrades to an empty summary.
	 *
	 * @return void
	 */
	public function testThrowingOrEraseIsLoggedAndDegrades(): void {
		$failing = new class extends FakeBookingErase {
			/**
			 * Fail the erase.
			 *
			 * @param ErasureRequest $request The request.
			 *
			 * @return array<string, mixed>
			 */
			public function erase(ErasureRequest $request): array {
				throw new \RuntimeException('OR is down');
			}//end erase()
		};
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Pipelinq AVG: OR erase failed', ['exception' => 'OR is down']);
		$service = new DataDeletionService(container: self::containerResolving($failing), logger: $logger);

		$this->assertSame(['bookings' => 0, 'held' => 0], $service->pseudonymizeCustomerBookings('cust-7'));
	}//end testThrowingOrEraseIsLoggedAndDegrades()

	/**
	 * A granted erasure of a BSN goes through BsnErasure: person and opt-out rows deleted, audit pseudonymised.
	 *
	 * @return void
	 */
	public function testEraseBsnDataRunsEveryBsnStep(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->expects(self::once())->method('erase')->with('123456782')->willReturn(1);
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$optOuts->expects(self::once())->method('erase')->with('123456782')->willReturn(1);
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->expects(self::once())->method('pseudonymise')->with('123456782')->willReturn(3);
		$erasure = new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::once())->method('get')->with(BsnErasure::class)->willReturn($erasure);

		$result = (new DataDeletionService(container: $container, logger: new NullLogger()))->eraseBsnData(rawBsn: '123456782');

		self::assertSame(['persons' => 1, 'optOuts' => 1, 'auditRecords' => 3], $result);
	}//end testEraseBsnDataRunsEveryBsnStep()

	/**
	 * Held, withheld or failed objects, or an incomplete summary, keep the BSN rows; the log has counts, not the BSN.
	 *
	 * @return void
	 */
	public function testKeptBackDataKeepsTheBsnRows(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = json_encode($context);
			}
		);
		$service = new DataDeletionService(container: $container, logger: $logger);

		foreach ([['held' => ['a', 'b']], ['withheld' => ['a']], ['failed' => ['a']], ['complete' => false]] as $summary) {
			self::assertNull($service->eraseBsnDataUnlessKeptBack(rawBsn: '123456782', summary: $summary));
		}

		self::assertSame(['{"kept":{"held":2}}', '{"kept":{"withheld":1}}', '{"kept":{"failed":1}}', '{"kept":{"incomplete":1}}'], $logged);
	}//end testKeptBackDataKeepsTheBsnRows()

	/**
	 * A summary with empty buckets still erases the BSN rows.
	 *
	 * @return void
	 */
	public function testACompleteSummaryErasesTheBsnRows(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->expects(self::once())->method('erase')->with('123456782')->willReturn(1);
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$optOuts->method('erase')->willReturn(0);
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->method('pseudonymise')->willReturn(0);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit));

		$result = (new DataDeletionService(container: $container, logger: new NullLogger()))->eraseBsnDataUnlessKeptBack(
			rawBsn: '123456782',
			summary: ['held' => [], 'withheld' => [], 'failed' => [], 'complete' => true]
		);

		self::assertSame(['persons' => 1, 'optOuts' => 0, 'auditRecords' => 0], $result);
	}//end testACompleteSummaryErasesTheBsnRows()

	/**
	 * An empty BSN erases nothing and resolves no service.
	 *
	 * @return void
	 */
	public function testEraseBsnDataIgnoresAnEmptyBsn(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		$result = (new DataDeletionService(container: $container, logger: new NullLogger()))->eraseBsnData(rawBsn: '');

		self::assertSame(['persons' => 0, 'optOuts' => 0, 'auditRecords' => 0], $result);
	}//end testEraseBsnDataIgnoresAnEmptyBsn()

	/**
	 * A failed erasure is reported to the caller, never logged as completed.
	 *
	 * @return void
	 */
	public function testEraseBsnDataReportsAFailedErasure(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->method('erase')->willThrowException(new \RuntimeException('locked'));
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->expects(self::never())->method('pseudonymise');
		$erasure = new BsnErasure(persons: $persons, optOuts: $this->createMock(OptOutServiceInterface::class), audit: $audit);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($erasure);
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects(self::never())->method('info');
		$logger->expects(self::once())->method('error');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('The BSN erasure failed');

		(new DataDeletionService(container: $container, logger: $logger))->eraseBsnData(rawBsn: '123456782');
	}//end testEraseBsnDataReportsAFailedErasure()

	/**
	 * A failed pseudonymisation of the audit records is reported and logged, with no completed line.
	 *
	 * @return void
	 */
	public function testEraseBsnDataReportsAFailedPseudonymisation(): void {
		$persons = $this->createMock(BrpCacheServiceInterface::class);
		$persons->method('erase')->willReturn(1);
		$optOuts = $this->createMock(OptOutServiceInterface::class);
		$optOuts->method('erase')->willReturn(1);
		$audit = $this->createMock(BsnAuditServiceInterface::class);
		$audit->method('pseudonymise')->willThrowException(new \RuntimeException('immutable'));
		$erasure = new BsnErasure(persons: $persons, optOuts: $optOuts, audit: $audit);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($erasure);
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects(self::never())->method('info');
		$logger->expects(self::once())->method('error');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('immutable');

		(new DataDeletionService(container: $container, logger: $logger))->eraseBsnData(rawBsn: '123456782');
	}//end testEraseBsnDataReportsAFailedPseudonymisation()
}//end class
