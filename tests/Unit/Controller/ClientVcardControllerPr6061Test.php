<?php

/**
 * Unit tests for the Pipelinq ClientVcardController.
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
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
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
 * A client the caller may read downloads as a vCard named after the client;
 * one the caller may not read is a 404.
 */
class ClientVcardControllerPr6061Test extends TestCase {
	/**
	 * Mock reader.
	 *
	 * @var CallerObjectReaderInterface&MockObject
	 */
	private CallerObjectReaderInterface $reader;

	/**
	 * Mock builder.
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
	 * Build the controller with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader     = $this->createMock(CallerObjectReaderInterface::class);
		$this->builder    = $this->createMock(ClientVcardBuilder::class);
		$this->controller = new ClientVcardController($this->createMock(IRequest::class), $this->reader, $this->builder);
	}//end setUp()

	/**
	 * The headers set on the response, read without the server container.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private function headers(DataDownloadResponse $response): array {
		$property = new \ReflectionProperty(Http\Response::class, 'headers');

		return $property->getValue($response);
	}//end headers()

	/**
	 * A client the caller may not read is answered as not found, and no vCard is built.
	 *
	 * @return void
	 */
	public function testUnreadableClientIsNotFound(): void {
		$this->reader->expects($this->once())->method('read')->with('abc', 'client_schema')->willReturn(null);
		$this->builder->expects($this->never())->method('build');

		$response = $this->controller->export('abc');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testUnreadableClientIsNotFound()

	/**
	 * The download carries the built vCard and a file name made safe from the client name.
	 *
	 * @return void
	 */
	public function testClientDownloadsAsVcardWithSafeFileName(): void {
		$client = ['name' => 'Jan / de Vries & Zn.'];
		$this->reader->method('read')->willReturn($client);
		$this->builder->expects($this->once())->method('build')->with($client)->willReturn('BEGIN:VCARD');

		$response = $this->controller->export('abc');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertStringContainsString('Jan-de-Vries-Zn..vcf', $this->headers($response)['Content-Disposition']);
		$this->assertSame('text/vcard; charset=utf-8', $this->headers($response)['Content-Type']);
		$this->assertSame('BEGIN:VCARD', $response->render());
	}//end testClientDownloadsAsVcardWithSafeFileName()

	/**
	 * A client without a usable name downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testNamelessClientFallsBackToGenericFileName(): void {
		$this->reader->method('read')->willReturn(['name' => '///']);
		$this->builder->method('build')->willReturn('x');

		$response = $this->controller->export('abc');

		$this->assertStringContainsString('client.vcf', $this->headers($response)['Content-Disposition']);
	}//end testNamelessClientFallsBackToGenericFileName()
}//end class
