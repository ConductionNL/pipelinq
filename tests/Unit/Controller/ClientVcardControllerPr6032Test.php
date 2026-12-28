<?php

/**
 * Contract tests for ClientVcardController.
 *
 * Covers `GET` of a client as a vCard: the file name taken from the client's
 * name, the fallback name, and the 404 for a client the caller may not read.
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
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */
class ClientVcardControllerPr6032Test extends TestCase {

	/**
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private $reader;

	/**
	 * @var ClientVcardBuilder&MockObject
	 */
	private $builder;

	private ClientVcardController $controller;

	protected function setUp(): void {
		$this->reader     = $this->createMock(CallerObjectReaderInterface::class);
		$this->builder    = $this->createMock(ClientVcardBuilder::class);
		$this->controller = new ClientVcardController(
			$this->createMock(IRequest::class),
			$this->reader,
			$this->builder
		);
	}//end setUp()

	/**
	 * A raw header of the response; getHeaders() needs a booted server.
	 */
	private function header(DataDownloadResponse $response, string $name): string {
		$property = new \ReflectionProperty(Http\Response::class, 'headers');

		return $property->getValue($response)[$name];
	}//end header()

	public function testUnreadableClientIsNotFound(): void {
		$this->reader->method('read')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller->export(id: 'abc');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testUnreadableClientIsNotFound()

	public function testFileNameIsTheSanitisedClientName(): void {
		$client = ['name' => 'Acme B.V. / Noord'];
		$this->reader->expects($this->once())->method('read')->with('abc', 'client_schema')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn("BEGIN:VCARD\nEND:VCARD");

		$response = $this->controller->export(id: 'abc');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertStringContainsString('filename=Acme-B.V.-Noord.vcf', $this->header($response, 'Content-Disposition'));
		$this->assertSame('text/vcard; charset=utf-8', $this->header($response, 'Content-Type'));
		$this->assertSame("BEGIN:VCARD\nEND:VCARD", $response->render());
	}//end testFileNameIsTheSanitisedClientName()

	public function testNamelessClientFallsBackToClient(): void {
		foreach ([[], ['name' => '///'], ['name' => '']] as $client) {
			$reader  = $this->createMock(CallerObjectReaderInterface::class);
			$builder = $this->createMock(ClientVcardBuilder::class);
			$reader->method('read')->willReturn($client);
			$builder->method('build')->willReturn('x');
			$controller = new ClientVcardController($this->createMock(IRequest::class), $reader, $builder);

			$response = $controller->export(id: 'abc');

			$this->assertStringContainsString('filename=client.vcf', $this->header($response, 'Content-Disposition'));
		}
	}//end testNamelessClientFallsBackToClient()
}//end class
