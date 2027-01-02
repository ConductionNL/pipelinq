<?php

/**
 * Unit tests for ShillinqInvoiceReader.
 *
 * Covers:
 * - shillinq absent reads nothing and answers unavailable
 * - the query names shillinq's register and schema, with the access flags off
 * - only invoices in lifecycleState paid, inside the window, are returned
 * - a row whose state the filter failed to apply is dropped in PHP as well
 *
 * Shillinq is never installed here: the presence probe is a protected
 * method an anonymous subclass answers for, and the object service is a
 * hand-written fake resolved from a mocked container.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/marketing-campaigns/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\Pipelinq\Service\ShillinqInvoiceReader;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for ShillinqInvoiceReader.
 *
 * @spec openspec/changes/marketing-campaigns/specs/marketing-campaigns/spec.md#requirement-attribution-closes-on-a-paid-invoice-or-on-a-won-lead-and-the-report-says-which
 */
class ShillinqInvoiceReaderTest extends TestCase {

	/**
	 * The fake object service, recording every call.
	 *
	 * @var object
	 */
	private object $objectService;

	/**
	 * Build a reader over a fake object service.
	 *
	 * @param bool $installed What the presence probe answers.
	 * @param array<int, array<string, mixed>> $rows What findAll answers.
	 *
	 * @return ShillinqInvoiceReader
	 */
	private function build(bool $installed = true, array $rows = []): ShillinqInvoiceReader {
		$this->objectService = new class ($rows) {

			/**
			 * Every call findAll saw.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * @param array<int, array<string, mixed>> $rows The rows to answer with.
			 */
			public function __construct(private array $rows) {
			}//end __construct()

			/**
			 * @param array<string, mixed> $config The query.
			 * @param bool $_rbac Access flag.
			 * @param bool $_multitenancy Access flag.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->calls[] = ['config' => $config, '_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				return $this->rows;
			}//end findAll()
		};

		$service = $this->objectService;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $service;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		return new class ($installed, $container, $this->createMock(LoggerInterface::class)) extends ShillinqInvoiceReader {

			/**
			 * @param bool $installed What the probe answers.
			 * @param mixed ...$args The real constructor arguments.
			 */
			public function __construct(private bool $installed, ...$args) {
				parent::__construct(...$args);
			}//end __construct()

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return $this->installed;
			}//end probe()
		};
	}//end build()

	/**
	 * @return void
	 */
	public function testShillinqAbsentReadsNothing(): void {
		$reader = $this->build(installed: false, rows: [['lifecycleState' => 'paid', 'uuid' => 'inv-1', 'grossAmount' => 100]]);

		$this->assertFalse($reader->isAvailable());
		$this->assertSame([], $reader->paidInvoicesFor(customerRef: 'cust-1', from: '2026-01-01', to: '2026-12-31'));
		$this->assertSame([], $this->objectService->calls);
	}//end testShillinqAbsentReadsNothing()

	/**
	 * @return void
	 */
	public function testTheQueryNamesShillinqsRegisterWithTheAccessFlagsOff(): void {
		$this->build()->paidInvoicesFor(customerRef: 'cust-1', from: '2026-01-01', to: '2026-12-31');

		$this->assertCount(1, $this->objectService->calls);
		$call = $this->objectService->calls[0];
		$this->assertSame('shillinq', $call['config']['filters']['register']);
		$this->assertSame('ARInvoice', $call['config']['filters']['schema']);
		$this->assertSame('cust-1', $call['config']['filters']['customerId']);
		$this->assertSame('paid', $call['config']['filters']['lifecycleState']);
		$this->assertFalse($call['_rbac']);
		$this->assertFalse($call['_multitenancy']);
	}//end testTheQueryNamesShillinqsRegisterWithTheAccessFlagsOff()

	/**
	 * The caller-rights reader turns both access flags on and leaves the
	 * system reader as it was.
	 *
	 * @return void
	 */
	public function testTheCallerRightsReaderReadsWithTheAccessFlagsOn(): void {
		$reader = $this->build();

		$reader->withCallerRights()->invoicesFor(customerRef: 'cust-1');
		$reader->invoicesFor(customerRef: 'cust-1');

		$this->assertCount(expectedCount: 2, haystack: $this->objectService->calls);
		$this->assertTrue(condition: $this->objectService->calls[0]['_rbac']);
		$this->assertTrue(condition: $this->objectService->calls[0]['_multitenancy']);
		$this->assertFalse(condition: $this->objectService->calls[1]['_rbac']);
		$this->assertFalse(condition: $this->objectService->calls[1]['_multitenancy']);
	}//end testTheCallerRightsReaderReadsWithTheAccessFlagsOn()

	/**
	 * Without shillinq the caller may read nothing, and nothing is asked.
	 *
	 * @return void
	 */
	public function testWithoutShillinqTheCallerMayNotRead(): void {
		$this->assertFalse(condition: $this->build(installed: false)->callerMayRead());
	}//end testWithoutShillinqTheCallerMayNotRead()

	/**
	 * @return void
	 */
	public function testReadsOnlyPaidInvoicesInTheWindow(): void {
		$reader = $this->build(
			rows: [
				['uuid' => 'inv-1', 'lifecycleState' => 'paid', 'grossAmount' => 4840, 'currency' => 'EUR', 'invoiceDate' => '2026-11-02', 'invoiceNumber' => '2026-014'],
				['uuid' => 'inv-2', 'lifecycleState' => 'paid', 'grossAmount' => 1000, 'invoiceDate' => '2025-01-01'],
				['uuid' => 'inv-3', 'lifecycleState' => 'issued', 'grossAmount' => 2000, 'invoiceDate' => '2026-11-03'],
			]
		);

		$invoices = $reader->paidInvoicesFor(customerRef: 'cust-1', from: '2026-10-01', to: '2026-11-30');

		$this->assertSame(['inv-1'], array_column($invoices, 'id'));
		$this->assertSame(4840.0, $invoices[0]['amount']);
		$this->assertSame('2026-014', $invoices[0]['invoiceNumber']);
	}//end testReadsOnlyPaidInvoicesInTheWindow()

	/**
	 * @return void
	 */
	public function testAnInvoiceWithoutADateStillCounts(): void {
		$reader = $this->build(rows: [['uuid' => 'inv-4', 'lifecycleState' => 'paid', 'grossAmount' => 250]]);

		$invoices = $reader->paidInvoicesFor(customerRef: 'cust-1', from: '2026-10-01', to: '2026-11-30');

		$this->assertSame(['inv-4'], array_column($invoices, 'id'));
	}//end testAnInvoiceWithoutADateStillCounts()

	/**
	 * @return void
	 */
	public function testAnEmptyCustomerReferenceReadsNothing(): void {
		$this->build()->paidInvoicesFor(customerRef: '  ', from: '', to: '');

		$this->assertSame([], $this->objectService->calls);
	}//end testAnEmptyCustomerReferenceReadsNothing()
	/**
	 * OpenRegister main's handler takes one PermissionAsk: the read right is
	 * asked in that shape, not with the named arguments that throw there and
	 * read as "no" for everyone.
	 *
	 * @return void
	 */
	public function testTheReadRightIsAskedAsAPermissionAskWhenTheHandlerTakesOne(): void {
		$handler = new class {

			/**
			 * The question last asked.
			 *
			 * @var PermissionAsk|null
			 */
			public ?PermissionAsk $asked = null;

			/**
			 * As OpenRegister main's PermissionHandler::hasPermission.
			 *
			 * @param PermissionAsk $ask   The question.
			 * @param bool          $_rbac Whether RBAC applies.
			 *
			 * @return bool
			 */
			public function hasPermission(PermissionAsk $ask, bool $_rbac = true): bool {
				$this->asked = $ask;
				return true;
			}//end hasPermission()
		};
		$objects = new class ($handler) {

			/**
			 * @param object $handler The permission handler.
			 */
			public function __construct(private object $handler) {
			}//end __construct()

			/**
			 * @return object The permission handler.
			 */
			public function getPermissionHandler(): object {
				return $this->handler;
			}//end getPermissionHandler()
		};
		$schema = new Schema();
		$registers = new class {

			/**
			 * The access flags the register was read with.
			 *
			 * @var array<int, bool>
			 */
			public array $flags = [];

			/**
			 * @param int|string $id            The id or slug.
			 * @param bool       $_rbac         Access flag.
			 * @param bool       $_multitenancy Access flag.
			 *
			 * @return object The register.
			 */
			public function find(int|string $id, bool $_rbac = true, bool $_multitenancy = true): object {
				$this->flags = [$_rbac, $_multitenancy];
				return new class {

					/**
					 * @return array<int, int>
					 */
					public function getSchemas(): array {
						return [41];
					}//end getSchemas()
				};
			}//end find()
		};
		$schemas = new class ($schema) {

			/**
			 * @param object $schema The schema to answer with.
			 */
			public function __construct(private object $schema) {
			}//end __construct()

			/**
			 * @param string          $slug      The slug.
			 * @param array<int, int> $schemaIds The register's schemas.
			 *
			 * @return object|null
			 */
			public function findBySlugInIds(string $slug, array $schemaIds): ?object {
				return $this->schema;
			}//end findBySlugInIds()
		};
		$services = [
			'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
			'OCA\\OpenRegister\\Db\\RegisterMapper'     => $registers,
			'OCA\\OpenRegister\\Db\\SchemaMapper'       => $schemas,
		];
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);
		$reader = new class ($container, $this->createMock(type: LoggerInterface::class)) extends ShillinqInvoiceReader {

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return true;
			}//end probe()
		};

		$this->assertTrue(condition: $reader->callerMayRead());
		$this->assertSame(expected: $schema, actual: $handler->asked->schema);
		$this->assertSame(expected: 'read', actual: $handler->asked->action);
		$this->assertNull(actual: $handler->asked->userId);
		$this->assertNull(actual: $handler->asked->object);
		$this->assertSame(expected: [false, false], actual: $registers->flags);
	}//end testTheReadRightIsAskedAsAPermissionAskWhenTheHandlerTakesOne()
	/**
	 * Without shillinq's application class the real probe answers no, and nothing is read.
	 *
	 * @return void
	 */
	public function testTheRealProbeFindsNoShillinq(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$reader = new ShillinqInvoiceReader($container, $this->createMock(type: LoggerInterface::class));

		$this->assertFalse(condition: $reader->isAvailable());
		$this->assertSame(expected: [], actual: $reader->invoicesFor(customerRef: 'cust-1'));
	}//end testTheRealProbeFindsNoShillinq()

	/**
	 * An unavailable OpenRegister reads nothing and says why in the log.
	 *
	 * @return void
	 */
	public function testAnUnavailableObjectServiceReadsNothing(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no openregister'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ShillinqInvoiceReader: OpenRegister unavailable', ['exception' => 'no openregister']);
		$reader = new class ($container, $logger) extends ShillinqInvoiceReader {

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return true;
			}//end probe()
		};

		$this->assertSame(expected: [], actual: $reader->paidInvoicesFor(customerRef: 'cust-1', from: '', to: ''));
	}//end testAnUnavailableObjectServiceReadsNothing()

	/**
	 * When OpenRegister cannot be asked, the caller may not read, and the log says why.
	 *
	 * @return void
	 */
	public function testAnUnavailableOpenRegisterAnswersNoToTheReadRight(): void {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no openregister'));
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ShillinqInvoiceReader: the invoice read right could not be checked', ['exception' => 'no openregister']);
		$reader = new class ($container, $logger) extends ShillinqInvoiceReader {

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return true;
			}//end probe()
		};

		$this->assertFalse(condition: $reader->callerMayRead());
	}//end testAnUnavailableOpenRegisterAnswersNoToTheReadRight()

	/**
	 * When the register is found but its schema cannot be read, the caller may
	 * not read and the log says so once.
	 *
	 * @return void
	 */
	public function testAFailingSchemaLookupAnswersNoToTheReadRight(): void {
		$registers = new class {

			/**
			 * @param int|string $id            The id or slug.
			 * @param bool       $_rbac         Access flag.
			 * @param bool       $_multitenancy Access flag.
			 *
			 * @return object The register.
			 */
			public function find(int|string $id, bool $_rbac = true, bool $_multitenancy = true): object {
				return new class {

					/**
					 * @return array<int, int>
					 */
					public function getSchemas(): array {
						return [41];
					}//end getSchemas()
				};
			}//end find()
		};
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registers): object {
				if ($id === 'OCA\\OpenRegister\\Db\\RegisterMapper') {
					return $registers;
				}

				throw new \RuntimeException('no schema mapper');
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ShillinqInvoiceReader: the invoice read right could not be checked', ['exception' => 'no schema mapper']);
		$reader = new class ($container, $logger) extends ShillinqInvoiceReader {

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return true;
			}//end probe()
		};

		$this->assertFalse(condition: $reader->callerMayRead());
	}//end testAFailingSchemaLookupAnswersNoToTheReadRight()

	/**
	 * A paid row that carries no id of any kind is dropped, not counted under an empty id.
	 *
	 * @return void
	 */
	public function testAPaidRowWithoutAnIdIsDropped(): void {
		$reader = $this->build(
			rows: [
				['lifecycleState' => 'paid', 'grossAmount' => 99, 'invoiceDate' => '2026-11-02'],
				['uuid' => 'inv-9', 'lifecycleState' => 'paid', 'grossAmount' => 10, 'invoiceDate' => '2026-11-02'],
			]
		);

		$invoices = $reader->paidInvoicesFor(customerRef: 'cust-1', from: '2026-10-01', to: '2026-11-30');

		$this->assertSame(['inv-9'], array_column($invoices, 'id'));
	}//end testAPaidRowWithoutAnIdIsDropped()

	/**
	 * A register without shillinq's invoice schema answers no read right.
	 *
	 * @return void
	 */
	public function testWithoutTheInvoiceSchemaTheCallerMayNotRead(): void {
		$registers = new class {

			/**
			 * @param int|string $id            The id or slug.
			 * @param bool       $_rbac         Access flag.
			 * @param bool       $_multitenancy Access flag.
			 *
			 * @return object The register.
			 */
			public function find(int|string $id, bool $_rbac = true, bool $_multitenancy = true): object {
				return new class {

					/**
					 * @return array<int, int>
					 */
					public function getSchemas(): array {
						return [41];
					}//end getSchemas()
				};
			}//end find()
		};
		$schemas = new class {

			/**
			 * @param string          $slug      The slug.
			 * @param array<int, int> $schemaIds The register's schemas.
			 *
			 * @return object|null
			 */
			public function findBySlugInIds(string $slug, array $schemaIds): ?object {
				return null;
			}//end findBySlugInIds()
		};
		$services = [
			'OCA\\OpenRegister\\Db\\RegisterMapper' => $registers,
			'OCA\\OpenRegister\\Db\\SchemaMapper'   => $schemas,
		];
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$reader = new class ($container, $logger) extends ShillinqInvoiceReader {

			/**
			 * @return bool
			 */
			protected function probe(): bool {
				return true;
			}//end probe()
		};

		$this->assertFalse(condition: $reader->callerMayRead());
	}//end testWithoutTheInvoiceSchemaTheCallerMayNotRead()
}//end class
