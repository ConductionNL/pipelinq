<?php

/**
 * Tests for the bookkeeping invoice PDF on PortalDocumentController's download.
 *
 * A signed link to an invoice the bookkeeping app holds downloads that
 * invoice's PDF; any other invoice, or a bookkeeping invoice whose PDF cannot
 * be made, keeps the JSON descriptor.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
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

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\PortalDocumentController;
use OCA\Pipelinq\Kernel\Contracts\PortalAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalExportServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalInvoiceServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalLedgerInvoicePdfInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalObjectRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\PortalRequestGuardInterface;
use OCA\Pipelinq\Service\Portal\DocumentSigningService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the bookkeeping invoice PDF download.
 */
class PortalDocumentLedgerPdfTest extends TestCase {

	/**
	 * Fixed clock.
	 *
	 * @var int
	 */
	private const NOW = 1800000000;

	/**
	 * The bound account.
	 *
	 * @var array<string, mixed>
	 */
	private const ACCOUNT = ['@self' => ['id' => 'acct-1'], 'status' => 'active', 'tenantId' => 'tenant-a'];

	/**
	 * The invoice facade mock.
	 *
	 * @var PortalInvoiceServiceInterface&MockObject
	 */
	private $invoices;

	/**
	 * The ledger PDF mock.
	 *
	 * @var PortalLedgerInvoicePdfInterface&MockObject
	 */
	private $ledgerPdf;

	/**
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->invoices = $this->createMock(PortalInvoiceServiceInterface::class);
		$this->ledgerPdf = $this->createMock(PortalLedgerInvoicePdfInterface::class);
	}//end setUp()

	/**
	 * A real signing service over a fixed key, pinned to NOW.
	 *
	 * @return DocumentSigningService The signing service.
	 */
	private function signing(): DocumentSigningService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('fixed-per-instance-signing-key');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime('@' . self::NOW));

		return new DocumentSigningService($appConfig, $this->createMock(ISecureRandom::class), $time);
	}//end signing()

	/**
	 * The controller over the mocks.
	 *
	 * @param bool $withLedgerPdf Whether the ledger PDF service is wired.
	 *
	 * @return PortalDocumentController The controller.
	 */
	private function build(bool $withLedgerPdf = true): PortalDocumentController {
		$repository = $this->createMock(PortalObjectRepositoryInterface::class);
		$repository->method('find')->willReturn(self::ACCOUNT);

		return new PortalDocumentController(
			$this->createMock(IRequest::class),
			$this->createMock(PortalRequestGuardInterface::class),
			$this->createMock(LoggerInterface::class),
			$this->signing(),
			$this->invoices,
			$repository,
			$this->createMock(PortalAuditServiceInterface::class),
			$this->createMock(PortalExportServiceInterface::class),
			($withLedgerPdf === true ? $this->ledgerPdf : null)
		);
	}//end build()

	/**
	 * A signed invoice link for the bound account.
	 *
	 * @param string $objectId The invoice id.
	 *
	 * @return string The token.
	 */
	private function token(string $objectId): string {
		return $this->signing()->generateUrl(objectId: $objectId, objectType: 'invoice', accountId: 'acct-1')['token'];
	}//end token()

	/**
	 * The headers the response itself set.
	 *
	 * @param object $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private function ownHeaders(object $response): array {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');
		$property->setAccessible(true);
		return $property->getValue($response);
	}//end ownHeaders()

	/**
	 * A bookkeeping invoice the account may see downloads as its PDF.
	 *
	 * @return void
	 */
	public function testABookkeepingInvoiceDownloadsAsItsPdf(): void {
		$this->invoices->method('getOneForAccount')->willReturn(['id' => 'ar-1', 'source' => 'ledger']);
		$this->ledgerPdf->expects($this->once())->method('pdfFor')->with('ar-1')
			->willReturn(['filename' => 'invoice-VF-2026-0042.pdf', 'pdf' => '%PDF-1.7 body']);

		$response = $this->build()->download($this->token('ar-1'));

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('application/pdf', $this->ownHeaders($response)['Content-Type']);
		$this->assertStringContainsString('invoice-VF-2026-0042.pdf', $this->ownHeaders($response)['Content-Disposition']);
		$this->assertSame('%PDF-1.7 body', $response->render());
	}//end testABookkeepingInvoiceDownloadsAsItsPdf()

	/**
	 * A point-of-sale invoice keeps the descriptor and asks for no PDF.
	 *
	 * @return void
	 */
	public function testAPointOfSaleInvoiceKeepsTheDescriptor(): void {
		$this->invoices->method('getOneForAccount')->willReturn(['id' => 'pos-1', 'source' => 'pos']);
		$this->ledgerPdf->expects($this->never())->method('pdfFor');

		$response = $this->build()->download($this->token('pos-1'));

		$this->assertSame('application/json', $this->ownHeaders($response)['Content-Type']);
		$this->assertSame('pos-1', json_decode($response->render(), true)['objectId']);
	}//end testAPointOfSaleInvoiceKeepsTheDescriptor()

	/**
	 * A bookkeeping invoice whose PDF cannot be made keeps the descriptor.
	 *
	 * @return void
	 */
	public function testABookkeepingInvoiceWithoutAPdfKeepsTheDescriptor(): void {
		$this->invoices->method('getOneForAccount')->willReturn(['id' => 'ar-1', 'source' => 'ledger']);
		$this->ledgerPdf->method('pdfFor')->willReturn(null);

		$response = $this->build()->download($this->token('ar-1'));

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('application/json', $this->ownHeaders($response)['Content-Type']);
	}//end testABookkeepingInvoiceWithoutAPdfKeepsTheDescriptor()

	/**
	 * Without the ledger PDF service wired, the descriptor is served.
	 *
	 * @return void
	 */
	public function testWithoutTheLedgerPdfServiceTheDescriptorIsServed(): void {
		$this->invoices->method('getOneForAccount')->willReturn(['id' => 'ar-1', 'source' => 'ledger']);

		$response = $this->build(withLedgerPdf: false)->download($this->token('ar-1'));

		$this->assertSame('application/json', $this->ownHeaders($response)['Content-Type']);
	}//end testWithoutTheLedgerPdfServiceTheDescriptorIsServed()

	/**
	 * Another customer's invoice is still refused before any PDF is made.
	 *
	 * @return void
	 */
	public function testAnInvoiceOutsideTheScopeIsRefusedBeforeAnyPdf(): void {
		$this->invoices->method('getOneForAccount')->willReturn(null);
		$this->ledgerPdf->expects($this->never())->method('pdfFor');

		$response = $this->build()->download($this->token('ar-foreign'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnInvoiceOutsideTheScopeIsRefusedBeforeAnyPdf()
}//end class
