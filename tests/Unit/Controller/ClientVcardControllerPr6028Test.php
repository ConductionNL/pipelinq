<?php

/**
 * Behavioural tests for ClientVcardController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\\Cti\\Adapter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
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
use PHPUnit\Framework\TestCase;

/**
 * A client is exported as a vCard download named after the client; an unreadable client is a 404.
 *
 * @covers \OCA\Pipelinq\Controller\ClientVcardController
 */
class ClientVcardControllerPr6028Test extends TestCase {

	/**
	 * Build the controller around a reader returning the given client.
	 *
	 * @param array<string,mixed>|null $client The client the reader returns.
	 *
	 * @return ClientVcardController The controller.
	 */
	private function controller(?array $client): ClientVcardController {
		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn($client);
		$builder = $this->createMock(ClientVcardBuilder::class);
		$builder->method('build')->willReturn('BEGIN:VCARD');

		return new ClientVcardController($this->createMock(IRequest::class), $reader, $builder);
	}//end controller()

	/**
	 * The response's raw headers (getHeaders needs a running server).
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string,string> The headers.
	 */
	private function headers(DataDownloadResponse $response): array {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');

		return $property->getValue($response);
	}//end headers()

	/**
	 * A missing client gives a 404 JSON response.
	 *
	 * @return void
	 */
	public function testMissingClientIsNotFound(): void {
		$response = $this->controller(null)->export('x');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testMissingClientIsNotFound()

	/**
	 * The download carries the built vCard and a file name made safe from the client name.
	 *
	 * @return void
	 */
	public function testExportNamesFileAfterSanitisedClientName(): void {
		$response = $this->controller(['name' => 'Acme / Caf B.V.'])->export('c1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('BEGIN:VCARD', $response->render());
		$this->assertStringContainsString('Acme-Caf-B.V..vcf', $this->headers($response)['Content-Disposition']);
		$this->assertStringStartsWith('text/vcard', $this->headers($response)['Content-Type']);
	}//end testExportNamesFileAfterSanitisedClientName()

	/**
	 * A client with no usable name falls back to the file name client.vcf.
	 *
	 * @return void
	 */
	public function testNamelessClientFallsBackToClient(): void {
		foreach ([[], ['name' => '///']] as $client) {
			$response = $this->controller($client)->export('c1');
			$this->assertSame('attachment; filename=client.vcf', $this->headers($response)['Content-Disposition']);
		}
	}//end testNamelessClientFallsBackToClient()
}//end class
