<?php

/**
 * Tests for ClientVcardController: the vCard download and the refusal for an unreadable client.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Controller\ClientVcardController::class)]
class ClientVcardControllerPr5985Test extends TestCase {

	private CallerObjectReaderInterface&MockObject $reader;

	private ClientVcardBuilder&MockObject $builder;

	/**
	 * Fresh doubles for every test.
	 */
	protected function setUp(): void {
		$this->reader  = $this->createMock(CallerObjectReaderInterface::class);
		$this->builder = $this->createMock(ClientVcardBuilder::class);
	}//end setUp()

	/**
	 * The controller under test.
	 */
	private function controller(): ClientVcardController {
		return new ClientVcardController(
			$this->createMock(IRequest::class),
			$this->reader,
			$this->builder
		);
	}//end controller()

	/**
	 * One header as set on the response; getHeaders() needs a running server, the set headers do not.
	 */
	private static function header(DataDownloadResponse $response, string $name): string {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');

		return $property->getValue($response)[$name];
	}//end header()

	/**
	 * A client the caller may not read, or that does not exist, is answered as not found.
	 */
	public function testAnUnreadableClientIsNotFound(): void {
		$this->reader->method('read')->with('c-1', 'client_schema')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller()->export('c-1');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testAnUnreadableClientIsNotFound()

	/**
	 * A readable client downloads as a vCard named after the client, with the builder's text as body.
	 */
	public function testAReadableClientDownloadsAsAVcard(): void {
		$client = ['name' => 'Jansen Bouw B.V.'];
		$this->reader->method('read')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn("BEGIN:VCARD\r\nEND:VCARD\r\n");

		$response = $this->controller()->export('c-1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame("BEGIN:VCARD\r\nEND:VCARD\r\n", $response->render());
		$this->assertStringContainsString('Jansen-Bouw-B.V..vcf', self::header($response, 'Content-Disposition'));
		$this->assertSame('text/vcard; charset=utf-8', self::header($response, 'Content-Type'));
	}//end testAReadableClientDownloadsAsAVcard()

	/**
	 * A client without a usable name still gets a safe file name.
	 *
	 * @dataProvider unusableNames
	 */
	public function testAFileNameFallsBackToClient(array $client): void {
		$this->reader->method('read')->willReturn($client);
		$this->builder->method('build')->willReturn('x');

		$response = $this->controller()->export('c-1');

		$this->assertStringContainsString('client.vcf', self::header($response, 'Content-Disposition'));
	}//end testAFileNameFallsBackToClient()

	/**
	 * Clients with no name, or a name of only unsafe characters.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function unusableNames(): array {
		return [
			'no name'       => [[]],
			'only symbols'  => [['name' => '///***']],
		];
	}//end unusableNames()
}//end class
