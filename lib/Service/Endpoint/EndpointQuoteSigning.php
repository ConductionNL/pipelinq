<?php

/**
 * A client signs, declines or reads their own quote in the customer portal.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Portal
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

namespace OCA\Pipelinq\Service\Endpoint;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The portal's signing contract on a quote (board conduction/PtContractSign,
 * portaliq docs/operations/signing-a-document.md): `sign` with the consent the
 * client ticked, `decline` with a reason, `viewDocument` for the PDF to read.
 *
 * The signed quote is the contract (lane contract-flow, Ruben 23 Dec 2026):
 * signing moves the quote along its `accept` transition, which makes the
 * salesContract. The owner is checked here again, as in EndpointQuoteAcceptance:
 * the quote is read unscoped and refused unless its `client` is the client
 * the verified assertion names.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */
final class EndpointQuoteSigning {

	/**
	 * The quote schema key.
	 *
	 * @var string
	 */
	private const QUOTE = 'salesQuote';

	/**
	 * The longest decline reason kept.
	 *
	 * @var int
	 */
	private const REASON_LENGTH = 2000;

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader   $quotes   Reads and writes quotes.
	 * @param TransitionEngine     $engine   Moves the quote along its lifecycle.
	 * @param QuoteSigningDocument $document Finds the quote's PDF.
	 * @param ITimeFactory         $time     The clock.
	 * @param LoggerInterface      $logger   Logs a failed read or store.
	 */
	public function __construct(
		private readonly MainRegisterReader $quotes,
		private readonly TransitionEngine $engine,
		private readonly QuoteSigningDocument $document,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Sign the client's own sent quote: the consent ticked, the signer from the assertion.
	 *
	 * @param EndpointQuoteSigningRequest $request The client, the quote, the signer and the consent.
	 *
	 * @return array<string, string> `status` signed, not_found, not_open, incomplete or unavailable.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function sign(EndpointQuoteSigningRequest $request): array {
		return $this->guarded(act: fn (): array => $this->signNow(request: $request));
	}//end sign()

	/**
	 * Decline the client's own sent quote, with the reason they gave.
	 *
	 * @param EndpointQuoteSigningRequest $request The client, the quote and the reason.
	 *
	 * @return array<string, string> `status` declined, not_found, not_open, incomplete or unavailable.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function decline(EndpointQuoteSigningRequest $request): array {
		return $this->guarded(act: fn (): array => $this->declineNow(request: $request));
	}//end decline()

	/**
	 * The client's own quote as its PDF to read, signed or not.
	 *
	 * @param EndpointQuoteSigningRequest $request The client and the quote.
	 *
	 * @return array<string, string> `status` shown (with documentName, mimeType,
	 *                               contentBase64), not_found, no_document or unavailable.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function document(EndpointQuoteSigningRequest $request): array {
		return $this->guarded(act: fn (): array => $this->show(request: $request));
	}//end document()

	/**
	 * Run an act on the quote store; a failure is logged and answers `unavailable`, its reason kept out of the answer.
	 *
	 * @param callable(): array<string, string> $act The act.
	 *
	 * @return array<string, string> The act's result, or status unavailable.
	 */
	private function guarded(callable $act): array {
		try {
			return $act();
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: portal quote signing not saved', ['reason' => $e->getMessage()]);
			return ['status' => 'unavailable'];
		}
	}//end guarded()

	/**
	 * Sign the client's own sent quote: the consent ticked, the signer from the assertion.
	 *
	 * @param EndpointQuoteSigningRequest $request The client, the quote, the signer and the consent.
	 *
	 * @return array<string, string> `status` signed, not_found, not_open or incomplete.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	private function signNow(EndpointQuoteSigningRequest $request): array {
		$quote = $this->openQuote(request: $request);
		if (is_string($quote) === true) {
			return ['status' => $quote];
		}

		if ($request->consent === false) {
			return ['status' => 'incomplete'];
		}

		$quote = $this->signed(quote: $quote, subject: $request->subject);
		$this->quotes->save(schemaKey: self::QUOTE, data: $quote, id: $request->quoteId);
		$this->engine->transitionAsSystem(objectId: $request->quoteId, action: 'accept', app: 'pipelinq');

		return ['status' => 'signed', 'id' => $request->quoteId, 'signedAt' => $quote['signedAt']];
	}//end signNow()

	/**
	 * Decline the client's own sent quote, with the reason they gave.
	 *
	 * @param EndpointQuoteSigningRequest $request The client, the quote and the reason.
	 *
	 * @return array<string, string> `status` declined, not_found, not_open or incomplete.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	private function declineNow(EndpointQuoteSigningRequest $request): array {
		$quote = $this->openQuote(request: $request);
		if (is_string($quote) === true) {
			return ['status' => $quote];
		}

		$reason = trim($request->reason);
		if ($reason === '') {
			return ['status' => 'incomplete'];
		}

		$quote = $this->declined(quote: $quote, reason: $reason);
		$this->quotes->save(schemaKey: self::QUOTE, data: $quote, id: $request->quoteId);
		$this->engine->transitionAsSystem(objectId: $request->quoteId, action: 'reject', app: 'pipelinq');

		return ['status' => 'declined', 'id' => $request->quoteId, 'declinedAt' => $quote['declinedAt']];
	}//end declineNow()

	/**
	 * The client's own quote as a document to read: the quote's PDF.
	 *
	 * Any quote of the client may be read, signed or not: the dialog shows it
	 * before signing, and a signed contract stays readable.
	 *
	 * @param EndpointQuoteSigningRequest $request The client and the quote.
	 *
	 * @return array<string, string> `status` shown (with documentName, mimeType,
	 *                               contentBase64), not_found or no_document.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	private function show(EndpointQuoteSigningRequest $request): array {
		$quote = $this->ownQuote(request: $request);
		if ($quote === null) {
			return ['status' => 'not_found'];
		}

		$pdf = $this->document->quotePdf(quoteId: $request->quoteId, quote: $quote);
		if ($pdf === null) {
			return ['status' => 'no_document'];
		}

		return self::shown(pdf: $pdf);
	}//end show()

	/**
	 * The quote signed now; the one statement the client ticked, in the dialog's words.
	 *
	 * @param array<string, mixed> $quote   The client's own sent quote.
	 * @param string               $subject Who signed it.
	 *
	 * @return array<string, mixed> The signed quote.
	 */
	private function signed(array $quote, string $subject): array {
		$signedAt = $this->now();

		$quote['signingStatus']      = 'signed';
		$quote['signedAt']           = $signedAt;
		$quote['signedBy']           = mb_substr(trim($subject), 0, 255);
		$quote['acceptedAt']         = $signedAt;
		$quote['acceptedStatements'] = [PortalQuotes::SIGN_STATEMENT];

		return $quote;
	}//end signed()

	/**
	 * The quote declined now, with the client's reason (capped).
	 *
	 * @param array<string, mixed> $quote  The client's own sent quote.
	 * @param string               $reason Why the client declines, trimmed and not empty.
	 *
	 * @return array<string, mixed> The declined quote.
	 */
	private function declined(array $quote, string $reason): array {
		$quote['signingStatus'] = 'declined';
		$quote['declinedAt']    = $this->now();
		$quote['declineReason'] = mb_substr($reason, 0, self::REASON_LENGTH);

		return $quote;
	}//end declined()

	/**
	 * The answer that shows the quote's PDF.
	 *
	 * @param File $pdf The quote's PDF.
	 *
	 * @return array<string, string> status shown, documentName, mimeType and contentBase64.
	 */
	private static function shown(File $pdf): array {
		return [
			'status' => 'shown',
			'documentName' => $pdf->getName(),
			'mimeType' => 'application/pdf',
			'contentBase64' => base64_encode($pdf->getContent()),
		];
	}//end shown()

	/**
	 * The current moment, as stored on the quote.
	 *
	 * @return string An ATOM timestamp.
	 */
	private function now(): string {
		return $this->time->getDateTime()->format(DATE_ATOM);
	}//end now()

	/**
	 * The client's own quote when it can be signed or declined now, else the refusal.
	 *
	 * @param EndpointQuoteSigningRequest $request The client and the quote.
	 *
	 * @return array<string, mixed>|string The quote, or not_found / not_open.
	 */
	private function openQuote(EndpointQuoteSigningRequest $request): array|string {
		$quote = $this->ownQuote(request: $request);
		if ($quote === null) {
			return 'not_found';
		}

		if ((string)($quote['status'] ?? '') !== 'sent') {
			return 'not_open';
		}

		return $quote;
	}//end openQuote()

	/**
	 * The quote when its `client` is the client the assertion names, else null.
	 *
	 * @param EndpointQuoteSigningRequest $request The client and the quote.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ownQuote(EndpointQuoteSigningRequest $request): ?array {
		if ($request->clientRef === '' || $request->quoteId === '') {
			return null;
		}

		$quote = $this->quotes->find(schemaKey: self::QUOTE, id: $request->quoteId);
		if ($quote === null || (string)($quote['client'] ?? '') !== $request->clientRef) {
			return null;
		}

		return $quote;
	}//end ownQuote()
}//end class
