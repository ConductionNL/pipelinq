<?php

/**
 * Unit tests for QuoteSigningRequester.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

require_once __DIR__ . '/../../Fixtures/FilinqSigningStubs.php';

use OCA\Filinq\Event\DocumentSigningRequestedEvent;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Quote\QuoteRefusedException;
use OCA\Pipelinq\Service\Quote\QuoteSender;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCA\Pipelinq\Service\Quote\QuoteSigningRequester;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\IAppConfig;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A quote goes to the lead's recipient to sign through filinq, and the quote records the request.
 */
class QuoteSigningRequesterTest extends TestCase {

	/**
	 * The recipient lookup.
	 *
	 * @var QuoteSender&MockObject
	 */
	private QuoteSender $sender;

	/**
	 * The PDF finder.
	 *
	 * @var QuoteSigningDocument&MockObject
	 */
	private QuoteSigningDocument $document;

	/**
	 * The quote store.
	 *
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $quotes;

	/**
	 * The events raised.
	 *
	 * @var list<object>
	 */
	private array $raised = [];

	/**
	 * Whether filinq takes the request.
	 *
	 * @var boolean
	 */
	private bool $takes = true;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->sender   = $this->createMock(originalClassName: QuoteSender::class);
		$this->document = $this->createMock(originalClassName: QuoteSigningDocument::class);
		$this->quotes   = $this->createMock(originalClassName: MainRegisterReader::class);
	}//end setUp()

	/**
	 * The requester under test, with a dispatcher that plays filinq.
	 *
	 * @param string $level  The configured signature level.
	 * @param string $portal The configured portal page.
	 *
	 * @return QuoteSigningRequester
	 */
	private function requester(string $level = '', string $portal = ''): QuoteSigningRequester {
		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->raised[] = $event;
				if ($this->takes === true && $event instanceof DocumentSigningRequestedEvent) {
					$event->setSigningRequestId('sr-1');
					$event->setHandled(true);
				}
			}
		);

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'register' => 'pipelinq',
				'signing.level' => $level,
				'signing.portalUrl' => $portal,
				default => $default,
			}
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new QuoteSigningRequester(
			sender: $this->sender,
			document: $this->document,
			quotes: $this->quotes,
			dispatcher: $dispatcher,
			appConfig: $config,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			registerResolver: new RegisterResolverService(appConfig: $config),
		);
	}//end requester()

	/**
	 * A PDF copy in the sender's Files with the given id.
	 *
	 * @param integer $id The file id.
	 *
	 * @return File
	 */
	private function pdf(int $id): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn($id);

		return $file;
	}//end pdf()

	/**
	 * The quote's PDF goes to filinq for the lead's recipient, and the quote records the request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testTheQuoteGoesToTheRecipientToSign(): void {
		$this->sender->method('recipientFor')->willReturn(['email' => 'ahmed@example.nl', 'name' => 'Ahmed Yilmaz', 'source' => 'client']);
		$this->document->expects($this->once())->method('copyForSigning')
			->with('q-1', 'lead-1', 'OFF-2026-0141', 'joost')
			->willReturn($this->pdf(id: 42));
		$this->quotes->expects($this->once())->method('save')
			->with(
				'salesQuote',
				$this->callback(
					static fn (array $quote): bool => $quote['signingRequestId'] === 'sr-1'
						&& $quote['signingStatus'] === 'requested'
						&& $quote['signingSigner'] === ['name' => 'Ahmed Yilmaz', 'email' => 'ahmed@example.nl']
						&& ($quote['signingRequestedAt'] ?? '') !== ''
				),
				'q-1'
			)
			->willReturn([]);

		$answer = $this->requester()->request(leadId: 'lead-1', lead: ['id' => 'lead-1'], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141', 'status' => 'sent'], uid: 'joost');

		$this->assertSame(expected: ['number' => 'OFF-2026-0141', 'signingRequestId' => 'sr-1', 'signer' => ['name' => 'Ahmed Yilmaz', 'email' => 'ahmed@example.nl'], 'level' => 'SES'], actual: $answer);
		$this->assertCount(expectedCount: 1, haystack: $this->raised);
		$event = $this->raised[0];
		$this->assertSame(expected: 'pipelinq', actual: $event->provenance->sourceApp);
		$this->assertSame(expected: 'pipelinq', actual: $event->provenance->subjectRegister);
		$this->assertSame(expected: 'salesQuote', actual: $event->provenance->subjectSchema);
		$this->assertSame(expected: 'q-1', actual: $event->provenance->subjectId);
		$this->assertSame(expected: '42', actual: $event->documentReference);
		$this->assertSame(expected: 'Quote OFF-2026-0141', actual: $event->subjectLabel);
		$this->assertSame(expected: [['displayName' => 'Ahmed Yilmaz', 'email' => 'ahmed@example.nl']], actual: $event->signers);
	}//end testTheQuoteGoesToTheRecipientToSign()

	/**
	 * Without a recipient or a PDF the request is refused with 422 and nothing is raised or written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testNoRecipientOrNoPdfIsRefused(): void {
		$this->sender->method('recipientFor')->willReturnOnConsecutiveCalls(null, ['email' => 'ahmed@example.nl', 'name' => '', 'source' => 'client']);
		$this->document->method('copyForSigning')->willReturn(null);
		$this->quotes->expects($this->never())->method('save');

		foreach (['Add an email address', 'No PDF of quote OFF-2026-0141'] as $expected) {
			try {
				$this->requester()->request(leadId: 'lead-1', lead: [], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141'], uid: 'joost');
				$this->fail('Expected a refusal');
			} catch (QuoteRefusedException $e) {
				$this->assertSame(expected: 422, actual: $e->getStatus());
				$this->assertStringStartsWith(prefix: $expected, string: $e->getMessage());
			}
		}

		$this->assertSame(expected: [], actual: $this->raised);
	}//end testNoRecipientOrNoPdfIsRefused()

	/**
	 * When filinq does not take the request the answer is 502 and the quote is left as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testANotTakenRequestIsRefused(): void {
		$this->takes = false;
		$this->sender->method('recipientFor')->willReturn(['email' => 'ahmed@example.nl', 'name' => 'Ahmed', 'source' => 'client']);
		$this->document->method('copyForSigning')->willReturn($this->pdf(id: 42));
		$this->quotes->expects($this->never())->method('save');

		try {
			$this->requester()->request(leadId: 'lead-1', lead: [], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141'], uid: 'joost');
			$this->fail('Expected a refusal');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
		}
	}//end testANotTakenRequestIsRefused()

	/**
	 * The level is the configured SES, AES or QES, else SES.
	 *
	 * @return void
	 */
	public function testTheLevel(): void {
		$this->assertSame(expected: 'SES', actual: $this->requester()->level());
		$this->assertSame(expected: 'AES', actual: $this->requester(level: 'aes')->level());
		$this->assertSame(expected: 'QES', actual: $this->requester(level: 'QES')->level());
		$this->assertSame(expected: 'SES', actual: $this->requester(level: 'AdES')->level());
	}//end testTheLevel()

	/**
	 * A configured portal page goes with the client to filinq, so their turn mail names it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testTheConfiguredPortalPageGoesWithTheSigner(): void {
		$this->sender->method('recipientFor')->willReturn(['email' => 'ahmed@example.nl', 'name' => 'Ahmed Yilmaz', 'source' => 'client']);
		$this->document->method('copyForSigning')->willReturn($this->pdf(id: 42));
		$this->quotes->method('save')->willReturn([]);

		$requester = $this->requester(portal: ' https://portaal.example.nl/klant/ondertekenen ');
		$requester->request(leadId: 'lead-1', lead: [], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141'], uid: 'joost');

		$this->assertSame(
			expected: [['displayName' => 'Ahmed Yilmaz', 'email' => 'ahmed@example.nl', 'portalUrl' => 'https://portaal.example.nl/klant/ondertekenen']],
			actual: $this->raised[0]->signers
		);
	}//end testTheConfiguredPortalPageGoesWithTheSigner()

	/**
	 * Only an absolute http(s) portal page is used.
	 *
	 * @return void
	 */
	public function testThePortalUrl(): void {
		$this->assertSame(expected: '', actual: $this->requester()->portalUrl());
		$this->assertSame(expected: 'http://localhost:8080/portal', actual: $this->requester(portal: 'http://localhost:8080/portal')->portalUrl());
		$this->assertSame(expected: '', actual: $this->requester(portal: '/portal/sign')->portalUrl());
		$this->assertSame(expected: '', actual: $this->requester(portal: 'javascript:alert(1)')->portalUrl());
	}//end testThePortalUrl()
	/**
	 * A recipient without a name signs under their email address.
	 *
	 * @return void
	 */
	public function testANamelessRecipientSignsUnderTheirEmail(): void {
		$this->sender->method('recipientFor')->willReturn(['email' => 'ahmed@example.nl', 'name' => '  ', 'source' => 'client']);
		$this->document->method('copyForSigning')->willReturn($this->pdf(id: 42));
		$this->quotes->method('save')->willReturn([]);

		$answer = $this->requester()->request(leadId: 'lead-1', lead: [], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141'], uid: 'joost');

		$this->assertSame(expected: ['name' => 'ahmed@example.nl', 'email' => 'ahmed@example.nl'], actual: $answer['signer']);
		$this->assertSame(expected: [['displayName' => 'ahmed@example.nl', 'email' => 'ahmed@example.nl']], actual: $this->raised[0]->signers);
	}//end testANamelessRecipientSignsUnderTheirEmail()

	/**
	 * A dispatcher that throws is logged and the request is refused as not taken.
	 *
	 * @return void
	 */
	public function testAFailingDispatchIsLoggedAndRefused(): void {
		$this->sender->method('recipientFor')->willReturn(['email' => 'ahmed@example.nl', 'name' => 'Ahmed', 'source' => 'client']);
		$this->document->method('copyForSigning')->willReturn($this->pdf(id: 42));
		$this->quotes->expects($this->never())->method('save');

		$dispatcher = $this->createMock(originalClassName: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new \RuntimeException('listener crashed'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$warnings = [];
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$requester = new QuoteSigningRequester(
			sender: $this->sender,
			document: $this->document,
			quotes: $this->quotes,
			dispatcher: $dispatcher,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			l10n: $l10n,
			logger: $logger,
			registerResolver: new RegisterResolverService(appConfig: $this->createMock(originalClassName: IAppConfig::class)),
		);

		try {
			$requester->request(leadId: 'lead-1', lead: [], quote: ['id' => 'q-1', 'number' => 'OFF-2026-0141'], uid: 'joost');
			$this->fail('Expected a refusal');
		} catch (QuoteRefusedException $e) {
			$this->assertSame(expected: 502, actual: $e->getStatus());
		}

		$this->assertSame(
			expected: ['Pipelinq: the signing request for a quote could not be raised', ['quote' => 'q-1', 'exception' => 'listener crashed']],
			actual: $warnings[0]
		);
	}//end testAFailingDispatchIsLoggedAndRefused()
}//end class
