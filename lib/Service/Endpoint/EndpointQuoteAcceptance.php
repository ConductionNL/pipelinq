<?php

/**
 * A client accepts their own quote in the customer portal.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Endpoint;

use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Portal\PortalQuotes;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Writes a client's acceptance of a sent quote (board zuidwaard/PtQuoteAccept):
 * the name they typed as a signature, the moment, and the statements they
 * ticked in the words they read; then moves the quote along its lifecycle's
 * `accept` transition.
 *
 * THE OWNER IS CHECKED HERE, AGAIN. Portaliq proved the quote is the
 * client's through the `myQuotes` scope before it forwarded, and signs the
 * client's reference into the assertion; this service reads the quote
 * unscoped (a portal request has no Nextcloud user) and refuses any quote
 * whose `client` is not that reference. The write and the transition run as
 * the system for this one quote only.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
 */
final class EndpointQuoteAcceptance {

	/**
	 * The schema key of a quote.
	 *
	 * @var string
	 */
	private const QUOTE = 'salesQuote';

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader $quotes Reads and writes the quote, unscoped.
	 * @param TransitionEngine   $engine Runs the quote's lifecycle transition.
	 * @param ITimeFactory       $time   The clock.
	 */
	public function __construct(
		private readonly MainRegisterReader $quotes,
		private readonly TransitionEngine $engine,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Accept the client's own sent quote.
	 *
	 * @param string             $clientRef The client reference signed into the assertion.
	 * @param string             $quoteId   The quote.
	 * @param string             $name      The name typed as a signature.
	 * @param array<int, string> $ticked    The statement fields ticked.
	 *
	 * @return array{status: string, id?: string, acceptedAt?: string}
	 *         `accepted`, `not_found` (not the client's quote), `not_open` (not sent) or `incomplete`.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-accepts-their-own-quote-in-the-portal
	 */
	public function accept(string $clientRef, string $quoteId, string $name, array $ticked): array {
		$quote = $this->clientsQuote(clientRef: $clientRef, quoteId: $quoteId);
		if ($quote === null) {
			return ['status' => 'not_found'];
		}

		if ((string)($quote['status'] ?? '') !== 'sent') {
			return ['status' => 'not_open'];
		}

		if (trim($name) === '' || array_diff(array_keys(PortalQuotes::STATEMENTS), $ticked) !== []) {
			return ['status' => 'incomplete'];
		}

		$acceptedAt = $this->time->getDateTime()->format(DATE_ATOM);
		$quote['acceptedAt'] = $acceptedAt;
		$quote['acceptedName'] = mb_substr(trim($name), 0, 255);
		// The statements in the words the client read on the form.
		$quote['acceptedStatements'] = array_values(PortalQuotes::STATEMENTS);
		$this->quotes->save(schemaKey: self::QUOTE, data: $quote, id: $quoteId);
		$this->engine->transitionAsSystem(objectId: $quoteId, action: 'accept', app: 'pipelinq');

		return ['status' => 'accepted', 'id' => $quoteId, 'acceptedAt' => $acceptedAt];
	}//end accept()

	/**
	 * The quote, when it belongs to the calling client.
	 *
	 * @param string $clientRef The caller's client (portal claim).
	 * @param string $quoteId   The quote's id.
	 *
	 * @return array<string, mixed>|null The quote, or null when it is not found or not the client's.
	 */
	private function clientsQuote(string $clientRef, string $quoteId): ?array {
		$quote = $this->quotes->find(schemaKey: self::QUOTE, id: $quoteId);
		if ($quote === null || $clientRef === '' || (string)($quote['client'] ?? '') !== $clientRef) {
			return null;
		}

		return $quote;
	}//end clientsQuote()
}//end class
