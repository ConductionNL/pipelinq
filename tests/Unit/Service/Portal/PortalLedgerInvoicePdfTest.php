<?php

/**
 * Tests for PortalLedgerInvoicePdf.
 *
 * The bookkeeping app makes the PDF; pipelinq reads the AR invoice row as
 * the system and hands it over. Every way the bookkeeping side can be
 * missing or fail answers null, so the portal falls back to its descriptor.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\Portal\PortalLedgerInvoicePdf;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * In-memory OR ObjectService: AR invoices by id, recording the read flags.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Mirrors the real ObjectService signature.
 */
class LedgerPdfFakeObjectService {

	/**
	 * Rows by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * The last read: register, schema, rbac, multitenancy.
	 *
	 * @var array<string, mixed>
	 */
	public array $lastRead = [];

	/**
	 * Find one object.
	 *
	 * @param string                 $id            The id.
	 * @param ObjectFindOptions|null $options       Register and schema.
	 * @param bool                   $_rbac         Whether RBAC applies.
	 * @param bool                   $_multitenancy Whether multitenancy applies.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
		$this->lastRead = [
			'register' => $options?->register,
			'schema' => $options?->schema,
			'rbac' => $_rbac,
			'multitenancy' => $_multitenancy,
		];

		return ($this->rows[$id] ?? null);
	}//end find()
}//end class

/**
 * Stand-in for shillinq's InvoicePdfGeneratorInterface.
 */
class LedgerPdfFakeGenerator {

	/**
	 * Whether the document app is there.
	 *
	 * @var bool
	 */
	public bool $available = true;

	/**
	 * Thrown from generatePdf() when set.
	 *
	 * @var RuntimeException|null
	 */
	public ?RuntimeException $failure = null;

	/**
	 * The calls made.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $calls = [];

	/**
	 * Whether a PDF can be made.
	 *
	 * @return bool
	 */
	public function documentsAvailable(): bool {
		return $this->available;
	}//end documentsAvailable()

	/**
	 * Make the PDF.
	 *
	 * @param array<string, mixed>             $invoice The invoice.
	 * @param array<int, array<string, mixed>> $lines   Its lines.
	 * @param array<string, mixed>             $context The context.
	 *
	 * @return array{filename: string, pdf: string, mimeType: string}
	 */
	public function generatePdf(array $invoice, array $lines, array $context = []): array {
		if ($this->failure !== null) {
			throw $this->failure;
		}

		$this->calls[] = ['invoice' => $invoice, 'lines' => $lines, 'context' => $context];
		return [
			'filename' => 'invoice-' . $invoice['invoiceNumber'] . '.pdf',
			'pdf' => '%PDF-1.7 ' . $invoice['invoiceNumber'],
			'mimeType' => 'application/pdf',
		];
	}//end generatePdf()
}//end class

/**
 * Tests for PortalLedgerInvoicePdf.
 */
class PortalLedgerInvoicePdfTest extends TestCase {

	/**
	 * The object service fake.
	 *
	 * @var LedgerPdfFakeObjectService
	 */
	private LedgerPdfFakeObjectService $objects;

	/**
	 * The generator fake.
	 *
	 * @var LedgerPdfFakeGenerator
	 */
	private LedgerPdfFakeGenerator $generator;

	/**
	 * Seed one issued AR invoice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new LedgerPdfFakeObjectService();
		$this->generator = new LedgerPdfFakeGenerator();
		$this->objects->rows['ar-1'] = [
			'id' => 'ar-1',
			'invoiceNumber' => 'VF-2026-0042',
			'lifecycleState' => 'issued',
			'invoiceLines' => [['itemName' => 'Advies', 'lineNetAmount' => 100.0]],
		];
	}//end setUp()

	/**
	 * The service, with the bookkeeping app installed or not.
	 *
	 * @param bool $installed Whether shillinq is installed.
	 *
	 * @return PortalLedgerInvoicePdf The service.
	 */
	private function build(bool $installed = true): PortalLedgerInvoicePdf {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id === PortalLedgerInvoicePdf::GENERATOR) {
					return $this->generator;
				}

				return $this->objects;
			}
		);

		return new class($container, $this->createMock(LoggerInterface::class), $installed) extends PortalLedgerInvoicePdf {
			/**
			 * Constructor.
			 *
			 * @param ContainerInterface $container The container.
			 * @param LoggerInterface    $logger    The logger.
			 * @param bool               $installed Whether shillinq is installed.
			 */
			public function __construct(ContainerInterface $container, LoggerInterface $logger, private bool $installed) {
				parent::__construct(container: $container, logger: $logger);
			}//end __construct()

			/**
			 * Whether shillinq is installed.
			 *
			 * @return bool
			 */
			protected function bookkeepingInstalled(): bool {
				return $this->installed;
			}//end bookkeepingInstalled()
		};
	}//end build()

	/**
	 * The bookkeeping invoice comes back as the PDF shillinq makes, from the
	 * row read as the system, with its own lines.
	 *
	 * @return void
	 */
	public function testABookkeepingInvoiceComesBackAsItsPdf(): void {
		$pdf = $this->build()->pdfFor('ar-1');

		$this->assertSame(['filename' => 'invoice-VF-2026-0042.pdf', 'pdf' => '%PDF-1.7 VF-2026-0042'], $pdf);
		$this->assertSame(
			['register' => 'shillinq', 'schema' => 'ARInvoice', 'rbac' => false, 'multitenancy' => false],
			$this->objects->lastRead
		);
		$this->assertCount(1, $this->generator->calls);
		$this->assertSame('Advies', $this->generator->calls[0]['lines'][0]['itemName']);
		$this->assertSame(['userId' => 'system'], $this->generator->calls[0]['context']);
	}//end testABookkeepingInvoiceComesBackAsItsPdf()

	/**
	 * Without the bookkeeping app there is no PDF and nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutTheBookkeepingAppThereIsNoPdf(): void {
		$this->assertNull($this->build(installed: false)->pdfFor('ar-1'));
		$this->assertSame([], $this->objects->lastRead);
	}//end testWithoutTheBookkeepingAppThereIsNoPdf()

	/**
	 * Without the document app there is no PDF.
	 *
	 * @return void
	 */
	public function testWithoutTheDocumentAppThereIsNoPdf(): void {
		$this->generator->available = false;

		$this->assertNull($this->build()->pdfFor('ar-1'));
		$this->assertSame([], $this->generator->calls);
	}//end testWithoutTheDocumentAppThereIsNoPdf()

	/**
	 * An id the bookkeeping app does not hold, or an empty one, has no PDF.
	 *
	 * @return void
	 */
	public function testAnUnknownOrEmptyIdHasNoPdf(): void {
		$this->assertNull($this->build()->pdfFor('ar-unknown'));
		$this->assertNull($this->build()->pdfFor(''));
		$this->assertSame([], $this->generator->calls);
	}//end testAnUnknownOrEmptyIdHasNoPdf()

	/**
	 * A failing render answers null instead of throwing at the portal.
	 *
	 * @return void
	 */
	public function testAFailingRenderAnswersNull(): void {
		$this->generator->failure = new RuntimeException('docudesk rendered nothing');

		$this->assertNull($this->build()->pdfFor('ar-1'));
	}//end testAFailingRenderAnswersNull()
}//end class
