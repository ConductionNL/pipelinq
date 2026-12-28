<?php

/**
 * Unit tests for ClientVcardController.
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
use PHPUnit\Framework\TestCase;

/**
 * The vCard download: a client the caller may not read is a 404, and the
 * file name is made safe from the client's name.
 *
 * @covers \OCA\Pipelinq\Controller\ClientVcardController
 */
final class ClientVcardControllerPr6092Test extends TestCase {

	/**
	 * A controller whose reader answers with the given client.
	 *
	 * @param array<string, mixed>|null $client The client the reader returns.
	 *
	 * @return ClientVcardController
	 */
	private function controller(?array $client): ClientVcardController {
		$reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$reader->method('read')->with('client-1', 'client_schema')->willReturn($client);

		return new ClientVcardController(
			request: $this->createMock(originalClassName: IRequest::class),
			reader: $reader,
			builder: new ClientVcardBuilder()
		);
	}//end controller()

	/**
	 * The headers the response was built with (getHeaders needs a running server).
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string>
	 */
	private function headers(DataDownloadResponse $response): array {
		$property = new \ReflectionProperty(Http\Response::class, 'headers');

		return $property->getValue($response);
	}//end headers()

	/**
	 * A client the caller cannot read is answered as not found.
	 *
	 * @return void
	 */
	public function testAnUnreadableClientIsNotFound(): void {
		$response = $this->controller(client: null)->export(id: 'client-1');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Client not found'], actual: $response->getData());
	}//end testAnUnreadableClientIsNotFound()

	/**
	 * A readable client downloads as a vCard file named after the client.
	 *
	 * @return void
	 */
	public function testAReadableClientDownloadsAsVcard(): void {
		$response = $this->controller(client: ['name' => 'Gemeente Utrecht', 'type' => 'organization', 'email' => 'info@utrecht.nl'])
			->export(id: 'client-1');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'text/vcard; charset=utf-8', actual: $this->headers(response: $response)['Content-Type']);
		$this->assertStringContainsString(needle: 'filename=Gemeente-Utrecht.vcf', haystack: $this->headers(response: $response)['Content-Disposition']);
		$this->assertStringContainsString(needle: "FN:Gemeente Utrecht\r\n", haystack: $response->render());
		$this->assertStringContainsString(needle: "EMAIL:info@utrecht.nl\r\n", haystack: $response->render());
	}//end testAReadableClientDownloadsAsVcard()

	/**
	 * Characters that could break out of the file name are replaced.
	 *
	 * @return void
	 */
	public function testTheFileNameIsMadeSafe(): void {
		$response = $this->controller(client: ['name' => '../a b/"c"', 'type' => 'person'])->export(id: 'client-1');

		$this->assertStringContainsString(needle: 'filename=..-a-b-c.vcf', haystack: $this->headers(response: $response)['Content-Disposition']);
		$this->assertStringNotContainsString(needle: '/', haystack: $this->headers(response: $response)['Content-Disposition']);
	}//end testTheFileNameIsMadeSafe()

	/**
	 * A name with nothing usable in it downloads as client.vcf.
	 *
	 * @return void
	 */
	public function testAnUnusableNameFallsBackToClient(): void {
		$response = $this->controller(client: ['name' => '///', 'type' => 'person'])->export(id: 'client-1');

		$this->assertStringContainsString(needle: 'filename=client.vcf', haystack: $this->headers(response: $response)['Content-Disposition']);
	}//end testAnUnusableNameFallsBackToClient()
}//end class
