<?php

/**
 * Unit tests for ClientVcardController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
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
 * Tests for ClientVcardController.
 */
class ClientVcardControllerPr5958Test extends TestCase {

	/**
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private $reader;

	/**
	 * @var ClientVcardBuilder&MockObject
	 */
	private $builder;

	/**
	 * @var ClientVcardController
	 */
	private ClientVcardController $controller;

	/**
	 * Build the controller over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader     = $this->createMock(CallerObjectReaderInterface::class);
		$this->builder    = $this->createMock(ClientVcardBuilder::class);
		$this->controller = new ClientVcardController(
			$this->createMock(IRequest::class),
			$this->reader,
			$this->builder,
		);
	}//end setUp()

	/**
	 * The headers the response was built with, read without booting the server.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private function headersOf(DataDownloadResponse $response): array {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');
		return $property->getValue($response);
	}//end headersOf()

	/**
	 * A client the caller may not read is answered as not found, and no card is built.
	 *
	 * @return void
	 */
	public function testUnreadableClientIsNotFound(): void {
		$this->reader->method('read')->with('abc', 'client_schema')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller->export('abc');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testUnreadableClientIsNotFound()

	/**
	 * The card is served as a vcf named after the client, unsafe characters replaced.
	 *
	 * @return void
	 */
	public function testFileNameIsTheSanitisedClientName(): void {
		$client = ['name' => 'Acme / Zuid B.V.'];
		$this->reader->method('read')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn('BEGIN:VCARD');

		$response = $this->controller->export('abc');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$headers = $this->headersOf($response);
		$this->assertStringContainsString('Acme-Zuid-B.V..vcf', $headers['Content-Disposition']);
		$this->assertStringContainsString('text/vcard', $headers['Content-Type']);
		$this->assertSame('BEGIN:VCARD', $response->render());
	}//end testFileNameIsTheSanitisedClientName()

	/**
	 * A client without a usable name falls back to the file name "client".
	 *
	 * @return void
	 */
	public function testNamelessClientFallsBackToClient(): void {
		$this->reader->method('read')->willReturn(['name' => '///']);
		$this->builder->method('build')->willReturn('x');

		$response = $this->controller->export('abc');

		$this->assertStringContainsString('client.vcf', $this->headersOf($response)['Content-Disposition']);
	}//end testNamelessClientFallsBackToClient()
}//end class
