<?php

/**
 * Unit tests for ClientVcardController: the vCard download and the refusal for a client the caller may not read.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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
 * Tests for ClientVcardController::export().
 *
 * @covers \OCA\Pipelinq\Controller\ClientVcardController
 */
class ClientVcardControllerPr6029Test extends TestCase {

	/**
	 * Build the controller over a reader answering $client.
	 *
	 * @param array<string, mixed>|null $client  What the reader returns.
	 * @param string                    $vcard   What the builder returns.
	 * @param array<int, mixed>         $built   Receives the client the builder was given.
	 *
	 * @return ClientVcardController The controller.
	 */
	private function controller(?array $client, string $vcard, array &$built = []): ClientVcardController {
		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn($client);
		$builder = $this->createMock(ClientVcardBuilder::class);
		$builder->method('build')->willReturnCallback(
			function (array $given) use ($vcard, &$built): string {
				$built[] = $given;
				return $vcard;
			}
		);

		return new ClientVcardController($this->createMock(IRequest::class), $reader, $builder);
	}//end controller()

	/**
	 * A response's own headers; getHeaders() would also reach for the server container.
	 *
	 * @param DataDownloadResponse $response The response.
	 *
	 * @return array<string, string> The headers.
	 */
	private static function headers(DataDownloadResponse $response): array {
		return (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
	}//end headers()

	/**
	 * A client the caller may not read answers 404 and builds nothing.
	 *
	 * @return void
	 */
	public function testUnreadableClientIsNotFound(): void {
		$built = [];
		$response = $this->controller(null, 'x', $built)->export('abc');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Client not found'], $response->getData());
		$this->assertSame([], $built);
	}//end testUnreadableClientIsNotFound()

	/**
	 * The file name is the client name with unsafe characters replaced.
	 *
	 * @return void
	 */
	public function testFileNameIsSanitised(): void {
		$built = [];
		$client = ['name' => 'Jan / de Vries?'];
		$response = $this->controller($client, "BEGIN:VCARD\n", $built)->export('abc');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$headers = self::headers($response);
		$this->assertStringContainsString('Jan-de-Vries.vcf', $headers['Content-Disposition']);
		$this->assertStringContainsString('text/vcard', $headers['Content-Type']);
		$this->assertSame([$client], $built);
	}//end testFileNameIsSanitised()

	/**
	 * A name with no usable characters, or none at all, falls back to "client".
	 *
	 * @return void
	 */
	public function testEmptyNameFallsBackToClient(): void {
		foreach ([['name' => '???'], []] as $client) {
			$response = $this->controller($client, 'v')->export('abc');
			$this->assertInstanceOf(DataDownloadResponse::class, $response);
			$this->assertStringContainsString('client.vcf', self::headers($response)['Content-Disposition']);
		}
	}//end testEmptyNameFallsBackToClient()
}//end class
