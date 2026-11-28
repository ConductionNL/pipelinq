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
	 * Fresh mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->invoices = $this->createMock(originalClassName: PortalInvoiceServiceInterface::class);
	}//end setUp()

	/**
	 * A real signing service over a fixed key, pinned to NOW.
	 *
	 * @return DocumentSigningService The signing service.
	 */
	private function signing(): DocumentSigningService {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('fixed-per-instance-signing-key');
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime('@' . self::NOW));

		return new DocumentSigningService(
			appConfig: $appConfig,
			secureRandom: $this->createMock(originalClassName: ISecureRandom::class),
			time: $time
		);
	}//end signing()

	/**
	 * The controller over the mocks.
	 *
	 * @return PortalDocumentController The controller.
	 */
	private function build(): PortalDocumentController {
		$repository = $this->createMock(originalClassName: PortalObjectRepositoryInterface::class);
		$repository->method('find')->willReturn(self::ACCOUNT);

		return new PortalDocumentController(
			request: $this->createMock(originalClassName: IRequest::class),
			guard: $this->createMock(originalClassName: PortalRequestGuardInterface::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			signing: $this->signing(),
			invoices: $this->invoices,
			repository: $repository,
			audit: $this->createMock(originalClassName: PortalAuditServiceInterface::class),
			exports: $this->createMock(originalClassName: PortalExportServiceInterface::class)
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
		$this->invoices->expects($this->once())->method('pdfForAccount')->with(self::ACCOUNT, 'ar-1')
			->willReturn(['filename' => 'invoice-VF-2026-0042.pdf', 'pdf' => '%PDF-1.7 body']);

		$response = $this->build()->download(token: $this->token(objectId: 'ar-1'));
		$headers = $this->ownHeaders(response: $response);

		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'application/pdf', actual: $headers['Content-Type']);
		self::assertStringContainsString(needle: 'invoice-VF-2026-0042.pdf', haystack: $headers['Content-Disposition']);
		self::assertSame(expected: '%PDF-1.7 body', actual: $response->render());
	}//end testABookkeepingInvoiceDownloadsAsItsPdf()

	/**
	 * An invoice without a PDF keeps the JSON descriptor.
	 *
	 * @return void
	 */
	public function testAnInvoiceWithoutAPdfKeepsTheDescriptor(): void {
		$this->invoices->method('getOneForAccount')->willReturn(['id' => 'pos-1', 'source' => 'pos']);
		$this->invoices->method('pdfForAccount')->willReturn(null);

		$response = $this->build()->download(token: $this->token(objectId: 'pos-1'));

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'application/json', actual: $this->ownHeaders(response: $response)['Content-Type']);
		self::assertSame(expected: 'pos-1', actual: json_decode($response->render(), true)['objectId']);
	}//end testAnInvoiceWithoutAPdfKeepsTheDescriptor()

	/**
	 * Another customer's invoice is still refused before any PDF is asked for.
	 *
	 * @return void
	 */
	public function testAnInvoiceOutsideTheScopeIsRefusedBeforeAnyPdf(): void {
		$this->invoices->method('getOneForAccount')->willReturn(null);
		$this->invoices->expects($this->never())->method('pdfForAccount');

		$response = $this->build()->download(token: $this->token(objectId: 'ar-foreign'));

		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testAnInvoiceOutsideTheScopeIsRefusedBeforeAnyPdf()
}//end class
