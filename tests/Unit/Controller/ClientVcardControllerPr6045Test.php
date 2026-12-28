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
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ClientVcardController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Service\ClientVcardBuilder;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Exporting a client as a vCard: the file name, the body and the not-found answer.
 *
 * @covers \OCA\Pipelinq\Controller\ClientVcardController
 */
class ClientVcardControllerPr6045Test extends TestCase {

	/**
	 * Build the controller around a reader that answers the given client.
	 *
	 * @param array<string, mixed>|null $client The client the reader answers, or null.
	 *
	 * @return ClientVcardController The controller.
	 */
	private function controller(?array $client): ClientVcardController {
		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn($client);

		$builder = $this->createMock(ClientVcardBuilder::class);
		$builder->method('build')->willReturnCallback(static fn (array $row): string => 'VCARD:' . ($row['name'] ?? ''));

		return new ClientVcardController(request: $this->createMock(IRequest::class), reader: $reader, builder: $builder);
	}//end controller()

	/**
	 * The headers the controller set, read without Nextcloud's own security headers.
	 *
	 * @param Response $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private function headersOf(Response $response): array {
		$property = new ReflectionProperty(Response::class, 'headers');

		return $property->getValue($response);
	}//end headersOf()

	/**
	 * A client that does not exist, or the caller may not read, is a 404 with no card.
	 *
	 * @return void
	 */
	public function testAnUnknownClientAnswersNotFound(): void {
		$response = $this->controller(client: null)->export(id: 'missing');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
	}//end testAnUnknownClientAnswersNotFound()

	/**
	 * The card is the builder's output, downloaded as a vCard named after the client.
	 *
	 * @return void
	 */
	public function testAClientIsDownloadedAsAVcardNamedAfterIt(): void {
		$response = $this->controller(client: ['name' => 'Acme BV'])->export(id: 'c1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('VCARD:Acme BV', $response->render());
		$headers = $this->headersOf(response: $response);
		$this->assertSame('text/vcard; charset=utf-8', $headers['Content-Type']);
		$this->assertStringContainsString('filename=Acme-BV.vcf', $headers['Content-Disposition']);
	}//end testAClientIsDownloadedAsAVcardNamedAfterIt()

	/**
	 * Characters that are unsafe in a file name collapse to one dash and the ends are trimmed.
	 *
	 * @return void
	 */
	public function testUnsafeCharactersInTheNameNeverReachTheFileName(): void {
		$response = $this->controller(client: ['name' => '  ../Jan & "Piet"/ '])->export(id: 'c1');

		$disposition = $this->headersOf(response: $response)['Content-Disposition'];
		$this->assertStringContainsString('filename=..-Jan-Piet.vcf', $disposition);
		$this->assertStringNotContainsString('/', $disposition);
		$this->assertStringNotContainsString('&', $disposition);
	}//end testUnsafeCharactersInTheNameNeverReachTheFileName()

	/**
	 * A client without a usable name is downloaded as client.vcf.
	 *
	 * @return void
	 */
	public function testANamelessClientFallsBackToClient(): void {
		$withoutName = $this->controller(client: ['email' => 'x@example.org'])->export(id: 'c1');
		$onlySymbols = $this->controller(client: ['name' => '&&&'])->export(id: 'c2');

		$this->assertStringContainsString('filename=client.vcf', $this->headersOf(response: $withoutName)['Content-Disposition']);
		$this->assertStringContainsString('filename=client.vcf', $this->headersOf(response: $onlySymbols)['Content-Disposition']);
	}//end testANamelessClientFallsBackToClient()
}//end class
