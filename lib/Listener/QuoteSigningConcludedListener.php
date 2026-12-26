<?php

/**
 * Pipelinq QuoteSigningConcludedListener.
 *
 * Hears filinq's SigningConcludedEvent for a quote pipelinq sent for signing
 * (QuoteSigningRequester) and writes the outcome on the quote: when the
 * client signed, who and when, and the signed copy is stored with the quote;
 * otherwise the status filinq reported (declined, expired, cancelled).
 *
 * The event is named by string: without filinq this listener never runs.
 *
 * @category Listener
 * @package  OCA\Pipelinq\Listener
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

namespace OCA\Pipelinq\Listener;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Quote\QuoteSigningDocument;
use OCA\Pipelinq\Service\Quote\QuoteSigningRequester;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records filinq's signing outcome on the quote it was for.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 */
class QuoteSigningConcludedListener implements IEventListener {

	/**
	 * Filinq's conclusion event.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\\Filinq\\Event\\SigningConcludedEvent';

	/**
	 * The outcomes filinq reports.
	 *
	 * @var list<string>
	 */
	public const OUTCOMES = ['signed', 'declined', 'expired', 'cancelled'];

	/**
	 * The getters of filinq's conclusion this listener reads.
	 *
	 * @var array<int, string>
	 */
	private const GETTERS = [
		'getSourceApp',
		'getSubjectSchema',
		'getSubjectId',
		'getSigningRequestId',
		'getStatus',
		'getSignedAt',
		'getSignedDocumentRef',
	];

	/**
	 * Constructor.
	 *
	 * @param MainRegisterReader   $quotes    Reads and writes the quote, unscoped (the client signs without a Nextcloud user).
	 * @param QuoteSigningDocument $document  Stores the signed copy with the quote.
	 * @param IAppConfig           $appConfig Holds the register.
	 * @param LoggerInterface      $logger    Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly MainRegisterReader $quotes,
		private readonly QuoteSigningDocument $document,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Handle filinq's conclusion when it is for one of pipelinq's quotes.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	#[Override]
	public function handle(Event $event): void {
		if (self::isConclusion(event: $event) === false) {
			return;
		}

		$fields = self::fieldsOf(event: $event);
		if ($fields['getSourceApp'] !== AppIdentity::APP_ID || $fields['getSubjectSchema'] !== QuoteSigningRequester::SUBJECT_SCHEMA) {
			return;
		}

		$this->recordLogged(fields: $fields);
	}//end handle()

	/**
	 * Each getter's value on the conclusion, as a string ('' for none).
	 *
	 * @param Event $event filinq's conclusion (isConclusion holds).
	 *
	 * @return array<string, string> The values by getter.
	 */
	private static function fieldsOf(Event $event): array {
		$fields = [];
		foreach (self::GETTERS as $method) {
			$fields[$method] = (string) (call_user_func([$event, $method]) ?? '');
		}

		return $fields;
	}//end fieldsOf()

	/**
	 * Record the conclusion on the quote; a failure is logged, never thrown into filinq's dispatch.
	 *
	 * @param array<string, string> $fields The conclusion's values by getter.
	 *
	 * @return void
	 */
	private function recordLogged(array $fields): void {
		try {
			$this->record(
				quoteId: $fields['getSubjectId'],
				requestId: $fields['getSigningRequestId'],
				status: $fields['getStatus'],
				signedAt: $fields['getSignedAt'],
				signedDocumentRef: $fields['getSignedDocumentRef']
			);
		} catch (Throwable $e) {
			$context = ['quote' => $fields['getSubjectId'], 'exception' => $e->getMessage()];
			$this->logger->error('Pipelinq: a signing outcome could not be recorded on the quote', $context);
		}
	}//end recordLogged()

	/**
	 * Whether the event is filinq's conclusion, with the getters this listener reads.
	 *
	 * The class is named by string: without filinq no event is ever one.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 */
	private static function isConclusion(Event $event): bool {
		if (in_array(self::EVENT, array_merge([$event::class], array_values(class_parents($event))), true) === false) {
			return false;
		}

		foreach (self::GETTERS as $method) {
			if (method_exists($event, $method) === false) {
				return false;
			}
		}

		return true;
	}//end isConclusion()

	/**
	 * Write the outcome on the quote that waits for exactly this request.
	 *
	 * @param string      $quoteId           The quote.
	 * @param string      $requestId         filinq's signing request id.
	 * @param string      $status            signed, declined, expired or cancelled.
	 * @param string|null $signedAt          When the client signed.
	 * @param string|null $signedDocumentRef The signed copy, a Nextcloud file id.
	 *
	 * @return bool Whether a quote took the outcome.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function record(string $quoteId, string $requestId, string $status, ?string $signedAt, ?string $signedDocumentRef): bool {
		if ($this->isRecordable(quoteId: $quoteId, requestId: $requestId, status: $status) === false) {
			return false;
		}

		$quote = $this->waitingQuote(quoteId: $quoteId, requestId: $requestId);
		if ($quote === null) {
			return false;
		}

		$quote['signingStatus'] = $status;
		if ($status === 'signed') {
			$quote = $this->stampSigned(
				quote: $quote,
				outcome: ['quoteId' => $quoteId, 'signedAt' => $signedAt, 'documentRef' => (string) $signedDocumentRef]
			);
		}

		$this->quotes->save(schemaKey: QuoteSigningRequester::SUBJECT_SCHEMA, data: $quote, id: $quoteId);

		return true;
	}//end record()

	/**
	 * Whether an outcome names a quote and a request and carries a known status.
	 *
	 * @param string $quoteId   The quote.
	 * @param string $requestId filinq's signing request.
	 * @param string $status    The outcome status.
	 *
	 * @return bool True when the outcome can be recorded.
	 */
	private function isRecordable(string $quoteId, string $requestId, string $status): bool {
		return $quoteId !== '' && $requestId !== '' && in_array($status, self::OUTCOMES, true) === true;
	}//end isRecordable()

	/**
	 * The quote that waits on this signing request; null (logged) when none does.
	 *
	 * @param string $quoteId   The quote.
	 * @param string $requestId filinq's signing request.
	 *
	 * @return array<string, mixed>|null
	 */
	private function waitingQuote(string $quoteId, string $requestId): ?array {
		$quote = $this->quotes->find(schemaKey: QuoteSigningRequester::SUBJECT_SCHEMA, id: $quoteId);
		if ($quote !== null && (string) ($quote['signingRequestId'] ?? '') === $requestId) {
			return $quote;
		}

		$this->logger->info(
			'Pipelinq: a signing outcome for a request no quote waits on was ignored',
			['quote' => $quoteId, 'signingRequest' => $requestId]
		);

		return null;
	}//end waitingQuote()

	/**
	 * A signed quote with its moment, its signer and, when filinq sent one, the signed document.
	 *
	 * @param array<string, mixed>                                            $quote   The quote.
	 * @param array{quoteId: string, signedAt: ?string, documentRef: string} $outcome The quote's id, filinq's signedAt and signed-document reference.
	 *
	 * @return array<string, mixed>
	 */
	private function stampSigned(array $quote, array $outcome): array {
		$quote['signedAt'] = self::moment(value: $outcome['signedAt']);
		$quote['signedBy'] = (string) ($quote['signingSigner']['name'] ?? ($quote['signingSigner']['email'] ?? ''));
		if ($outcome['documentRef'] === '') {
			return $quote;
		}

		$register = $this->registerResolver->resolve();
		$stored   = $this->document->storeSigned(quoteId: $outcome['quoteId'], registerId: $register, fileRef: $outcome['documentRef']);
		if ($stored !== '') {
			$quote['signedDocument'] = $stored;
		}

		return $quote;
	}//end stampSigned()

	/**
	 * The signing moment as an ATOM date-time; now when filinq gave none or an unreadable one.
	 *
	 * @param string|null $value filinq's signedAt.
	 *
	 * @return string
	 */
	private static function moment(?string $value): string {
		$value = trim((string) $value);
		if ($value !== '') {
			try {
				return (new DateTimeImmutable($value))->format(DATE_ATOM);
			} catch (Throwable $e) {
				// An unreadable moment falls through to now.
				unset($e);
			}
		}

		return (new DateTimeImmutable())->format(DATE_ATOM);
	}//end moment()
}//end class
