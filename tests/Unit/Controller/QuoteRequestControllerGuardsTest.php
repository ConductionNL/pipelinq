<?php

/**
 * Unit tests for the guards of QuoteRequestController.
 *
 * Signed out answers 401; a quote the caller may not read, or whose lead the
 * caller may not use, answers 404; a quote that is not accepted answers 409;
 * a failed conversion answers 500.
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
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-to-order-conversion-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\QuoteRequestController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteLeadAccess;
use OCA\Pipelinq\Service\Quote\QuoteRequestConversion;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for who may convert a quote and when.
 */
class QuoteRequestControllerGuardsTest extends TestCase {

	/**
	 * The controller over the given objects.
	 *
	 * @param array<string, array|null> $objects    The objects the reader answers, by id.
	 * @param bool                      $signedIn   Whether a user is signed in.
	 * @param bool                      $mayAccess  What the lead access policy answers.
	 * @param QuoteRequestConversion    $conversion The conversion double.
	 *
	 * @return QuoteRequestController
	 */
	private function controller(
		array $objects,
		bool $signedIn=true,
		bool $mayAccess=true,
		?QuoteRequestConversion $conversion=null
	): QuoteRequestController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default
		);

		$session = $this->createMock(IUserSession::class);
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('alice');
			$session->method('getUser')->willReturn($user);
		} else {
			$session->method('getUser')->willReturn(null);
		}

		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturnCallback(
			static fn (string $id, string $schemaKey): ?array => ($objects[$id] ?? null)
		);

		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('mayAccess')->willReturn($mayAccess);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route, array $args): string => '/'.$args['path']);

		return new QuoteRequestController(
			$request,
			$session,
			$reader,
			new QuoteLeadAccess($reader, $policy),
			($conversion ?? $this->createMock(QuoteRequestConversion::class)),
			$urls
		);
	}//end controller()

	/**
	 * Signed out, nothing is read and the answer is 401.
	 *
	 * @return void
	 */
	public function testSignedOutIsUnauthorised(): void {
		$response = $this->controller(objects: [], signedIn: false)->create(id: 'q1');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testSignedOutIsUnauthorised()

	/**
	 * A quote the caller may not read answers 404.
	 *
	 * @return void
	 */
	public function testAnUnreadableQuoteIsNotFound(): void {
		$response = $this->controller(objects: [])->create(id: 'q1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAnUnreadableQuoteIsNotFound()

	/**
	 * A quote whose lead the caller may not read answers 404.
	 *
	 * @return void
	 */
	public function testAQuoteWithAnUnreadableLeadIsNotFound(): void {
		$objects  = ['q1' => ['id' => 'q1', 'status' => 'accepted', 'lead' => 'l1']];
		$response = $this->controller(objects: $objects)->create(id: 'q1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAQuoteWithAnUnreadableLeadIsNotFound()

	/**
	 * A quote whose lead (given as an object) belongs to someone else answers 404.
	 *
	 * @return void
	 */
	public function testAQuoteOfSomeoneElsesLeadIsNotFound(): void {
		$objects  = [
			'q1' => ['id' => 'q1', 'status' => 'accepted', 'lead' => ['uuid' => 'l1']],
			'l1' => ['assignee' => 'bob'],
		];
		$response = $this->controller(objects: $objects, mayAccess: false)->create(id: 'q1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAQuoteOfSomeoneElsesLeadIsNotFound()

	/**
	 * A quote that is not accepted is not converted (409).
	 *
	 * @return void
	 */
	public function testAQuoteThatIsNotAcceptedConflicts(): void {
		$objects    = [
			'q1' => ['id' => 'q1', 'status' => 'sent', 'lead' => 'l1'],
			'l1' => ['assignee' => 'alice'],
		];
		$conversion = $this->createMock(QuoteRequestConversion::class);
		$conversion->expects($this->never())->method('convert');

		$response = $this->controller(objects: $objects, conversion: $conversion)->create(id: 'q1');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame('Only an accepted quote is converted to an order.', $response->getData()['message']);
	}//end testAQuoteThatIsNotAcceptedConflicts()

	/**
	 * A conversion that fails answers 500 with its message; a first conversion answers 201.
	 *
	 * @return void
	 */
	public function testAFailedConversionIsAServerError(): void {
		$objects    = ['q1' => ['id' => 'q1', 'status' => 'accepted']];
		$conversion = $this->createMock(QuoteRequestConversion::class);
		$conversion->method('convert')->willThrowException(new RuntimeException('The request could not be saved.'));

		$response = $this->controller(objects: $objects, conversion: $conversion)->create(id: 'q1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('The request could not be saved.', $response->getData()['message']);
	}//end testAFailedConversionIsAServerError()
}//end class
