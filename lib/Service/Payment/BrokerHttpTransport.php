<?php

/**
 * Pipelinq BrokerHttpTransport.
 *
 * Routes a payment adapter's outbound call through OpenRegister's credential broker
 * instead of making it directly.
 *
 * The PSP API keys used to live here: encrypted at rest with ICrypto, decrypted into
 * memory by PosPaymentService, handed to the adapter, and pasted into an `Authorization`
 * header by the adapter itself. Encryption at rest is worth having, but it is not
 * custody — Pipelinq could read the key, so Pipelinq was the trust boundary. A bug in
 * any adapter, or an exception that stringified the wrong array, exposes a key that can
 * move money.
 *
 * With this transport the adapter never sees the key. It builds the request it wants
 * (method, URL, body) exactly as before; this class hands {method, path, body} plus a
 * credential UUID to the broker, and the broker checks the owner, the allowed-app grant
 * and the immutable allow-rules, then injects the secret server-side.
 *
 * Two consequences worth stating out loud:
 *
 *   - The URL is reduced to a PATH. The host comes from the broker's host-lock, which is
 *     the point: an adapter that can name the host can name a different one. A rewritten
 *     base URL cannot exfiltrate the key, because the key is never on this side.
 *   - Any caller-supplied auth header is DROPPED. The broker discards them anyway, but
 *     dropping them here means a stale `Authorization: Bearer ` line can never look like
 *     it is doing something.
 *
 * `webhookSecret` deliberately does NOT come through here. It verifies an HMAC on an
 * INBOUND webhook — a local verify operation, not an outbound request header — so a
 * constrained HTTP proxy cannot carry it. It stays app-held until the broker grows a
 * sign/verify capability.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Payment
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Payment;

use OCA\Pipelinq\Service\BrokerCallSender;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * HTTP transport that delegates the whole call — and the secret — to the broker.
 *
 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
 */
class BrokerHttpTransport implements HttpTransport {
	/**
	 * OpenRegister's credential broker. Resolved lazily so Pipelinq still boots on an
	 * instance without OpenRegister.
	 *
	 * @var string
	 */
	public const BROKER_CLASS = 'OCA\\OpenRegister\\Service\\Credential\\CredentialBrokerService';

	/**
	 * The broker `appId` Pipelinq identifies itself with. Must match the credential's
	 * `allowedApps` grant or the broker refuses the call.
	 *
	 * @var string
	 */
	public const APP_ID = 'pipelinq';

	/**
	 * Headers the broker owns. Whatever an adapter puts here is dropped: the broker
	 * injects the real value from the vault and discards caller-supplied ones.
	 *
	 * @var array<int, string>
	 */
	private const BROKER_OWNED_HEADERS = [
		'authorization',
		'x-api-key',
		'apikey',
	];

	/**
	 * Constructor.
	 *
	 * @param string $credentialId Broker credential UUID. A reference, not a
	 *                             secret — this process cannot read the key
	 *                             behind it.
	 * @param LoggerInterface $logger The logger.
	 * @param ContainerInterface $container The container the broker is resolved
	 *                                      from. Handed in by the DI-built
	 *                                      caller rather than reached for
	 *                                      globally, so a test can decide what
	 *                                      the broker is and nothing autowires
	 *                                      outside a booted server.
	 * @param string|null $actingUserId Credential owner. Needed on background/webhook
	 *                                  paths, where there is no session for the
	 *                                  broker's ownership guard to read.
	 */
	public function __construct(
		private string $credentialId,
		private LoggerInterface $logger,
		private ContainerInterface $container,
		private ?string $actingUserId = null,
	) {
	}//end __construct()

	/**
	 * Whether OpenRegister's credential broker is installed.
	 *
	 * @return bool True when the broker class can be resolved.
	 *
	 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
	 */
	public static function isAvailable(): bool {
		return class_exists(self::BROKER_CLASS) === true;
	}//end isAvailable()

	/**
	 * Execute the request through the broker.
	 *
	 * @param string $method The HTTP method.
	 * @param string $url The full URL the adapter wants to call. Only
	 *                    its path + query survive; the host is the
	 *                    broker's host-lock.
	 * @param array<string, string> $headers Request headers, minus the ones the broker owns.
	 * @param string|null $body Optional raw request body.
	 *
	 * @return array{status: int, body: array<string, mixed>, raw: string}
	 *
	 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
	 */
	#[Override]
	public function request(string $method, string $url, array $headers = [], ?string $body = null): array {
		if ($this->brokerUsable() === false) {
			return self::NO_RESPONSE;
		}

		return $this->sent(call: ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body]);
	}//end request()

	/**
	 * Send one call through the broker; a failure is logged and answers no response.
	 *
	 * @param array{method: string, url: string, headers: array<string, string>, body: string|null} $call The call.
	 *
	 * @return array{status: int, body: array<string, mixed>, raw: string}
	 */
	private function sent(array $call): array {
		try {
			$response = (new BrokerCallSender())->send(
				broker: $this->container->get(self::BROKER_CLASS),
				call: $this->brokerCall(call: $call)
			);
		} catch (Throwable $e) {
			$this->logFailedCall(method: $call['method'], url: $call['url']);
			return self::NO_RESPONSE;
		}

		return $this->toReply(response: $response);
	}//end sent()

	/**
	 * The broker call for one adapter call: the credential, the path and the headers the broker does not own.
	 *
	 * @param array{method: string, url: string, headers: array<string, string>, body: string|null} $call The call.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/pos-psp-keys-via-broker/tasks.md#task-1-brokerhttptransport
	 */
	private function brokerCall(array $call): array {
		return [
			'credentialId' => $this->credentialId,
			'appId'        => self::APP_ID,
			'actingUserId' => $this->actingUserId,
			'method'       => $call['method'],
			'path'         => $this->toPath(url: $call['url']),
			'headers'      => $this->stripBrokerOwnedHeaders(headers: $call['headers']),
			'body'         => $call['body'],
		];
	}//end brokerCall()

	/**
	 * Log a failed broker call.
	 *
	 * The broker never puts the secret in its exception messages, and neither do we:
	 * only the method and path are logged, never the body (which can carry card/customer
	 * data) and never the credential.
	 *
	 * @param string $method The HTTP method.
	 * @param string $url    The full URL the adapter wanted to call.
	 *
	 * @return void
	 */
	private function logFailedCall(string $method, string $url): void {
		$this->logger->warning(
			'Pipelinq POS payment: broker call failed',
			[
				'method' => $method,
				'path' => $this->toPath(url: $url),
			]
		);
	}//end logFailedCall()

	/**
	 * Whether the broker is installed and a credential is configured (each refusal is logged).
	 *
	 * Fails closed. There is no direct-cURL fallback here on purpose: falling back would
	 * mean falling back to an app-held key, which no longer exists.
	 *
	 * @return bool True when the call may go to the broker.
	 */
	private function brokerUsable(): bool {
		if (self::isAvailable() === false) {
			$this->logger->error(
				'Pipelinq POS payment: the OpenRegister credential broker is not available; refusing to call the PSP.'
			);
			return false;
		}

		if ($this->credentialId === '') {
			$this->logger->error('Pipelinq POS payment: no broker credential configured for this provider.');
			return false;
		}

		return true;
	}//end brokerUsable()

	/**
	 * The transport reply of a broker response: its status, decoded JSON body and raw body.
	 *
	 * @param array<string, mixed> $response The broker response.
	 *
	 * @return array{status: int, body: array<string, mixed>, raw: string}
	 */
	private function toReply(array $response): array {
		$raw = (string)($response['body'] ?? '');
		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			$decoded = [];
		}

		return [
			'status' => (int)($response['status'] ?? 0),
			'body' => $decoded,
			'raw' => $raw,
		];
	}//end toReply()

	/**
	 * Reduce a full URL to the path + query the broker expects.
	 *
	 * The broker prepends its own host-locked base URL, so anything we send before the
	 * path is discarded — passing the whole URL would silently produce a doubled host.
	 *
	 * @param string $url The full URL.
	 *
	 * @return string The path, with the query string when present.
	 */
	private function toPath(string $url): string {
		$path = (string)(parse_url($url, PHP_URL_PATH) ?? '');
		if ($path === '') {
			$path = '/';
		}

		$query = parse_url($url, PHP_URL_QUERY);
		if (is_string($query) === true && $query !== '') {
			$path .= '?' . $query;
		}

		return $path;
	}//end toPath()

	/**
	 * Drop the headers the broker owns.
	 *
	 * @param array<string, string> $headers The adapter's headers.
	 *
	 * @return array<string, string> The headers with any auth header removed.
	 */
	private function stripBrokerOwnedHeaders(array $headers): array {
		$out = [];
		foreach ($headers as $name => $value) {
			if (in_array(strtolower((string)$name), self::BROKER_OWNED_HEADERS, true) === true) {
				continue;
			}

			$out[$name] = $value;
		}

		return $out;
	}//end stripBrokerOwnedHeaders()
}//end class
