<?php

/**
 * Tests for ClientVcardController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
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
 * A client downloads as a vCard named after it; one the caller may not read is not found.
 */
class ClientVcardControllerTest extends TestCase {

	/**
	 * The reader the controller asks for the client.
	 *
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private CallerObjectReaderInterface&MockObject $reader;

	/**
	 * The vCard writer.
	 *
	 * @var ClientVcardBuilder&MockObject
	 */
	private ClientVcardBuilder&MockObject $builder;

	/**
	 * The controller under test.
	 *
	 * @var ClientVcardController
	 */
	private ClientVcardController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$this->builder = $this->createMock(originalClassName: ClientVcardBuilder::class);
		$this->controller = new ClientVcardController(
			request: $this->createMock(originalClassName: IRequest::class),
			reader: $this->reader,
			builder: $this->builder
		);
	}//end setUp()

	/**
	 * A response's own headers; getHeaders() would also reach for the server container.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private static function headers(DataDownloadResponse $response): array {
		return (new \ReflectionProperty(class: \OCP\AppFramework\Http\Response::class, property: 'headers'))->getValue(object: $response);
	}//end headers()

	/**
	 * A client the caller may not read, or that does not exist, is a 404 and no vCard is built.
	 *
	 * @return void
	 */
	public function testAnUnreadableClientIsNotFound(): void {
		$this->reader->expects($this->once())->method('read')->with('c-1', 'client_schema')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller->export(id: 'c-1');

		self::assertInstanceOf(expected: JSONResponse::class, actual: $response);
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'Client not found'], actual: $response->getData());
	}//end testAnUnreadableClientIsNotFound()

	/**
	 * The download is the builder's vCard, named after the client with unsafe characters made into dashes.
	 *
	 * @return void
	 */
	public function testTheVcardIsNamedAfterTheClient(): void {
		$client = ['name' => 'Gemeente De Bilt / Zorg'];
		$this->reader->method('read')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn("BEGIN:VCARD\r\nEND:VCARD\r\n");

		$response = $this->controller->export(id: 'c-2');

		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		self::assertSame(
			expected: 'attachment; filename=Gemeente-De-Bilt-Zorg.vcf',
			actual: self::headers(response: $response)['Content-Disposition']
		);
		self::assertStringStartsWith(prefix: 'text/vcard; charset=utf-8', string: self::headers(response: $response)['Content-Type']);
		self::assertSame(expected: "BEGIN:VCARD\r\nEND:VCARD\r\n", actual: $response->render());
	}//end testTheVcardIsNamedAfterTheClient()

	/**
	 * Path separators, ampersands and quotes never reach the file name; dots are kept and the ends trimmed.
	 *
	 * @return void
	 */
	public function testUnsafeCharactersNeverReachTheFileName(): void {
		$this->reader->method('read')->willReturn(['name' => '  ../Jan & "Piet"/ ']);
		$this->builder->method('build')->willReturn('VCARD');

		$response = $this->controller->export(id: 'c-4');

		self::assertSame(
			expected: 'attachment; filename=..-Jan-Piet.vcf',
			actual: self::headers(response: $response)['Content-Disposition']
		);
	}//end testUnsafeCharactersNeverReachTheFileName()

	/**
	 * A path in the name cannot leave the file name: slashes become dashes, dots stay.
	 *
	 * @return void
	 */
	public function testAPathInTheNameStaysOneFileName(): void {
		$this->reader->method('read')->willReturn(['name' => '../etc/passwd & co']);
		$this->builder->method('build')->willReturn('VCARD');

		$response = $this->controller->export(id: 'c-4');

		self::assertSame(
			expected: 'attachment; filename=..-etc-passwd-co.vcf',
			actual: self::headers(response: $response)['Content-Disposition']
		);
	}//end testAPathInTheNameStaysOneFileName()

	/**
	 * A client without a usable name downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testANamelessClientDownloadsAsClient(): void {
		foreach ([[], ['name' => ''], ['name' => ' / ']] as $client) {
			$controller = new ClientVcardController(
				request: $this->createMock(originalClassName: IRequest::class),
				reader: $this->createConfiguredMock(originalClassName: CallerObjectReaderInterface::class, configuration: ['read' => $client]),
				builder: $this->createConfiguredMock(originalClassName: ClientVcardBuilder::class, configuration: ['build' => 'VCARD'])
			);

			$response = $controller->export(id: 'c-3');

			self::assertSame(
				expected: 'attachment; filename=client.vcf',
				actual: self::headers(response: $response)['Content-Disposition']
			);
		}
	}//end testANamelessClientDownloadsAsClient()
}//end class
