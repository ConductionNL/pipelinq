<?php

/**
 * Unit tests for EndpointQuoteSigning.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Endpoint;

use DateTime;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Endpoint\EndpointQuoteSigning;
use OCA\Pipelinq\Service\Endpoint\EndpointQuoteSigningRequest;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Signing, declining and reading the client's own quote in the portal.
 */
class EndpointQuoteSigningTest extends TestCase {

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $quotes;

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var QuoteSigningDocument&MockObject */
	private QuoteSigningDocument $document;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->quotes   = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->engine   = $this->createMock(originalClassName: TransitionEngine::class);
		$this->document = $this->createMock(originalClassName: QuoteSigningDocument::class);
	}//end setUp()

	/**
	 * The service with a fixed clock.
	 *
	 * @return EndpointQuoteSigning
	 */
	private function service(): EndpointQuoteSigning {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(datetime: '2026-12-23T11:00:00+00:00'));
		return new EndpointQuoteSigning(
			quotes: $this->quotes,
			engine: $this->engine,
			document: $this->document,
			time: $time,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * Signing stores who signed and when, then accepts the quote.
	 *
	 * @return void
	 */
	public function testSigningStoresTheSignatureAndAcceptsTheQuote(): void {
		$this->quotes->method('find')->willReturn(['id' => 'q1', 'client' => 'c1', 'status' => 'sent']);
		$this->quotes->expects($this->once())->method('save')->with(
			'salesQuote',
			$this->callback(callback:
				static fn (array $data): bool => $data['signingStatus'] === 'signed'
					&& $data['signedAt'] === '2026-12-23T11:00:00+00:00'
					&& $data['acceptedAt'] === '2026-12-23T11:00:00+00:00'
					&& $data['signedBy'] === 'subject-7'
					&& $data['acceptedStatements'] === [PortalQuotes::SIGN_STATEMENT]
			),
			'q1'
		);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('q1', 'accept', 'pipelinq');

		$result = $this->service()->sign(request: self::ask(clientRef: 'c1', quoteId: 'q1', subject: ' subject-7 ', consent: true));
		$this->assertSame(expected: 'signed', actual: $result['status']);
		$this->assertSame(expected: 'q1', actual: $result['id']);
	}//end testSigningStoresTheSignatureAndAcceptsTheQuote()

	/**
	 * Declining keeps the moment and the reason, then rejects the quote.
	 *
	 * @return void
	 */
	public function testDecliningKeepsTheReasonAndRejectsTheQuote(): void {
		$this->quotes->method('find')->willReturn(['id' => 'q1', 'client' => 'c1', 'status' => 'sent']);
		$this->quotes->expects($this->once())->method('save')->with(
			'salesQuote',
			$this->callback(callback:
				static fn (array $data): bool => $data['signingStatus'] === 'declined'
					&& $data['declinedAt'] === '2026-12-23T11:00:00+00:00'
					&& $data['declineReason'] === 'Te duur'
			),
			'q1'
		);
		$this->engine->expects($this->once())->method('transitionAsSystem')->with('q1', 'reject', 'pipelinq');

		$result = $this->service()->decline(request: self::ask(clientRef: 'c1', quoteId: 'q1', reason: '  Te duur '));
		$this->assertSame(expected: 'declined', actual: $result['status']);
	}//end testDecliningKeepsTheReasonAndRejectsTheQuote()

	/**
	 * Another client's quote, a missing quote or no client: not found, nothing written.
	 *
	 * @return void
	 */
	public function testAnotherClientsQuoteIsNotFoundAndNothingIsWritten(): void {
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c2', 'status' => 'sent']],
				['salesQuote', 'q9', null],
			]
		);
		$this->quotes->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');
		$this->document->expects($this->never())->method('quotePdf');

		$service = $this->service();
		$this->assertSame(expected: 'not_found', actual: $service->sign(request: self::ask(clientRef: 'c1', quoteId: 'q1', consent: true))['status']);
		$this->assertSame(expected: 'not_found', actual: $service->sign(request: self::ask(clientRef: 'c1', quoteId: 'q9', consent: true))['status']);
		$this->assertSame(expected: 'not_found', actual: $service->decline(request: self::ask(clientRef: '', quoteId: 'q1', reason: 'r'))['status']);
		$this->assertSame(expected: 'not_found', actual: $service->decline(request: self::ask(clientRef: 'c1', quoteId: '', reason: 'r'))['status']);
		$this->assertSame(expected: 'not_found', actual: $service->document(request: self::ask(clientRef: 'c1', quoteId: 'q1'))['status']);
	}//end testAnotherClientsQuoteIsNotFoundAndNothingIsWritten()

	/**
	 * Only a sent quote, with the consent or a reason, is signed or declined.
	 *
	 * @return void
	 */
	public function testOnlyASentQuoteWithConsentOrAReasonIsAnswered(): void {
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c1', 'status' => 'accepted']],
				['salesQuote', 'q2', ['id' => 'q2', 'client' => 'c1', 'status' => 'sent']],
			]
		);
		$this->quotes->expects($this->never())->method('save');
		$this->engine->expects($this->never())->method('transitionAsSystem');

		$service = $this->service();
		$this->assertSame(expected: 'not_open', actual: $service->sign(request: self::ask(clientRef: 'c1', quoteId: 'q1', consent: true))['status']);
		$this->assertSame(expected: 'not_open', actual: $service->decline(request: self::ask(clientRef: 'c1', quoteId: 'q1', reason: 'r'))['status']);
		$this->assertSame(expected: 'incomplete', actual: $service->sign(request: self::ask(clientRef: 'c1', quoteId: 'q2', consent: false))['status']);
		$this->assertSame(expected: 'incomplete', actual: $service->decline(request: self::ask(clientRef: 'c1', quoteId: 'q2', reason: '   '))['status']);
	}//end testOnlyASentQuoteWithConsentOrAReasonIsAnswered()

	/**
	 * The document is the quote's PDF, also once the quote is signed.
	 *
	 * @return void
	 */
	public function testTheDocumentIsTheQuotesPdf(): void {
		$this->quotes->method('find')->willReturnMap(
			[
				['salesQuote', 'q1', ['id' => 'q1', 'client' => 'c1', 'status' => 'accepted', 'lead' => 'l1', 'number' => 'OFF-2026-0007']],
				['salesQuote', 'q2', ['id' => 'q2', 'client' => 'c1', 'status' => 'sent']],
			]
		);
		$pdf = $this->createMock(originalClassName: File::class);
		$pdf->method('getName')->willReturn('OFF-2026-0007.pdf');
		$pdf->method('getContent')->willReturn('%PDF-1.7');
		$this->document->method('quotePdf')->willReturnCallback(
			static function (string $quoteId, array $quote) use ($pdf): ?File {
				if ($quoteId === 'q1' && $quote['lead'] === 'l1' && $quote['number'] === 'OFF-2026-0007') {
					return $pdf;
				}

				return null;
			}
		);

		$service = $this->service();
		$shown   = $service->document(request: self::ask(clientRef: 'c1', quoteId: 'q1'));
		$this->assertSame(expected: 'shown', actual: $shown['status']);
		$this->assertSame(expected: 'OFF-2026-0007.pdf', actual: $shown['documentName']);
		$this->assertSame(expected: 'application/pdf', actual: $shown['mimeType']);
		$this->assertSame(expected: base64_encode('%PDF-1.7'), actual: $shown['contentBase64']);
		$this->assertSame(expected: 'no_document', actual: $service->document(request: self::ask(clientRef: 'c1', quoteId: 'q2'))['status']);
	}//end testTheDocumentIsTheQuotesPdf()

	/**
	 * The three actions follow portaliq's signing contract.
	 *
	 * @return void
	 */
	public function testTheActionsFollowThePortalSigningContract(): void {
		$actions = [];
		foreach (PortalQuotes::signingActions() as $action) {
			$actions[$action['id']] = $action;
			$this->assertSame(expected: 'quote', actual: $action['rowField']);
			$this->assertSame(expected: 'clientId', actual: $action['scopeClaim']);
			$this->assertSame(expected: PortalQuotes::COLLECTION, actual: $action['attachTo']['collection']);
		}

		$this->assertSame(expected: ['sign', 'decline', 'viewDocument'], actual: array_keys($actions));
		$this->assertContains(needle: 'consent', haystack: $actions['sign']['fields']);
		$this->assertContains(needle: 'reason', haystack: $actions['decline']['fields']);
		$this->assertSame(expected: ['field' => 'status', 'in' => ['sent']], actual: $actions['sign']['rowWhen']);
		$this->assertSame(expected: ['field' => 'status', 'in' => ['sent']], actual: $actions['decline']['rowWhen']);
		$this->assertArrayNotHasKey(key: 'rowWhen', array: $actions['viewDocument'], message: 'a signed contract stays readable');
	}//end testTheActionsFollowThePortalSigningContract()

	/**
	 * A signing request, as the controller builds it.
	 *
	 * @param mixed ...$args The request's named fields.
	 *
	 * @return EndpointQuoteSigningRequest
	 */
	private static function ask(mixed ...$args): EndpointQuoteSigningRequest {
		return new EndpointQuoteSigningRequest(...$args);
	}//end ask()
}//end class
