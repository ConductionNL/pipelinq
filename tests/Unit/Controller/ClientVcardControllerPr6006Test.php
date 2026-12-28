<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ClientVcardController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Service\ClientVcardBuilder;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the client vCard download.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-export
 */
class ClientVcardControllerPr6006Test extends TestCase {

	/**
	 * A controller whose reader answers the given client.
	 *
	 * @param array<string, mixed>|null $client The client the reader answers.
	 *
	 * @return ClientVcardController
	 */
	private function controller(?array $client): ClientVcardController {
		$reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$reader->method('read')->with('c-1', 'client_schema')->willReturn($client);
		$builder = $this->createMock(originalClassName: ClientVcardBuilder::class);
		$builder->method('build')->willReturn("BEGIN:VCARD\r\nEND:VCARD\r\n");

		return new ClientVcardController(request: $this->createMock(originalClassName: IRequest::class), reader: $reader, builder: $builder);
	}//end controller()

	/**
	 * The file name of a download.
	 *
	 * @param DataDownloadResponse $response The download.
	 *
	 * @return string
	 */
	private function fileName(DataDownloadResponse $response): string {
		preg_match('/filename="?([^";]*)"?/', (string)($this->headers(response: $response)['Content-Disposition'] ?? ''), $match);

		return (string)($match[1] ?? '');
	}//end fileName()

	/**
	 * The headers a response set, read without booting Nextcloud (getHeaders() asks the server).
	 *
	 * @param DataDownloadResponse $response The download.
	 *
	 * @return array<string, string>
	 */
	private function headers(DataDownloadResponse $response): array {
		return (array)(new \ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}//end headers()

	/**
	 * A client downloads as a vCard named after the client, with unsafe characters replaced.
	 *
	 * @return void
	 */
	public function testAClientDownloadsAsAVcardNamedAfterIt(): void {
		$response = $this->controller(client: ['name' => 'Bakkerij De Graaf / Utrecht'])->export(id: 'c-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'Bakkerij-De-Graaf-Utrecht.vcf', actual: $this->fileName(response: $response));
		$this->assertSame(expected: 'text/vcard; charset=utf-8', actual: $this->headers(response: $response)['Content-Type']);
		$this->assertSame(expected: "BEGIN:VCARD\r\nEND:VCARD\r\n", actual: $response->render());
	}//end testAClientDownloadsAsAVcardNamedAfterIt()

	/**
	 * A client without a usable name downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testAClientWithoutAUsableNameIsCalledClient(): void {
		$this->assertSame(expected: 'client.vcf', actual: $this->fileName(response: $this->controller(client: ['name' => '***'])->export(id: 'c-1')));
		$this->assertSame(expected: 'client.vcf', actual: $this->fileName(response: $this->controller(client: [])->export(id: 'c-1')));
	}//end testAClientWithoutAUsableNameIsCalledClient()

	/**
	 * An unknown or unreadable client is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownClientIsNotFound(): void {
		$response = $this->controller(client: null)->export(id: 'c-1');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 404, actual: $response->getStatus());
	}//end testAnUnknownClientIsNotFound()
}//end class
