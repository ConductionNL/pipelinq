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

namespace OCA\Pipelinq\Service\Portal;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The portal's signing contract on a quote (board conduction/PtContractSign,
 * portaliq docs/operations/signing-a-document.md): `sign` with the consent the
 * client ticked, `decline` with a reason, `viewDocument` for the PDF to read.
 *
 * The signed quote is the contract (lane contract-flow, Ruben 23 Dec 2026):
 * signing moves the quote along its `accept` transition, which makes the
 * salesContract. The owner is checked here again, as in PortalQuoteAcceptance:
 * the quote is read unscoped and refused unless its `client` is the client
 * the verified assertion names.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
 */
final class PortalQuoteSigning {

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
	 */
	public function __construct(
		private readonly MainRegisterReader $quotes,
		private readonly TransitionEngine $engine,
		private readonly QuoteSigningDocument $document,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Sign the client's own sent quote: the consent ticked, the signer from the assertion.
	 *
	 * @param string $clientRef The client the assertion names.
	 * @param string $quoteId   The quote.
	 * @param string $subject   The portal subject who signs (the assertion's `sub`).
	 * @param bool   $consent   Whether the client ticked that they read and sign it.
	 *
	 * @return array<string, string> `status` signed, not_found, not_open or incomplete.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function sign(string $clientRef, string $quoteId, string $subject, bool $consent): array {
		$quote   = $this->ownQuote(clientRef: $clientRef, quoteId: $quoteId);
		$refusal = self::refusal(quote: $quote);
		if ($refusal !== null || $quote === null) {
			return ['status' => ($refusal ?? 'not_found')];
		}

		if ($consent === false) {
			return ['status' => 'incomplete'];
		}

		$signedAt = $this->time->getDateTime()->format(DATE_ATOM);
		$signer   = mb_substr(trim($subject), 0, 255);

		$quote['signingStatus'] = 'signed';
		$quote['signedAt']      = $signedAt;
		$quote['signedBy']      = $signer;
		$quote['acceptedAt']    = $signedAt;
		// The one statement the client ticked, in the words on the dialog.
		$quote['acceptedStatements'] = [PortalQuotes::SIGN_STATEMENT];

		$this->quotes->save(schemaKey: self::QUOTE, data: $quote, id: $quoteId);
		$this->engine->transitionAsSystem(objectId: $quoteId, action: 'accept', app: 'pipelinq');

		return ['status' => 'signed', 'id' => $quoteId, 'signedAt' => $signedAt];
	}//end sign()

	/**
	 * Decline the client's own sent quote, with the reason they gave.
	 *
	 * @param string $clientRef The client the assertion names.
	 * @param string $quoteId   The quote.
	 * @param string $reason    Why the client declines.
	 *
	 * @return array<string, string> `status` declined, not_found, not_open or incomplete.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function decline(string $clientRef, string $quoteId, string $reason): array {
		$quote   = $this->ownQuote(clientRef: $clientRef, quoteId: $quoteId);
		$refusal = self::refusal(quote: $quote);
		if ($refusal !== null || $quote === null) {
			return ['status' => ($refusal ?? 'not_found')];
		}

		$reason = trim($reason);
		if ($reason === '') {
			return ['status' => 'incomplete'];
		}

		$declinedAt = $this->time->getDateTime()->format(DATE_ATOM);

		$quote['signingStatus'] = 'declined';
		$quote['declinedAt']    = $declinedAt;
		$quote['declineReason'] = mb_substr($reason, 0, self::REASON_LENGTH);

		$this->quotes->save(schemaKey: self::QUOTE, data: $quote, id: $quoteId);
		$this->engine->transitionAsSystem(objectId: $quoteId, action: 'reject', app: 'pipelinq');

		return ['status' => 'declined', 'id' => $quoteId, 'declinedAt' => $declinedAt];
	}//end decline()

	/**
	 * The client's own quote as a document to read: the quote's PDF.
	 *
	 * Any quote of the client may be read, signed or not: the dialog shows it
	 * before signing, and a signed contract stays readable.
	 *
	 * @param string $clientRef The client the assertion names.
	 * @param string $quoteId   The quote.
	 *
	 * @return array<string, string> `status` shown (with documentName, mimeType,
	 *                               contentBase64), not_found or no_document.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-signs-or-declines-their-own-quote-in-the-portal
	 */
	public function document(string $clientRef, string $quoteId): array {
		$quote = $this->ownQuote(clientRef: $clientRef, quoteId: $quoteId);
		if ($quote === null) {
			return ['status' => 'not_found'];
		}

		$pdf = $this->document->quotePdf(
			quoteId: $quoteId,
			leadId: (string)($quote['lead'] ?? ''),
			number: (string)($quote['number'] ?? '')
		);
		if ($pdf === null) {
			return ['status' => 'no_document'];
		}

		return [
			'status' => 'shown',
			'documentName' => $pdf->getName(),
			'mimeType' => 'application/pdf',
			'contentBase64' => base64_encode($pdf->getContent()),
		];
	}//end document()

	/**
	 * Why a quote cannot be signed or declined now, or null when it can.
	 *
	 * @param array<string, mixed>|null $quote The client's own quote, or null.
	 *
	 * @return string|null not_found, not_open, or null.
	 */
	private static function refusal(?array $quote): ?string {
		if ($quote === null) {
			return 'not_found';
		}

		if ((string)($quote['status'] ?? '') !== 'sent') {
			return 'not_open';
		}

		return null;
	}//end refusal()

	/**
	 * The quote when its `client` is the client the assertion names, else null.
	 *
	 * @param string $clientRef The client the assertion names.
	 * @param string $quoteId   The quote.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ownQuote(string $clientRef, string $quoteId): ?array {
		if ($clientRef === '' || $quoteId === '') {
			return null;
		}

		$quote = $this->quotes->find(schemaKey: self::QUOTE, id: $quoteId);
		if ($quote === null || (string)($quote['client'] ?? '') !== $clientRef) {
			return null;
		}

		return $quote;
	}//end ownQuote()
}//end class
