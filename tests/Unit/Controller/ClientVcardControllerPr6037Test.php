<?php

/**
 * Unit tests for ClientVcardController.
 *
 * Covers the client vCard download: the 404 for a client the caller may not
 * read, the download file name made safe from the client's name, and the
 * vCard body and content type.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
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

/**
 * ClientVcardController behaviour.
 */
class ClientVcardControllerPr6037Test extends TestCase {
	/**
	 * The reader double.
	 *
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private CallerObjectReaderInterface $reader;

	/**
	 * The controller under test.
	 *
	 * @var ClientVcardController
	 */
	private ClientVcardController $controller;

	/**
	 * Build the controller over a mocked reader and the real builder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reader     = $this->createMock(CallerObjectReaderInterface::class);
		$this->controller = new ClientVcardController(
			$this->createMock(IRequest::class),
			$this->reader,
			new ClientVcardBuilder()
		);
	}//end setUp()

	/**
	 * The raw headers of a response; getHeaders() needs a booted server.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string> The headers as set.
	 */
	private function headersOf(DataDownloadResponse $response): array {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');

		return $property->getValue($response);
	}//end headersOf()

	/**
	 * A client the caller may not read, or that does not exist, is a 404 with no vCard.
	 *
	 * @return void
	 */
	public function testAnUnreadableClientIsNotFound(): void {
		$this->reader->expects($this->once())
			->method('read')
			->with('c-404', 'client_schema')
			->willReturn(null);

		$response = $this->controller->export(id: 'c-404');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testAnUnreadableClientIsNotFound()

	/**
	 * A readable client downloads as a vCard named after it, with the vCard body and type.
	 *
	 * @return void
	 */
	public function testAReadableClientDownloadsAsAVcard(): void {
		$this->reader->method('read')->willReturn(['name' => 'Acme B.V.', 'email' => 'info@acme.example']);

		$response = $this->controller->export(id: 'c-1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$headers = $this->headersOf(response: $response);
		$this->assertStringContainsString('filename=Acme-B.V..vcf', $headers['Content-Disposition']);
		$this->assertStringStartsWith('text/vcard; charset=utf-8', $headers['Content-Type']);
		$this->assertStringContainsString('BEGIN:VCARD', $response->render());
		$this->assertStringContainsString('info@acme.example', $response->render());
	}//end testAReadableClientDownloadsAsAVcard()

	/**
	 * The file name is made safe: unsafe characters, slashes included, collapse to a dash.
	 *
	 * @return void
	 */
	public function testTheFileNameIsMadeSafe(): void {
		$this->reader->method('read')->willReturn(['name' => '../etc/passwd & co']);

		$response = $this->controller->export(id: 'c-2');

		$this->assertStringContainsString('filename=..-etc-passwd-co.vcf', $this->headersOf(response: $response)['Content-Disposition']);
	}//end testTheFileNameIsMadeSafe()

	/**
	 * A client without a usable name downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testANamelessClientFallsBackToClient(): void {
		$this->reader->method('read')->willReturn(['name' => '***']);

		$response = $this->controller->export(id: 'c-3');

		$this->assertStringContainsString('filename=client.vcf', $this->headersOf(response: $response)['Content-Disposition']);
	}//end testANamelessClientFallsBackToClient()
}//end class
