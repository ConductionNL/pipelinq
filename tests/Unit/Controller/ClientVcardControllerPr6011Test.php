<?php

/**
 * Unit tests for ClientVcardController: the vCard download of one client.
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

use OCA\Pipelinq\Controller\ClientVcardController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Service\ClientVcardBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Tests for ClientVcardController::export.
 *
 * @covers \OCA\Pipelinq\Controller\ClientVcardController
 */
class ClientVcardControllerPr6011Test extends TestCase {

	/**
	 * The reader of the caller's own objects.
	 *
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private CallerObjectReaderInterface $reader;

	/**
	 * The vCard builder.
	 *
	 * @var ClientVcardBuilder&MockObject
	 */
	private ClientVcardBuilder $builder;

	/**
	 * The controller under test.
	 *
	 * @var ClientVcardController
	 */
	private ClientVcardController $controller;

	/**
	 * Build the controller over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader     = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$this->builder    = $this->createMock(originalClassName: ClientVcardBuilder::class);
		$this->controller = new ClientVcardController(
			request: $this->createMock(originalClassName: IRequest::class),
			reader: $this->reader,
			builder: $this->builder,
		);
	}//end setUp()

	/**
	 * The headers set on a response, read without the server container that getHeaders() needs.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string>
	 */
	private function headersOf(DataDownloadResponse $response): array {
		return (new ReflectionProperty(class: \OCP\AppFramework\Http\Response::class, property: 'headers'))->getValue($response);
	}//end headersOf()

	/**
	 * A client the caller cannot read answers 404 with a message and builds nothing.
	 *
	 * @return void
	 */
	public function testAClientTheCallerCannotReadAnswersNotFound(): void {
		$this->reader->expects($this->once())->method('read')->with('c-404', 'client_schema')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller->export(id: 'c-404');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Client not found'], actual: $response->getData());
	}//end testAClientTheCallerCannotReadAnswersNotFound()

	/**
	 * A readable client downloads the built card, named after the client with unsafe characters made into dashes.
	 *
	 * @return void
	 */
	public function testAReadableClientDownloadsItsCardUnderASafeFileName(): void {
		$client = ['name' => 'Acme B.V. / "Noord"', 'email' => 'info@acme.example'];
		$this->reader->method('read')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn("BEGIN:VCARD\nEND:VCARD\n");

		$response = $this->controller->export(id: 'c-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: "BEGIN:VCARD\nEND:VCARD\n", actual: $response->render());
		$this->assertSame(expected: 'text/vcard; charset=utf-8', actual: $this->headersOf(response: $response)['Content-Type']);
		$this->assertStringContainsString(needle: 'filename=Acme-B.V.-Noord.vcf', haystack: $this->headersOf(response: $response)['Content-Disposition']);
	}//end testAReadableClientDownloadsItsCardUnderASafeFileName()

	/**
	 * A client without a usable name downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testAClientWithoutAUsableNameDownloadsAsClient(): void {
		foreach ([[], ['name' => ''], ['name' => '///']] as $client) {
			$reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
			$reader->method('read')->willReturn($client);
			$builder = $this->createMock(originalClassName: ClientVcardBuilder::class);
			$builder->method('build')->willReturn('card');
			$controller = new ClientVcardController(
				request: $this->createMock(originalClassName: IRequest::class),
				reader: $reader,
				builder: $builder,
			);

			$response = $controller->export(id: 'c-2');

			$this->assertStringContainsString(
				needle: 'filename=client.vcf',
				haystack: $this->headersOf(response: $response)['Content-Disposition'],
				message: json_encode($client)
			);
		}
	}//end testAClientWithoutAUsableNameDownloadsAsClient()
}//end class
