<?php

/**
 * Pipelinq QuoteSigningRequester.
 *
 * Sends a quote to the client to sign. Filinq owns signing (its providers,
 * its signer rails, the link it mails and the portal page where the client
 * signs); pipelinq decides who signs (the lead's recipient) and raises
 * filinq's DocumentSigningRequestedEvent for the quote's PDF. The outcome
 * comes back later as SigningConcludedEvent (QuoteSigningConcludedListener).
 *
 * Filinq is optional at runtime, so its classes are named by string. Without
 * filinq, or when filinq does not take the request, the answer says so and
 * the quote is left as it was.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Quote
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

namespace OCA\Pipelinq\Service\Quote;

use DateTimeImmutable;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCP\AppFramework\Http;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Raises filinq's signing request for a quote and records it on the quote.
 *
 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The request touches filinq, the files, the quote store and the recipient lookup by design.
 */
class QuoteSigningRequester {

	/**
	 * Filinq's request event.
	 *
	 * @var string
	 */
	public const REQUESTED_EVENT = 'OCA\\Filinq\\Event\\DocumentSigningRequestedEvent';

	/**
	 * Filinq's provenance envelope, which the request event carries.
	 *
	 * @var string
	 */
	public const PROVENANCE = 'OCA\\Filinq\\Event\\SigningProvenance';

	/**
	 * The schema slug filinq hands back on the conclusion.
	 *
	 * @var string
	 */
	public const SUBJECT_SCHEMA = 'salesQuote';

	/**
	 * The app config key naming the signature level; SES when unset or unknown.
	 *
	 * @var string
	 */
	public const LEVEL_KEY = 'signing.level';

	/**
	 * App config key: the portal page where a client without an account signs.
	 * Filinq puts it in the client's turn mail.
	 *
	 * @var string
	 */
	public const PORTAL_URL_KEY = 'signing.portalUrl';

	/**
	 * The levels filinq knows.
	 *
	 * @var list<string>
	 */
	public const LEVELS = ['SES', 'AES', 'QES'];

	/**
	 * The quote's signing status while the client has not answered.
	 *
	 * @var string
	 */
	public const STATUS_REQUESTED = 'requested';

	/**
	 * Constructor.
	 *
	 * @param QuoteSender          $sender     Says who the lead's quote goes to.
	 * @param QuoteSigningDocument $document   Finds and copies the quote's PDF.
	 * @param MainRegisterReader   $quotes     Writes the quote.
	 * @param IEventDispatcher     $dispatcher Raises filinq's event.
	 * @param IAppConfig           $appConfig  Holds the signature level, the portal page and the register.
	 * @param IL10N                $l10n       Translations for refusals.
	 * @param LoggerInterface      $logger     Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 */
	public function __construct(
		private readonly QuoteSender $sender,
		private readonly QuoteSigningDocument $document,
		private readonly MainRegisterReader $quotes,
		private readonly IEventDispatcher $dispatcher,
		private readonly IAppConfig $appConfig,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Whether filinq is there to take a signing request.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public static function filinqAvailable(): bool {
		return class_exists(self::REQUESTED_EVENT) === true && class_exists(self::PROVENANCE) === true;
	}//end filinqAvailable()

	/**
	 * Send the quote to the lead's recipient to sign.
	 *
	 * @param string               $leadId The lead.
	 * @param array<string, mixed> $lead   The lead, readable by the caller.
	 * @param array<string, mixed> $quote  The quote of that lead, with its id.
	 * @param string               $uid    The user who sends it.
	 *
	 * @return array{number: string, signingRequestId: string, signer: array{name: string, email: string}, level: string}
	 *
	 * @throws QuoteRefusedException When there is nobody to sign, no PDF, no filinq, or filinq did not take it.
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function request(string $leadId, array $lead, array $quote, string $uid): array {
		$this->requireFilinq();
		$recipient = $this->requireRecipient(lead: $lead);

		$quoteId = (string) ($quote['id'] ?? '');
		$number  = self::numberOf(quote: $quote);
		$pdf     = $this->requirePdf(
			pdf: $this->document->copyForSigning(quoteId: $quoteId, leadId: $leadId, number: $number, uid: $uid),
			number: $number
		);

		$signer    = self::signerOf(recipient: $recipient);
		$level     = $this->level();
		$requestId = $this->raise(
			quoteId: $quoteId,
			label: $this->l10n->t('Quote %s', [$number]),
			fileId: (string) $pdf->getId(),
			signer: $signer,
			level: $level
		);

		$this->saveRequested(quote: $quote, signing: ['requestId' => $requestId, 'signer' => $signer]);

		return ['number' => $number, 'signingRequestId' => $requestId, 'signer' => $signer, 'level' => $level];
	}//end request()

	/**
	 * Refuse when filinq is not there.
	 *
	 * @return void
	 *
	 * @throws QuoteRefusedException When filinq is not available.
	 */
	private function requireFilinq(): void {
		if (self::filinqAvailable() === false) {
			throw new QuoteRefusedException(
				message: $this->l10n->t('filinq is not available, so the quote cannot be sent for signing.'),
				status: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}
	}//end requireFilinq()

	/**
	 * The one who signs: the lead's contact, else its client.
	 *
	 * @param array<string, mixed> $lead The lead, readable by the caller.
	 *
	 * @return array<string, mixed> The recipient.
	 *
	 * @throws QuoteRefusedException When there is no address.
	 */
	private function requireRecipient(array $lead): array {
		$recipient = $this->sender->recipientFor(lead: $lead);
		if ($recipient === null) {
			throw new QuoteRefusedException(
				message: $this->l10n->t('Add an email address to the contact or the client of this lead, then send the quote for signing.'),
				status: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $recipient;
	}//end requireRecipient()

	/**
	 * Refuse when the quote has no PDF to sign.
	 *
	 * @param object|null $pdf    The copied PDF, or null.
	 * @param string      $number The quote number.
	 *
	 * @return object The PDF.
	 *
	 * @throws QuoteRefusedException When there is no PDF.
	 */
	private function requirePdf(?object $pdf, string $number): object {
		if ($pdf === null) {
			throw new QuoteRefusedException(
				message: $this->l10n->t('No PDF of quote %s is filed with the quote or its lead.', [$number]),
				status: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $pdf;
	}//end requirePdf()

	/**
	 * The signer entry: recipient name, else its email.
	 *
	 * @param array<string, mixed> $recipient The recipient.
	 *
	 * @return array{name: string, email: string} The signer.
	 */
	private static function signerOf(array $recipient): array {
		$name = trim((string) ($recipient['name'] ?? ''));
		if ($name === '') {
			$name = (string) $recipient['email'];
		}

		return ['name' => $name, 'email' => (string) $recipient['email']];
	}//end signerOf()

	/**
	 * Store the signing request on the quote.
	 *
	 * @param array<string, mixed> $quote   The quote, with its id.
	 * @param array<string, mixed> $signing The request id and signer.
	 *
	 * @return void
	 */
	private function saveRequested(array $quote, array $signing): void {
		$quoteId = (string) ($quote['id'] ?? '');

		$quote['signingRequestId']   = $signing['requestId'];
		$quote['signingRequestedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$quote['signingSigner']      = $signing['signer'];
		$quote['signingStatus']      = self::STATUS_REQUESTED;
		$this->quotes->save(schemaKey: self::SUBJECT_SCHEMA, data: $quote, id: $quoteId);
	}//end saveRequested()

	/**
	 * The signature level this instance asks for: `signing.level` when it holds SES, AES or QES, else SES.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function level(): string {
		$level = strtoupper(trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::LEVEL_KEY, 'SES')));
		if (in_array($level, self::LEVELS, true) === false) {
			return 'SES';
		}

		return $level;
	}//end level()

	/**
	 * The portal page where the client signs: `signing.portalUrl` when it is an absolute http(s) address, else ''.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public function portalUrl(): string {
		$url    = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::PORTAL_URL_KEY, ''));
		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
		if (in_array($scheme, ['http', 'https'], true) === false || (string) parse_url($url, PHP_URL_HOST) === '') {
			return '';
		}

		return $url;
	}//end portalUrl()

	/**
	 * Raise filinq's request and return the id of the request filinq made.
	 *
	 * @param string                             $quoteId The quote.
	 * @param string                             $label   A name for the document, shown to the signer.
	 * @param string                             $fileId  The PDF in the sender's Files.
	 * @param array{name: string, email: string} $signer  Who signs.
	 * @param string                             $level   The signature level.
	 *
	 * @return string The signing request id.
	 *
	 * @throws QuoteRefusedException When filinq did not take the request.
	 */
	private function raise(string $quoteId, string $label, string $fileId, array $signer, string $level): string {
		$event     = $this->dispatchRequest(request: compact('quoteId', 'label', 'fileId', 'signer', 'level'));
		$requestId = $this->handledRequestId(event: $event);
		if ($requestId === '') {
			$this->logger->warning('Pipelinq: filinq did not take the signing request for a quote', ['quote' => $quoteId, 'signingLevel' => $level]);
			throw new QuoteRefusedException(
				message: $this->l10n->t('filinq did not take the signing request.'),
				status: Http::STATUS_BAD_GATEWAY
			);
		}

		return $requestId;
	}//end raise()

	/**
	 * Build and dispatch filinq's signing-request event; null when it could not be raised.
	 *
	 * @param array{quoteId: string, label: string, fileId: string, signer: array{name: string, email: string}, level: string} $request The request.
	 *
	 * @return object|null The dispatched event.
	 */
	private function dispatchRequest(array $request): ?object {
		try {
			$event = self::instantiate(class: self::REQUESTED_EVENT, args: $this->eventArgs(request: $request));
			if ($event instanceof Event) {
				$this->dispatcher->dispatchTyped($event);
			}

			return $event;
		} catch (Throwable $e) {
			$context = ['quote' => $request['quoteId'], 'exception' => $e->getMessage()];
			$this->logger->warning('Pipelinq: the signing request for a quote could not be raised', $context);

			return null;
		}
	}//end dispatchRequest()

	/**
	 * The constructor arguments of filinq's signing-request event.
	 *
	 * @param array{quoteId: string, label: string, fileId: string, signer: array{name: string, email: string}, level: string} $request The request.
	 *
	 * @return array<string, mixed>
	 */
	private function eventArgs(array $request): array {
		return [
			'provenance' => $this->provenanceOf(quoteId: $request['quoteId']),
			'subjectLabel' => $request['label'],
			'documentReference' => $request['fileId'],
			'signers' => [$this->signerEntry(signer: $request['signer'])],
			'signatureLevel' => $request['level'],
		];
	}//end eventArgs()

	/**
	 * Filinq's provenance record for a quote.
	 *
	 * @param string $quoteId The quote.
	 *
	 * @return object
	 */
	private function provenanceOf(string $quoteId): object {
		return self::instantiate(
			class: self::PROVENANCE,
			args: [
				'sourceApp' => AppIdentity::APP_ID,
				'subjectRegister' => $this->registerResolver->resolve(),
				'subjectSchema' => self::SUBJECT_SCHEMA,
				'subjectId' => $quoteId,
				'externalReference' => $quoteId,
				'correlationId' => bin2hex(random_bytes(16)),
			]
		);
	}//end provenanceOf()

	/**
	 * The signing request id filinq set on a handled event, or an empty string.
	 *
	 * @param object|null $event The dispatched event.
	 *
	 * @return string
	 */
	private function handledRequestId(object|null $event): string {
		if ($event === null || method_exists($event, 'isHandled') === false || method_exists($event, 'getSigningRequestId') === false) {
			return '';
		}

		if ($event->isHandled() === false) {
			return '';
		}

		return (string) $event->getSigningRequestId();
	}//end handledRequestId()

	/**
	 * The signer as filinq takes it, with the portal page when one is configured.
	 *
	 * @param array{name: string, email: string} $signer Who signs.
	 *
	 * @return array<string, string>
	 */
	private function signerEntry(array $signer): array {
		$entry  = ['displayName' => $signer['name'], 'email' => $signer['email']];
		$portal = $this->portalUrl();
		if ($portal !== '') {
			$entry['portalUrl'] = $portal;
		}

		return $entry;
	}//end signerEntry()

	/**
	 * Make one of filinq's classes, named by string because filinq is optional.
	 *
	 * @param string               $class The class name.
	 * @param array<string, mixed> $args  The constructor's named arguments.
	 *
	 * @return object
	 */
	private static function instantiate(string $class, array $args): object {
		return new $class(...$args);
	}//end instantiate()

	/**
	 * The quote's number, or its title without one.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/customer-portal/spec.md#requirement-a-client-signs-a-document-from-a-link
	 */
	public static function numberOf(array $quote): string {
		$number = trim((string) ($quote['number'] ?? ''));
		if ($number === '') {
			$number = trim((string) ($quote['title'] ?? ''));
		}

		return $number;
	}//end numberOf()
}//end class
