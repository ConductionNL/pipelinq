<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\QuoteLeadLinesController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteLeadLines;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Offering and copying a lead's products onto a quote, and who may do it.
 */
#[CoversClass(\OCA\Pipelinq\Controller\QuoteLeadLinesController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteLeadLines::class)]
#[UsesClass(\OCA\Pipelinq\Service\Quote\QuoteRefusedException::class)]
class QuoteLeadLinesControllerTest extends TestCase {
	private IUserSession&MockObject $session;

	private CallerObjectReaderInterface&MockObject $reader;

	private ObjectOwnerAccessPolicy&MockObject $policy;

	private QuoteLeadLines&MockObject $lines;

	protected function setUp(): void {
		$this->session = $this->createMock(originalClassName: IUserSession::class);
		$this->reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$this->policy = $this->createMock(originalClassName: ObjectOwnerAccessPolicy::class);
		$this->lines = $this->createMock(originalClassName: QuoteLeadLines::class);
	}

	private function controller(): QuoteLeadLinesController {
		return new QuoteLeadLinesController(
			$this->createMock(originalClassName: IRequest::class),
			$this->session,
			$this->reader,
			$this->policy,
			$this->lines,
		);
	}

	private function signedIn(string $uid = 'alice'): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}

	public function testNoUserIsRefusedWith401(): void {
		$this->session->method('getUser')->willReturn(null);

		$response = $this->controller()->offer(id: 'q1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testAnUnreadableQuoteIs404(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->copy(id: 'q1')->getStatus());
	}

	public function testAQuoteWhoseLeadCannotBeReadIs404(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturnMap([
			['q1', 'salesQuote_schema', ['id' => 'q1', 'lead' => 'l1']],
			['l1', 'lead_schema', null],
		]);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->offer(id: 'q1')->getStatus());
	}

	public function testALeadTheCallerMayNotActOnHidesTheQuote(): void {
		$this->signedIn(uid: 'mallory');
		$this->reader->method('read')->willReturnMap([
			['q1', 'salesQuote_schema', ['id' => 'q1', 'lead' => 'l1']],
			['l1', 'lead_schema', ['assignee' => 'alice']],
		]);
		$this->policy->expects($this->once())->method('mayAccess')
			->with('mallory', ['assignee' => 'alice', 'id' => 'l1'], 'assignee')->willReturn(false);
		$this->lines->expects($this->never())->method('offer');

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller()->offer(id: 'q1')->getStatus());
	}

	public function testTheOfferIsTheLeadLinesAnswer(): void {
		$this->signedIn();
		$quote = ['id' => 'q1', 'lead' => ['id' => 'l1']];
		$this->reader->method('read')->willReturnMap([
			['q1', 'salesQuote_schema', $quote],
			['l1', 'lead_schema', ['id' => 'l1']],
		]);
		$this->policy->method('mayAccess')->willReturn(true);
		$this->lines->expects($this->once())->method('offer')->with('q1', $quote)->willReturn(['available' => true, 'count' => 2]);

		$response = $this->controller()->offer(id: 'q1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['available' => true, 'count' => 2], $response->getData());
	}

	public function testAFailedOfferReportsNothingAvailableWithTheMessage(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturn(['id' => 'q1']);
		$this->lines->method('offer')->willThrowException(new RuntimeException('register missing'));

		$response = $this->controller()->offer(id: 'q1');

		$this->assertSame(['available' => false, 'count' => 0, 'message' => 'register missing'], $response->getData());
	}

	public function testACopyAnswers201WithTheNumberOfLines(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturn(['id' => 'q1']);
		$this->lines->method('copy')->with('q1', ['id' => 'q1'])->willReturn(3);

		$response = $this->controller()->copy(id: 'q1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['lines' => 3], $response->getData());
	}

	public function testARefusedCopyKeepsTheRefusalStatus(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturn(['id' => 'q1']);
		$this->lines->method('copy')->willThrowException(new QuoteRefusedException('Quote already has lines', Http::STATUS_CONFLICT));

		$response = $this->controller()->copy(id: 'q1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['message' => 'Quote already has lines'], $response->getData());
	}

	public function testAnyOtherCopyFailureIs500(): void {
		$this->signedIn();
		$this->reader->method('read')->willReturn(['id' => 'q1']);
		$this->lines->method('copy')->willThrowException(new RuntimeException('register not set up'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller()->copy(id: 'q1')->getStatus());
	}
}
