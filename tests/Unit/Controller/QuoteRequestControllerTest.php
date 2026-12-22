<?php

/**
 * Unit tests for QuoteRequestController.
 *
 * A quote converted before answers 409 with its existing request, unless the
 * body says `force: true`; then a second request is made (201).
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

/**
 * Tests for the duplicate-request refusal and its `force` override.
 */
class QuoteRequestControllerTest extends TestCase {

	/**
	 * The controller for a converted quote, with the request's `force` parameter.
	 *
	 * @param mixed                  $force      What the request carries as `force`.
	 * @param QuoteRequestConversion $conversion The conversion double.
	 *
	 * @return QuoteRequestController
	 */
	private function controller(mixed $force, QuoteRequestConversion $conversion): QuoteRequestController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'force' ? ($force ?? $default) : $default)
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn(['id' => 'q1', 'status' => 'accepted', 'request' => 'r-old']);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route, array $args): string => '/'.$args['path']);

		return new QuoteRequestController(
			$request,
			$session,
			$reader,
			new QuoteLeadAccess($reader, $this->createMock(ObjectOwnerAccessPolicy::class)),
			$conversion,
			$urls
		);
	}//end controller()

	/**
	 * Without `force`, a converted quote answers 409 with its request and converts nothing.
	 *
	 * @return void
	 */
	public function testConvertedQuoteIsRefusedWithoutForce(): void {
		$conversion = $this->createMock(QuoteRequestConversion::class);
		$conversion->expects($this->never())->method('convert');

		$response = $this->controller(force: null, conversion: $conversion)->create(id: 'q1');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame('r-old', $response->getData()['request']);
		self::assertSame('/tickets/r-old', $response->getData()['url']);
	}//end testConvertedQuoteIsRefusedWithoutForce()

	/**
	 * A `force` that is not true (here the string 'false') still refuses.
	 *
	 * @return void
	 */
	public function testForceFalseStringStillRefuses(): void {
		$conversion = $this->createMock(QuoteRequestConversion::class);
		$conversion->expects($this->never())->method('convert');

		$response = $this->controller(force: 'false', conversion: $conversion)->create(id: 'q1');

		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
	}//end testForceFalseStringStillRefuses()

	/**
	 * With `force: true` a second request is made.
	 *
	 * @return void
	 */
	public function testForceMakesASecondRequest(): void {
		$conversion = $this->createMock(QuoteRequestConversion::class);
		$conversion->expects($this->once())->method('convert')->willReturn(['id' => 'r-new', 'title' => 'Order']);

		$response = $this->controller(force: true, conversion: $conversion)->create(id: 'q1');

		self::assertSame(Http::STATUS_CREATED, $response->getStatus());
		self::assertSame('r-new', $response->getData()['id']);
		self::assertSame('/tickets/r-new', $response->getData()['url']);
	}//end testForceMakesASecondRequest()
}//end class
