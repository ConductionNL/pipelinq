<?php

/**
 * Unit tests for EndpointMessageController.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\EndpointMessageController;
use OCA\Pipelinq\Controller\Support\EndpointAssertionGate;
use OCA\Pipelinq\Controller\Support\EndpointUploads;
use OCA\Pipelinq\Portal\PortalAssertionVerifier;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCA\Pipelinq\Service\Endpoint\EndpointAnswer;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageReply;
use OCA\Pipelinq\Service\Endpoint\EndpointMessageStart;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for EndpointMessageController.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-replies-to-a-message-with-files-in-the-customer-portal-req-cmp-003
 */
class EndpointMessageControllerTest extends TestCase {

	private const SECRET = 'pipelinq-message-test-secret-0123';

	/** @var EndpointMessageReply&MockObject */
	private EndpointMessageReply $replies;

	/** @var EndpointMessageStart&MockObject */
	private EndpointMessageStart $starts;

	/** @var IThrottler&MockObject */
	private IThrottler $throttler;

	/**
	 * Builds the reply service and throttler doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->replies   = $this->createMock(originalClassName: EndpointMessageReply::class);
		$this->starts    = $this->createMock(originalClassName: EndpointMessageStart::class);
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
	}//end setUp()

	/**
	 * A controller for one request.
	 *
	 * @param string               $assertion The X-Portal-Subject header value.
	 * @param array<string, mixed> $params    The forwarded body.
	 * @param mixed                $files     What getUploadedFile('files') answers.
	 *
	 * @return EndpointMessageController
	 */
	private function controller(string $assertion, array $params, mixed $files = null): EndpointMessageController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturnCallback(static function (string $name) use ($assertion): string {
			if ($name === 'X-Portal-Subject') {
				return $assertion;
			}

			return '';
		});
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getUploadedFile')->willReturnCallback(static function (string $key) use ($files): mixed {
			if ($key === 'files') {
				return $files;
			}

			return null;
		});
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new EndpointMessageController(
			request: $request,
			gate: new EndpointAssertionGate(verifier: new PortalAssertionVerifier(secretOverride: self::SECRET), throttler: $this->throttler),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			replies: $this->replies,
			starts: $this->starts
		);
	}//end controller()

	/**
	 * An assertion as portaliq mints it, with the client reference claim.
	 *
	 * @param string $audience The subject's audience.
	 * @param string $secret   The signing secret.
	 *
	 * @return string
	 */
	private function assertion(string $audience = 'customer', string $secret = self::SECRET): string {
		$iat = time();
		$claims = [
			'sub'          => 'subj-wilma',
			'audience'     => $audience,
			'clientId'     => 'client-wilma',
			'organisation' => '',
			'trust'        => 'substantial',
			'jti'          => 'jti-1',
			'use'          => 'assertion',
			'iat'          => $iat,
			'exp'          => ($iat + 60),
			'iss'          => 'portaliq',
		];
		$h = $this->b64(bytes: (string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$c = $this->b64(bytes: (string)json_encode($claims));

		return $h . '.' . $c . '.' . $this->b64(bytes: hash_hmac('sha256', $h . '.' . $c, $secret, true));
	}//end assertion()

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 *
	 * @return string
	 */
	private function b64(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}//end b64()

	/**
	 * Scenario: Wilma replies to Kees with a photo. The client comes from the
	 * assertion, the files from the multipart `files[]` field.
	 *
	 * @return void
	 */
	public function testTheReplyIsWrittenForTheClientInTheAssertion(): void {
		$files = [
			'name' => ['meterkast.jpg'],
			'type' => ['image/jpeg'],
			'tmp_name' => ['/tmp/php-upload-1'],
			'error' => [0],
			'size' => [2048],
		];
		$this->replies->expects($this->once())->method('reply')->with(
			'client-wilma',
			new EndpointAnswer(
				target: 'msg-kees',
				text: 'De meterkast is vrij',
				uploads: [['name' => 'meterkast.jpg', 'type' => 'image/jpeg', 'tmp_name' => '/tmp/php-upload-1', 'error' => 0, 'size' => 2048]]
			)
		)->willReturn(['status' => 'sent', 'id' => 'reply-1', 'attachmentCount' => 1]);

		$response = $this->controller(
			assertion: $this->assertion(),
			params: ['message' => 'msg-kees', 'text' => ' De meterkast is vrij ', 'clientId' => 'forged'],
			files: $files
		)->reply();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: 'reply-1', actual: $response->getData()['id']);
	}//end testTheReplyIsWrittenForTheClientInTheAssertion()

	/**
	 * A message id or text that is no string is sent as empty.
	 *
	 * @return void
	 */
	public function testANonStringParameterIsSentEmpty(): void {
		$this->replies->expects($this->once())->method('reply')->with('client-wilma', new EndpointAnswer(target: '', text: 'Hallo', uploads: []))
			->willReturn(['status' => 'sent', 'id' => 'reply-2', 'attachmentCount' => 0]);

		$response = $this->controller(assertion: $this->assertion(), params: ['message' => ['msg-kees'], 'text' => 'Hallo'])->reply();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
	}//end testANonStringParameterIsSentEmpty()

	/**
	 * Scenario: another client's message: 404 and a rejected attempt.
	 *
	 * @return void
	 */
	public function testAnotherClientsMessageIsNotFound(): void {
		$this->replies->method('reply')->willReturn(['status' => 'not_found']);
		$this->throttler->expects($this->once())->method('registerAttempt');

		$response = $this->controller(assertion: $this->assertion(), params: ['message' => 'msg-other', 'text' => 'Hallo'])->reply();

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testAnotherClientsMessageIsNotFound()

	/**
	 * No text or too many files: 422; a refused file keeps its own status and code.
	 *
	 * @return void
	 */
	public function testRefusalsKeepTheirStatus(): void {
		$outcomes = [
			['status' => 'incomplete'],
			['status' => 'too_many_files'],
			new PortalException(
				status: Http::STATUS_UNSUPPORTED_MEDIA_TYPE,
				errorCode: 'fileTypeNotAllowed',
				message: 'Dit soort bestand kan niet worden toegevoegd.'
			),
			new RuntimeException('store down'),
		];
		$this->replies->method('reply')->willReturnCallback(
			static function () use (&$outcomes): array {
				$outcome = array_shift($outcomes);
				if ($outcome instanceof \Throwable) {
					throw $outcome;
				}

				return $outcome;
			}
		);

		$statuses = [];
		for ($i = 0; $i < 4; $i++) {
			$statuses[] = $this->controller(assertion: $this->assertion(), params: ['message' => 'msg-kees'])->reply()->getStatus();
		}

		$this->assertSame(
			expected: [
				Http::STATUS_UNPROCESSABLE_ENTITY,
				Http::STATUS_UNPROCESSABLE_ENTITY,
				Http::STATUS_UNSUPPORTED_MEDIA_TYPE,
				Http::STATUS_SERVICE_UNAVAILABLE,
			],
			actual: $statuses
		);
	}//end testRefusalsKeepTheirStatus()

	/**
	 * A new message is written for the client in the assertion, never for a
	 * client the body names; its refusals keep their status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portal-message-start/tasks.md#task-1
	 */
	public function testANewMessageIsWrittenForTheClientInTheAssertion(): void {
		$outcomes = [
			['status' => 'sent', 'id' => 'msg-1', 'attachmentCount' => 0],
			['status' => 'not_found'],
			['status' => 'incomplete'],
			new RuntimeException('store down'),
		];
		$this->starts->expects($this->exactly(4))->method('start')->willReturnCallback(
			function (string $clientRef, array $message) use (&$outcomes): array {
				$this->assertSame(expected: 'client-wilma', actual: $clientRef);
				$this->assertSame(expected: ['subject' => 'Vraag', 'text' => 'Kan het?', 'uploads' => []], actual: $message);
				$outcome = array_shift($outcomes);
				if ($outcome instanceof \Throwable) {
					throw $outcome;
				}

				return $outcome;
			}
		);

		$statuses = [];
		for ($i = 0; $i < 4; $i++) {
			$statuses[] = $this->controller(
				assertion: $this->assertion(),
				params: ['subject' => 'Vraag', 'text' => 'Kan het?', 'clientId' => 'forged']
			)->send()->getStatus();
		}

		$this->assertSame(
			expected: [
				Http::STATUS_CREATED,
				Http::STATUS_NOT_FOUND,
				Http::STATUS_UNPROCESSABLE_ENTITY,
				Http::STATUS_SERVICE_UNAVAILABLE,
			],
			actual: $statuses
		);
	}//end testANewMessageIsWrittenForTheClientInTheAssertion()

	/**
	 * A forged assertion writes no new message.
	 *
	 * @return void
	 */
	public function testANewMessageNeedsAVerifiedAssertion(): void {
		$this->starts->expects($this->never())->method('start');

		$response = $this->controller(assertion: $this->assertion(secret: 'wrong-secret-0123456789abcdef'), params: [])->send();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testANewMessageNeedsAVerifiedAssertion()

	/**
	 * A forged or missing assertion is 401; a citizen is 403; nothing is written.
	 *
	 * @return void
	 */
	public function testOnlyAVerifiedCustomerMayReply(): void {
		$this->replies->expects($this->never())->method('reply');

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(assertion: '', params: [])->reply()->getStatus());
		$this->assertSame(
			expected: Http::STATUS_UNAUTHORIZED,
			actual: $this->controller(assertion: $this->assertion(secret: 'another-secret-entirely-0123456789'), params: [])->reply()->getStatus()
		);
		$controller = $this->controller(assertion: $this->assertion(audience: 'citizen'), params: []);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->reply()->getStatus());
	}//end testOnlyAVerifiedCustomerMayReply()

	/**
	 * One upload, PHP's parallel arrays, empty entries and too many: the list the service gets.
	 *
	 * @return void
	 */
	public function testUploadsAreFlattenedIntoAList(): void {
		$this->assertSame(expected: [], actual: EndpointUploads::listOf(uploaded: null, keep: 6));
		$this->assertSame(expected: [], actual: EndpointUploads::listOf(uploaded: ['tmp_name' => '', 'error' => 4], keep: 6));

		$one = ['name' => 'a.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 1];
		$this->assertSame(expected: [$one], actual: EndpointUploads::listOf(uploaded: $one, keep: 6));

		$many = ['name' => [], 'type' => [], 'tmp_name' => [], 'error' => [], 'size' => []];
		for ($i = 0; $i < 8; $i++) {
			$many['name'][] = 'f' . $i . '.pdf';
			$many['type'][] = 'application/pdf';
			$many['tmp_name'][] = '/tmp/f' . $i;
			if ($i === 0) {
				$many['tmp_name'][$i] = '';
			}
			$many['error'][] = 0;
			$many['size'][] = 1;
		}

		$list = EndpointUploads::listOf(uploaded: $many, keep: 6);
		// The empty entry is left out, and no more than `keep` are kept.
		$this->assertCount(expectedCount: 6, haystack: $list);
		$this->assertSame(expected: 'f1.pdf', actual: $list[0]['name']);
		$this->assertSame(expected: '/tmp/f6', actual: $list[5]['tmp_name']);
	}//end testUploadsAreFlattenedIntoAList()
	/**
	 * Scenario: the municipality answers its own request with a file. The
	 * client comes from the assertion, the request and the answer from the
	 * action's form fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function testARequestAnswerIsWrittenForTheClientInTheAssertion(): void {
		$files = [
			'name' => ['scherm.png'],
			'type' => ['image/png'],
			'tmp_name' => ['/tmp/php-upload-2'],
			'error' => [0],
			'size' => [512],
		];
		$this->replies->expects($this->never())->method('reply');
		$this->replies->expects($this->once())->method('replyToRequest')->with(
			'client-wilma',
			new EndpointAnswer(
				target: 'req-1',
				text: 'Hier is een schermafdruk.',
				uploads: [['name' => 'scherm.png', 'type' => 'image/png', 'tmp_name' => '/tmp/php-upload-2', 'error' => 0, 'size' => 512]]
			)
		)->willReturn(['status' => 'sent', 'id' => 'answer-1', 'attachmentCount' => 1]);

		$response = $this->controller(
			assertion: $this->assertion(audience: 'client'),
			params: ['request' => 'req-1', 'description' => ' Hier is een schermafdruk. ', 'clientId' => 'forged'],
			files: $files
		)->replyToRequest();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$this->assertSame(expected: 'answer-1', actual: $response->getData()['id']);
	}//end testARequestAnswerIsWrittenForTheClientInTheAssertion()

	/**
	 * Another client's request is a 404; a caller without a valid assertion
	 * writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-organisation-answers-its-own-request-with-files
	 */
	public function testARequestAnswerOnSomeoneElsesRequestIsNotFound(): void {
		$this->replies->method('replyToRequest')->willReturn(['status' => 'not_found']);
		$response = $this->controller(
			assertion: $this->assertion(audience: 'client'),
			params: ['request' => 'req-other', 'description' => 'Hallo']
		)->replyToRequest();
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());

		$replies = $this->createMock(originalClassName: EndpointMessageReply::class);
		$replies->expects($this->never())->method('replyToRequest');
		$this->replies = $replies;
		$refused = $this->controller(
			assertion: $this->assertion(audience: 'client', secret: 'wrong-secret-of-the-right-length-000000'),
			params: ['request' => 'req-1', 'description' => 'Hallo']
		)->replyToRequest();
		$this->assertNotSame(expected: Http::STATUS_CREATED, actual: $refused->getStatus());
	}//end testARequestAnswerOnSomeoneElsesRequestIsNotFound()
}//end class
