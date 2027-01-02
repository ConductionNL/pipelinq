<?php

/**
 * Pipelinq ConnectorSourceTransport.
 *
 * Sends a rendered mail through an OpenConnector source — the path every
 * bulk-provider `mailTransport` (Amazon SES, Brevo, Mailjet, SendGrid,
 * Mailgun, Postmark) uses. Generalises the request body over
 * `PROVIDER_BODY_BUILDERS` instead of one hardcoded shape; Pipelinq never
 * imports a provider SDK or reads a provider credential (ADR-064/067/091) —
 * `CallService::call()` does the HTTP call against the source OpenConnector
 * resolves, credentials included.
 *
 * The `sendgrid` builder reproduces the exact request body Pipelinq sent
 * before this change (`to`, `subject`, `bodyHtml`, `bodyText`, `senderName`,
 * `senderEmail`, `replyTo`) so existing SendGrid sends are byte-for-byte
 * unchanged. The five other builders shape a body closer to each provider's
 * own bulk-send API, since there is no pre-existing behaviour to preserve
 * for them.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing\Transport
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-provider-transport-never-carries-a-credential
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing\Transport;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Service\ConnectorSourceRegister;
use OCA\Pipelinq\Support\FleetAppServices;
use OCA\Pipelinq\Service\Support\CastSerialisedToArray;
use OCA\Pipelinq\Util\ContainerObjectServiceLookup;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ConnectorSourceTransport: sends through an OpenConnector source.
 *
 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-provider-transport-never-carries-a-credential
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Six provider request-body
 *  builders (SES, Brevo, Mailjet, SendGrid, Mailgun, Postmark), each a short,
 *  independently simple mapping; splitting would only scatter one cohesive
 *  "shape a request for this provider" concern across several files.
 */
final class ConnectorSourceTransport implements TransportInterface {
	use CastSerialisedToArray;
	use ContainerObjectServiceLookup;

	/**
	 * OpenConnector's Source schema slug.
	 *
	 * The register slug that used to sit beside this one said `openconnector`
	 * and claimed to be "frozen even where the app id has moved". It was not:
	 * Integriq renames the register row per instance, so that slug is asked for
	 * at call time through {@see ConnectorSourceRegister}. Schema slugs were not
	 * renamed, so this one stays a literal.
	 */
	private const OPENCONNECTOR_SOURCE_SCHEMA_SLUG = 'source';

	/**
	 * Recognised provider names. Anything else (including the legacy
	 * unset/empty case) falls back to the `sendgrid` shape, preserving
	 * pre-existing behaviour for a `mailTransport` created before the
	 * `provider` field existed.
	 *
	 * @var string[]
	 */
	private const KNOWN_PROVIDERS = ['ses', 'brevo', 'mailjet', 'sendgrid', 'mailgun', 'postmark'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (OpenRegister/OpenConnector resolution).
	 * @param LoggerInterface $logger The logger.
	 * @param ConnectorSourceRegister $connectorRegister Which slug the source register answers to here.
	 * @param string $connectorSourceId OpenConnector source UUID or slug.
	 * @param string $provider The bulk provider name (one of {@see KNOWN_PROVIDERS}), or empty for legacy transports.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ConnectorSourceRegister $connectorRegister,
		private readonly string $connectorSourceId,
		private readonly string $provider,
	) {
	}//end __construct()

	/**
	 * Send through the resolved OpenConnector source.
	 *
	 * @param RenderedMail $mail The rendered mail to send.
	 *
	 * @return SendResult The outcome.
	 *
	 * @spec openspec/changes/marketing-mail-transports/specs/marketing-mail-transports/spec.md#requirement-a-provider-transport-never-carries-a-credential
	 */
	#[Override]
	public function send(RenderedMail $mail): SendResult {
		if ($this->connectorSourceId === '') {
			$this->logger->warning('ConnectorSourceTransport.send: no connectorSourceId', ['deliveryId' => $mail->deliveryId]);
			return new SendResult(accepted: false, error: 'no-connector-source');
		}

		// Two different failures, kept apart in the result. `connector-register-absent`
		// means Integriq's Source register is not on this instance under any slug it
		// has answered to, which is an operator's provisioning problem;
		// `connector-source-not-found` means the register IS here and this source id
		// is not in it, which is a configuration problem on the transport row. Before
		// this branch existed the first case read as the second, because a read
		// against a slug nothing answers to returns no source.
		$registerSlug = $this->connectorRegister->slugOrNull(operation: 'ConnectorSourceTransport.send', sourceId: $this->connectorSourceId);
		if ($registerSlug === null) {
			return new SendResult(accepted: false, error: 'connector-register-absent');
		}

		return $this->sendToSource(mail: $mail, registerSlug: $registerSlug);
	}//end send()

	/**
	 * Resolve the source and call service, then send the mail through them.
	 *
	 * @param RenderedMail $mail         The rendered mail to send.
	 * @param string       $registerSlug The slug this instance's Source register answers to.
	 *
	 * @return SendResult The outcome.
	 */
	private function sendToSource(RenderedMail $mail, string $registerSlug): SendResult {
		$source = $this->resolveSource(registerSlug: $registerSlug);
		if ($source === null) {
			return new SendResult(accepted: false, error: 'connector-source-not-found');
		}

		$callService = $this->resolveCallService();
		if ($callService === null) {
			return new SendResult(accepted: false, error: 'call-service-unavailable');
		}

		$body = $this->buildRequestBody(mail: $mail);
		return $this->callSource(call: static fn (): mixed => $callService->call(source: $source, endpoint: '', method: 'POST', config: ['json' => $body]));
	}//end sendToSource()

	/**
	 * POST the request body to the source, logging a failed call.
	 *
	 * @param callable(): mixed $call OpenConnector's call of the source with the request body.
	 *
	 * @return SendResult The outcome.
	 */
	private function callSource(callable $call): SendResult {
		try {
			$callLog = $call();
		} catch (Throwable $e) {
			$this->logger->warning(
				'ConnectorSourceTransport.send: connector call failed',
				['connectorSourceId' => $this->connectorSourceId, 'exception' => $e->getMessage()]
			);
			return new SendResult(accepted: false, error: 'connector-call-failed');
		}

		return $this->callResult(callLog: $callLog);
	}//end callSource()

	/**
	 * Read the outcome off the call log: accepted on a 2xx status, with the provider's id.
	 *
	 * @param mixed $callLog The call log the call service returned.
	 *
	 * @return SendResult The outcome.
	 */
	private function callResult(mixed $callLog): SendResult {
		$callLogData = $this->toArray(value: $callLog);
		$statusCode = (int)($callLogData['statusCode'] ?? 0);
		if ($statusCode < 200 || $statusCode >= 300) {
			$this->logger->warning(
				'ConnectorSourceTransport.send: connector source responded with a non-2xx status',
				['connectorSourceId' => $this->connectorSourceId, 'statusCode' => $statusCode]
			);
			return new SendResult(accepted: false, error: 'non-2xx-response');
		}

		$providerId = $this->extractProviderId(
			result: $this->decodeCallLogResponseBody(callLogData: $callLogData),
		);
		return new SendResult(accepted: true, providerId: $providerId);
	}//end callResult()

	/**
	 * Resolve the OpenConnector Source object addressed by `connectorSourceId`.
	 *
	 * @param string $registerSlug The slug this instance's Source register answers
	 *                             to, already resolved by the caller.
	 *
	 * @return array<string, mixed>|object|null The resolved Source entity, or
	 *                                           null when unavailable/not found.
	 */
	private function resolveSource(string $registerSlug): array|object|null {
		$objectService = $this->resolveObjectService();
		if ($objectService === null) {
			return null;
		}

		return $this->findSource(objectService: $objectService, registerSlug: $registerSlug);
	}//end resolveSource()

	/**
	 * Look the source up, logging a failed lookup.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $registerSlug  The slug the Source register answers to.
	 *
	 * @return array<string, mixed>|object|null The source, or null when unavailable/not found.
	 */
	private function findSource(object $objectService, string $registerSlug): array|object|null {
		try {
			$source = $objectService->find(
				id: $this->connectorSourceId,
				options: new ObjectFindOptions(register: $registerSlug, schema: self::OPENCONNECTOR_SOURCE_SCHEMA_SLUG)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'ConnectorSourceTransport.resolveSource: lookup failed',
				['connectorSourceId' => $this->connectorSourceId, 'exception' => $e->getMessage()]
			);
			return null;
		}

		return $this->usableSource(source: $source);
	}//end findSource()

	/**
	 * The source when it is an array or object, otherwise null with a not-found warning.
	 *
	 * @param mixed $source The found source.
	 *
	 * @return array<string, mixed>|object|null
	 */
	private function usableSource(mixed $source): array|object|null {
		if ($source === null || (is_array($source) === false && is_object($source) === false)) {
			$this->logger->warning(
				'ConnectorSourceTransport.resolveSource: connector source not found',
				['connectorSourceId' => $this->connectorSourceId]
			);
			return null;
		}

		return $source;
	}//end usableSource()

	/**
	 * Build the outbound JSON body for the configured provider.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed> The request body.
	 */
	private function buildRequestBody(RenderedMail $mail): array {
		$provider = $this->provider;
		if (in_array($provider, self::KNOWN_PROVIDERS, true) === false) {
			$provider = 'sendgrid';
		}

		return match ($provider) {
			'ses' => $this->buildSesBody(mail: $mail),
			'brevo' => $this->buildBrevoBody(mail: $mail),
			'mailjet' => $this->buildMailjetBody(mail: $mail),
			'mailgun' => $this->buildMailgunBody(mail: $mail),
			'postmark' => $this->buildPostmarkBody(mail: $mail),
			default => $this->buildSendGridBody(mail: $mail),
		};
	}//end buildRequestBody()

	/**
	 * The pre-existing generic body shape, unchanged, kept for `sendgrid`
	 * and any transport whose `provider` is unset (legacy compatibility).
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildSendGridBody(RenderedMail $mail): array {
		return [
			'to' => $mail->toEmail,
			'subject' => $mail->subject,
			'bodyHtml' => $mail->html,
			'bodyText' => $mail->text,
			'senderName' => $mail->fromName,
			'senderEmail' => $mail->fromEmail,
			'replyTo' => $mail->replyTo,
		];
	}//end buildSendGridBody()

	/**
	 * Amazon SES v2 `SendEmail`-shaped body.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildSesBody(RenderedMail $mail): array {
		return [
			'FromEmailAddress' => $this->formatAddress(email: $mail->fromEmail, name: $mail->fromName),
			'Destination' => ['ToAddresses' => [$mail->toEmail]],
			'ReplyToAddresses' => $this->nonEmptyList(value: $mail->replyTo),
			'Content' => [
				'Simple' => [
					'Subject' => ['Data' => $mail->subject],
					'Body' => [
						'Html' => ['Data' => $mail->html],
						'Text' => ['Data' => $mail->text],
					],
				],
			],
		];
	}//end buildSesBody()

	/**
	 * Brevo (Sendinblue) transactional-email-API-shaped body.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildBrevoBody(RenderedMail $mail): array {
		$body = [
			'sender' => ['name' => $mail->fromName, 'email' => $mail->fromEmail],
			'to' => [['email' => $mail->toEmail]],
			'subject' => $mail->subject,
			'htmlContent' => $mail->html,
			'textContent' => $mail->text,
		];
		if ($mail->replyTo !== '') {
			$body['replyTo'] = ['email' => $mail->replyTo];
		}

		return $body;
	}//end buildBrevoBody()

	/**
	 * Mailjet Send API v3.1-shaped body.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildMailjetBody(RenderedMail $mail): array {
		$message = [
			'From' => ['Email' => $mail->fromEmail, 'Name' => $mail->fromName],
			'To' => [['Email' => $mail->toEmail]],
			'Subject' => $mail->subject,
			'HTMLPart' => $mail->html,
			'TextPart' => $mail->text,
		];
		if ($mail->replyTo !== '') {
			$message['ReplyTo'] = ['Email' => $mail->replyTo];
		}

		return ['Messages' => [$message]];
	}//end buildMailjetBody()

	/**
	 * Mailgun `messages` endpoint-shaped (form-style) body.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildMailgunBody(RenderedMail $mail): array {
		$body = [
			'from' => $this->formatAddress(email: $mail->fromEmail, name: $mail->fromName),
			'to' => $mail->toEmail,
			'subject' => $mail->subject,
			'html' => $mail->html,
			'text' => $mail->text,
		];
		if ($mail->replyTo !== '') {
			$body['h:Reply-To'] = $mail->replyTo;
		}

		return $body;
	}//end buildMailgunBody()

	/**
	 * Postmark `email` endpoint-shaped body.
	 *
	 * @param RenderedMail $mail The rendered mail.
	 *
	 * @return array<string, mixed>
	 */
	private function buildPostmarkBody(RenderedMail $mail): array {
		$body = [
			'From' => $this->formatAddress(email: $mail->fromEmail, name: $mail->fromName),
			'To' => $mail->toEmail,
			'Subject' => $mail->subject,
			'HtmlBody' => $mail->html,
			'TextBody' => $mail->text,
		];
		if ($mail->replyTo !== '') {
			$body['ReplyTo'] = $mail->replyTo;
		}

		return $body;
	}//end buildPostmarkBody()

	/**
	 * Format an RFC 5322 `"Name" <email>` address, or bare email when no name.
	 *
	 * @param string $email The address.
	 * @param string $name The display name (may be empty).
	 *
	 * @return string
	 */
	private function formatAddress(string $email, string $name): string {
		if ($name === '') {
			return $email;
		}

		return sprintf('"%s" <%s>', str_replace('"', '', $name), $email);
	}//end formatAddress()

	/**
	 * Wrap a possibly-empty string into a single-element list, or an empty list.
	 *
	 * @param string $value The value.
	 *
	 * @return string[]
	 */
	private function nonEmptyList(string $value): array {
		if ($value === '') {
			return [];
		}

		return [$value];
	}//end nonEmptyList()

	/**
	 * Resolve OpenRegister's `ObjectService` from the DI container.
	 *
	 * @return object|null
	 */
	private function resolveObjectService(): ?object {
		return $this->objectServiceOrNull(failure: 'ConnectorSourceTransport.resolveObjectService: unavailable', errorKey: 'exception');
	}//end resolveObjectService()

	/**
	 * Resolve OpenConnector's `CallService` from the DI container.
	 *
	 * @return object|null
	 */
	private function resolveCallService(): ?object {
		// Asked for by CANONICAL app name, never by a literal FQCN. The
		// connector app renamed its PSR-4 root from `OCA\OpenConnector` to
		// `OCA\Integriq` with no compatibility alias, and both roots are in
		// the field. Naming one of them meant the lookup threw on half the
		// fleet, straight into a catch that reads as "the optional app is not
		// installed" — every campaign send through a connector source went
		// dark with one log line and no error.
		$callService = FleetAppServices::getService(
			container: $this->container,
			canonical: 'integriq',
			relative: 'Service\CallService'
		);
		if ($callService === null) {
			$this->logger->error('ConnectorSourceTransport.resolveCallService: unavailable');
			return null;
		}

		if (method_exists($callService, 'call') === false) {
			$this->logger->error('ConnectorSourceTransport.resolveCallService: CallService lacks call()');
			return null;
		}

		return $callService;
	}//end resolveCallService()

	/**
	 * Decode a CallLog's `response.body` for provider-id extraction.
	 *
	 * @param array<string, mixed> $callLogData CallLog payload.
	 *
	 * @return mixed Decoded JSON body, or null when it cannot be decoded.
	 */
	private function decodeCallLogResponseBody(array $callLogData): mixed {
		$response = ($callLogData['response'] ?? null);
		if (is_array($response) === false) {
			return null;
		}

		$body = ($response['body'] ?? null);
		if (is_string($body) === false || $body === '') {
			return null;
		}

		if ((string)($response['encoding'] ?? 'UTF-8') !== 'UTF-8') {
			return null;
		}

		return self::jsonArray(body: $body);
	}//end decodeCallLogResponseBody()

	/**
	 * A JSON body decoded to an array.
	 *
	 * @param string $body The JSON text.
	 *
	 * @return array<mixed>|null The array, or null when it is not valid JSON or not an array.
	 */
	private static function jsonArray(string $body): ?array {
		$decoded = json_decode($body, true);
		if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) === true) {
			return $decoded;
		}

		return null;
	}//end jsonArray()

	/**
	 * Extract a provider message id from a decoded connector response body.
	 *
	 * @param mixed $result Decoded response body.
	 *
	 * @return string|null
	 */
	private function extractProviderId(mixed $result): ?string {
		if (is_string($result) === true && $result !== '') {
			return $result;
		}

		return $this->firstFilled(fields: $this->resultFields(result: $result), keys: ['providerId', 'messageId', 'id', 'MessageID']);
	}//end extractProviderId()

	/**
	 * The first of the keys whose field is a non-empty scalar, as a string.
	 *
	 * @param array<array-key, mixed> $fields The decoded result fields.
	 * @param list<string>            $keys   The keys to try, in order.
	 *
	 * @return string|null The value, or null when no key holds one.
	 */
	private function firstFilled(array $fields, array $keys): ?string {
		foreach ($keys as $key) {
			$value = $fields[$key] ?? null;
			if (is_scalar($value) === true && (string)$value !== '') {
				return (string)$value;
			}
		}

		return null;
	}//end firstFilled()

	/**
	 * The fields of a decoded connector result: an array as is, an object's public properties, else none.
	 *
	 * @param mixed $result Decoded response body.
	 *
	 * @return array<array-key, mixed>
	 */
	private function resultFields(mixed $result): array {
		if (is_array($result) === true) {
			return $result;
		}

		if (is_object($result) === true) {
			return get_object_vars($result);
		}

		return [];
	}//end resultFields()
}//end class
