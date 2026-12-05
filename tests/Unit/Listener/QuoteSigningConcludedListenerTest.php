<?php

/**
 * Unit tests for QuoteSigningConcludedListener.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Listener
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
 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

require_once __DIR__ . '/../Fixtures/FilinqSigningStubs.php';

use OCA\Filinq\Event\SigningConcludedEvent;
use OCA\Filinq\Event\SigningProvenance;
use OCA\Pipelinq\Listener\QuoteSigningConcludedListener;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Filinq's outcome lands on the quote that waits for exactly that request.
 */
class QuoteSigningConcludedListenerTest extends TestCase {

	/**
	 * The quote store.
	 *
	 * @var MainRegisterReader&MockObject
	 */
	private MainRegisterReader $quotes;

	/**
	 * Stores the signed copy.
	 *
	 * @var QuoteSigningDocument&MockObject
	 */
	private QuoteSigningDocument $document;

	/**
	 * What was saved.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->quotes   = $this->createMock(originalClassName: MainRegisterReader::class);
		$this->document = $this->createMock(originalClassName: QuoteSigningDocument::class);
		$this->quotes->method('find')->willReturnCallback(
			static fn (string $schemaKey, string $id): ?array => match ($id) {
				'q-1' => [
					'number' => 'OFF-2026-0141',
					'status' => 'sent',
					'signingRequestId' => 'sr-1',
					'signingStatus' => 'requested',
					'signingSigner' => ['name' => 'Ahmed Yilmaz', 'email' => 'ahmed@example.nl'],
				],
				default => null,
			}
		);
		$this->quotes->method('save')->willReturnCallback(
			function (string $schemaKey, array $data, ?string $id = null): array {
				$this->saved[] = $data;
				return $data;
			}
		);
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return QuoteSigningConcludedListener
	 */
	private function listener(): QuoteSigningConcludedListener {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('pipelinq');

		return new QuoteSigningConcludedListener(
			quotes: $this->quotes,
			document: $this->document,
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end listener()

	/**
	 * A conclusion as filinq raises it.
	 *
	 * @param string $status    The outcome.
	 * @param string $requestId The request.
	 * @param string $app       The source app.
	 * @param string $schema    The subject schema.
	 *
	 * @return SigningConcludedEvent
	 */
	private static function conclusion(string $status, string $requestId = 'sr-1', string $app = 'pipelinq', string $schema = 'salesQuote'): SigningConcludedEvent {
		return new SigningConcludedEvent(
			signingRequestId: $requestId,
			status: $status,
			signedDocumentRef: '77',
			signers: ['signer-1'],
			signedAt: '2026-12-05T13:10:00+00:00',
			provenance: new SigningProvenance(sourceApp: $app, subjectRegister: 'pipelinq', subjectSchema: $schema, subjectId: 'q-1')
		);
	}//end conclusion()

	/**
	 * A signature marks the quote signed with the signer and the time, and stores the signed copy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/specify-capability-rows/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function testASignatureMarksTheQuoteSigned(): void {
		$this->document->expects($this->once())->method('storeSigned')
			->with('q-1', 'pipelinq', '77')
			->willReturn('Offerte OFF-2026-0141 (ondertekend).pdf');

		$this->listener()->handle(event: self::conclusion(status: 'signed'));

		$this->assertCount(expectedCount: 1, haystack: $this->saved);
		$this->assertSame(expected: 'signed', actual: $this->saved[0]['signingStatus']);
		$this->assertSame(expected: 'Ahmed Yilmaz', actual: $this->saved[0]['signedBy']);
		$this->assertSame(expected: '2026-12-05T13:10:00+00:00', actual: $this->saved[0]['signedAt']);
		$this->assertSame(expected: 'Offerte OFF-2026-0141 (ondertekend).pdf', actual: $this->saved[0]['signedDocument']);
	}//end testASignatureMarksTheQuoteSigned()

	/**
	 * A refusal records the outcome only: no signer, no time, no copy.
	 *
	 * @return void
	 */
	public function testADeclineRecordsTheOutcomeOnly(): void {
		$this->document->expects($this->never())->method('storeSigned');

		$this->listener()->handle(event: self::conclusion(status: 'declined'));

		$this->assertSame(expected: 'declined', actual: $this->saved[0]['signingStatus']);
		$this->assertArrayNotHasKey(key: 'signedAt', array: $this->saved[0]);
		$this->assertArrayNotHasKey(key: 'signedBy', array: $this->saved[0]);
	}//end testADeclineRecordsTheOutcomeOnly()

	/**
	 * Another app's conclusion, another schema's, another request's or an unknown event changes nothing.
	 *
	 * @return void
	 */
	public function testOtherConclusionsAreIgnored(): void {
		$listener = $this->listener();
		$listener->handle(event: self::conclusion(status: 'signed', app: 'dossiq'));
		$listener->handle(event: self::conclusion(status: 'signed', schema: 'lead'));
		$listener->handle(event: self::conclusion(status: 'signed', requestId: 'sr-old'));
		$listener->handle(event: new Event());

		$this->assertSame(expected: [], actual: $this->saved);
		$this->assertFalse(condition: $listener->record(quoteId: 'q-1', requestId: 'sr-1', status: 'pending', signedAt: null, signedDocumentRef: null));
		$this->assertFalse(condition: $listener->record(quoteId: 'q-missing', requestId: 'sr-1', status: 'signed', signedAt: null, signedDocumentRef: null));
	}//end testOtherConclusionsAreIgnored()
}//end class
