<?php

/**
 * Pipelinq PosPaymentService.
 *
 * Orchestrates POS payment operations across the four provider adapters
 * (Mollie / CCV / Adyen / Stripe): credential storage with encryption-at-
 * rest via ICrypto, payment initiation/capture/refund routing, webhook
 * validation + settlement updates, idempotency keyed on the provider's
 * event id, and CloudEvent emission to Shillinq on settle/refund. The
 * service is the single trust boundary — adapter implementations only see
 * decrypted secrets in-memory during a single API call.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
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
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\PosPaymentServiceInterface;
use OCA\Pipelinq\Service\Payment\AbstractPaymentAdapter;
use OCA\Pipelinq\Service\Payment\AdyenAdapter;
use OCA\Pipelinq\Service\Payment\BrokerHttpTransport;
use OCA\Pipelinq\Service\Payment\CcvAdapter;
use OCA\Pipelinq\Service\Payment\MollieAdapter;
use OCA\Pipelinq\Service\Payment\PaymentProviderInterface;
use OCA\Pipelinq\Service\Payment\PaymentRefund;
use OCA\Pipelinq\Service\Payment\PaymentStart;
use OCA\Pipelinq\Service\Payment\PaymentWebhook;
use OCA\Pipelinq\Service\Payment\PosTransactionStore;
use OCA\Pipelinq\Service\Payment\SettlementUpdate;
use OCA\Pipelinq\Service\Payment\StripeAdapter;
use OCA\Pipelinq\Util\NullablePayloadToArray;
use OCA\Pipelinq\Service\Support\RandomUuid;
use OCA\Pipelinq\Util\ResolvesRegister;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Security\ICrypto;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POS payment orchestration service.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the collaborators a
 *  payment orchestrator legitimately needs: 4 adapter classes, OR container
 *  for ObjectService + WebhookService, ICrypto, IAppConfig, IGroupManager,
 *  logger. Splitting them would scatter one transactional concern.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class aggregates the
 *  whole POS payment lifecycle (config CRUD + adapter resolve + initiate +
 *  capture + refund + webhook validate + settlement + idempotency + 2 event
 *  emitters) as many small, single-purpose methods. The cohesion is
 *  intentional.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     The public surface mirrors
 *  REQ-PAY-001 through REQ-PAY-011 — one method per requirement.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Same single-responsibility
 *  scope as ExcessiveClassComplexity above — many short, focused methods.
 * @SuppressWarnings(PHPMD.TooManyMethods)           34 small single-purpose
 *  methods (CRUD + adapters + webhook + events + accessors); splitting would
 *  scatter one transactional concern across multiple classes.
 *
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-002
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-003
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-004
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-005
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-006
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
 */
class PosPaymentService implements PosPaymentServiceInterface {
	use ResolvesRegister;
	use NullablePayloadToArray;
	use RandomUuid;

	/**
	 * CloudEvent type emitted on settlement.
	 *
	 * @var string
	 */
	public const EVENT_SETTLED = 'pipelinq.PosPayment.settled';

	/**
	 * CloudEvent type emitted on refund.
	 *
	 * @var string
	 */
	public const EVENT_REFUNDED = 'pipelinq.PosPayment.refunded';

	/**
	 * CloudEvent source identifier for payment events.
	 *
	 * @var string
	 */
	private const EVENT_SOURCE = '/apps/pipelinq/pos/payment';

	/**
	 * Sensitive credential field names (encrypted at rest, masked in responses).
	 *
	 * `apiKey` and `apiSecret` are GONE from this list. They used to be encrypted here
	 * and decrypted into memory on every call, which is good hygiene but not custody:
	 * Pipelinq could read the key that moves the money, so Pipelinq was the trust
	 * boundary. The outbound call now goes through OpenRegister's credential broker,
	 * which holds the key and injects it server-side — see {@see BrokerHttpTransport}
	 * and `credentialId` below. `RemoveLegacyPspKeys` deletes any that were stored
	 * before this release.
	 *
	 * `webhookSecret` STAYS. It verifies an HMAC on an INBOUND webhook — a local verify
	 * operation, not an outbound request header — so a constrained HTTP proxy cannot
	 * carry it. It remains app-held until the broker grows a sign/verify capability.
	 *
	 * @var array<int, string>
	 */
	public const SENSITIVE_FIELDS = ['webhookSecret'];

	/**
	 * The payment methods a provider offers at the till when its config names none.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const DEFAULT_METHODS = [
		'mollie' => ['ideal', 'bancontact', 'creditcard'],
		'ccv' => ['card'],
		'adyen' => ['card'],
		'stripe' => ['card'],
	];

	/**
	 * Mask used for sensitive fields in API responses (never the actual value).
	 *
	 * @var string
	 */
	public const MASK = '***SET***';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (OR services).
	 * @param IAppConfig $appConfig App configuration.
	 * @param ICrypto $crypto Encryption service (webhookSecret only —
	 *                        the PSP keys live in the broker now).
	 * @param IGroupManager $groupMgr Group manager for refund authorization.
	 * @param IUserSession $userSession Current session — the broker's ownership
	 *                                  guard needs an identity to check the
	 *                                  credential against.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ICrypto $crypto,
		private IGroupManager $groupMgr,
		private IUserSession $userSession,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	// ---------------------------------------------------------------------
	// Provider configuration CRUD (REQ-PAY-002 / REQ-PAY-007).
	// ---------------------------------------------------------------------

	/**
	 * List all providers with masked credentials.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
	 */
	#[Override]
	public function listProviders(): array {
		$providers = [];
		foreach (self::PROVIDERS as $name) {
			$providers[] = $this->getProviderConfig(name: $name, includeMaskedSecrets: true);
		}

		return $providers;
	}//end listProviders()

	/**
	 * The payment methods a cashier can choose: one entry per method of every
	 * active provider. Carries no credential and no config beyond the names, so
	 * any signed-in user may read it.
	 *
	 * A provider's methods are the `methods` list in its config, else
	 * {@see self::DEFAULT_METHODS}.
	 *
	 * @return array<int, array{provider: string, providerLabel: string, type: string, method: string}>
	 *
	 * @spec openspec/specs/pos-payment-methods/spec.md#requirement-a-cashier-reads-the-payment-methods-of-the-active-providers
	 */
	#[Override]
	public function listPaymentMethods(): array {
		$methods = [];
		foreach (self::PROVIDERS as $name) {
			if ($this->readBool(setting: $this->settingKey(name: $name, key: 'isActive'), default: false) === false) {
				continue;
			}

			foreach ($this->methodsFor(name: $name) as $method) {
				$methods[] = [
					'provider' => $name,
					'providerLabel' => $this->displayNameFor(name: $name),
					'type' => $this->typeFor(name: $name),
					'method' => $method,
				];
			}
		}

		return $methods;
	}//end listPaymentMethods()

	/**
	 * A provider's methods: its config's `methods`, else the default list.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array<int, string>
	 */
	private function methodsFor(string $name): array {
		$configured = ($this->readObject(name: $name, key: 'config')['methods'] ?? null);
		if (is_array($configured) === true) {
			$names = array_values(array_filter($configured, static fn ($method): bool => is_string($method) === true && $method !== ''));
			if ($names !== []) {
				return $names;
			}
		}

		return (self::DEFAULT_METHODS[$name] ?? []);
	}//end methodsFor()

	/**
	 * Get a single provider config (credentials masked).
	 *
	 * @param string $name The provider name.
	 * @param bool $includeMaskedSecrets When true, sensitive fields are returned as MASK if set, '' if not.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) toggles whether sensitive
	 *  fields are present at all (mask vs omit), not a behavioural branch
	 *  worth splitting into two public methods.
	 */
	#[Override]
	public function getProviderConfig(string $name, bool $includeMaskedSecrets = true): array {
		$this->assertKnownProvider(name: $name);

		$config = $this->storedProviderConfig(name: $name);

		if ($includeMaskedSecrets === true) {
			$config += $this->maskedSecrets(name: $name);
		}

		return $config;
	}//end getProviderConfig()

	/**
	 * A provider's stored settings, without its secrets.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array<string, mixed> The settings.
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
	 */
	private function storedProviderConfig(string $name): array {
		return [
			'name' => $name,
			'displayName' => $this->displayNameFor(name: $name),
			'type' => $this->typeFor(name: $name),
			'isActive' => $this->readBool(setting: $this->settingKey(name: $name, key: 'isActive'), default: false),
			'environment' => $this->readString(setting: $this->settingKey(name: $name, key: 'environment'), default: 'sandbox'),
			'testMode' => $this->readBool(setting: $this->settingKey(name: $name, key: 'testMode'), default: true),
			'config' => $this->readObject(name: $name, key: 'config'),
			'lastTestedAt' => $this->readString(setting: $this->settingKey(name: $name, key: 'lastTestedAt'), default: ''),
			'testResult' => $this->readObject(name: $name, key: 'testResult'),
			// Not masked: a credential UUID is a reference, not a secret. The admin UI
			// needs it back to show which credential is selected.
			'credentialId' => $this->readString(setting: $this->settingKey(name: $name, key: 'credentialId'), default: ''),
		];
	}//end storedProviderConfig()

	/**
	 * The sensitive fields of a provider: the mask when a value is stored, else an empty string.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array<string, string> The masked fields.
	 */
	private function maskedSecrets(string $name): array {
		$masked = [];
		foreach (self::SENSITIVE_FIELDS as $field) {
			$stored = $this->readString(setting: $this->settingKey(name: $name, key: $field), default: '');
			$masked[$field] = '';
			if ($stored !== '') {
				$masked[$field] = self::MASK;
			}
		}

		return $masked;
	}//end maskedSecrets()

	/**
	 * Update a provider configuration (admin-only — controller enforces).
	 *
	 * Sensitive fields are encrypted before storage; non-sensitive scalars
	 * and the config object are stored verbatim. The MASK value is ignored
	 * so an admin saving the form without re-entering the secret does not
	 * blank it.
	 *
	 * @param string $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return array<string, mixed> The updated, masked config.
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-002
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
	 */
	#[Override]
	public function updateProvider(string $name, array $data): array {
		$this->assertKnownProvider(name: $name);

		$this->writeNonSensitiveFields(name: $name, data: $data);
		$this->writeSensitiveFields(name: $name, data: $data);

		return $this->getProviderConfig(name: $name, includeMaskedSecrets: true);
	}//end updateProvider()

	/**
	 * Store the non-sensitive scalar/object fields of a provider update.
	 *
	 * @param string $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return void
	 */
	private function writeNonSensitiveFields(string $name, array $data): void {
		if (array_key_exists('isActive', $data) === true) {
			$this->writeBool(setting: $this->settingKey(name: $name, key: 'isActive'), value: (bool)$data['isActive']);
		}

		if (array_key_exists('environment', $data) === true) {
			$env = (string)$data['environment'];
			if ($env === 'live' || $env === 'sandbox') {
				$this->writeString(setting: $this->settingKey(name: $name, key: 'environment'), value: $env);
			}
		}

		if (array_key_exists('testMode', $data) === true) {
			$this->writeBool(setting: $this->settingKey(name: $name, key: 'testMode'), value: (bool)$data['testMode']);
		}

		$this->writeReferenceFields(name: $name, data: $data);
	}//end writeNonSensitiveFields()

	/**
	 * Store the `config` object and the broker `credentialId` of a provider update.
	 *
	 * The broker credential UUID is a REFERENCE, not a secret: the key behind it
	 * lives in the vault and is injected server-side, so this app cannot read it.
	 * It is therefore stored and returned in the clear, and is not masked.
	 *
	 * @param string               $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return void
	 */
	private function writeReferenceFields(string $name, array $data): void {
		if (array_key_exists('config', $data) === true && is_array($data['config']) === true) {
			$this->writeObject(setting: $this->settingKey(name: $name, key: 'config'), value: $data['config']);
		}

		if (array_key_exists('credentialId', $data) === true) {
			$this->writeString(setting: $this->settingKey(name: $name, key: 'credentialId'), value: (string)$data['credentialId']);
		}
	}//end writeReferenceFields()

	/**
	 * Encrypt + store the sensitive credential fields of a provider update.
	 *
	 * Skips fields that are absent, empty, or still carrying the MASK
	 * sentinel (admin saved the form without re-entering the secret).
	 *
	 * @param string $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return void
	 */
	private function writeSensitiveFields(string $name, array $data): void {
		// Refuse the retired fields outright. A client that still POSTs an apiKey must
		// not have it quietly persisted — that is precisely the custody we just removed.
		$this->logRetiredFields(name: $name, data: $data);
		$this->storeSensitiveFields(name: $name, data: $data);
	}//end writeSensitiveFields()

	/**
	 * Log every retired credential field the payload still carries; none is stored.
	 *
	 * @param string               $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return void
	 */
	private function logRetiredFields(string $name, array $data): void {
		foreach (self::RETIRED_SECRET_FIELDS as $retired) {
			if (array_key_exists($retired, $data) === true) {
				$this->logger->warning(
					'Pipelinq POS payment: a retired credential field was submitted and ignored. '
					. 'PSP keys live in the credential broker now; set `credentialId` instead.',
					[
						'provider' => $name,
						'field' => $retired,
					]
				);
			}
		}
	}//end logRetiredFields()

	/**
	 * Encrypt and store each sensitive field that carries a new value.
	 *
	 * @param string               $name The provider name.
	 * @param array<string, mixed> $data The form payload.
	 *
	 * @return void
	 */
	private function storeSensitiveFields(string $name, array $data): void {
		foreach (self::SENSITIVE_FIELDS as $field) {
			if (array_key_exists($field, $data) === false) {
				continue;
			}

			$raw = (string)$data[$field];
			if ($raw === '' || $raw === self::MASK) {
				// Empty or masked — leave the stored value untouched.
				continue;
			}

			$encrypted = $this->crypto->encrypt($raw);
			$this->writeString(setting: $this->settingKey(name: $name, key: $field), value: $encrypted);
			// Discard plaintext immediately (best-effort).
			unset($raw);
		}
	}//end storeSensitiveFields()

	/**
	 * Resolve an active provider adapter by name.
	 *
	 * @param string $name The provider name.
	 *
	 * @return PaymentProviderInterface
	 *
	 * @throws OCSBadRequestException When the provider is unknown.
	 * @throws OCSNotFoundException When the provider is not configured or inactive.
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-001
	 */
	public function getPaymentProvider(string $name): PaymentProviderInterface {
		$this->assertKnownProvider(name: $name);
		$credentialId = $this->requireCredentialId(name: $name);

		// The adapter is handed NO apiKey. `webhookSecret` still comes through because it
		// verifies inbound webhook HMACs locally — the broker cannot do a verify op.
		$credentials = $this->resolveDecryptedCredentials(name: $name);

		$adapter = $this->instantiateAdapter(name: $name, credentials: $credentials, config: $this->providerSettings(name: $name));
		$adapter->setHttpTransport(
			new BrokerHttpTransport(
				credentialId: $credentialId,
				logger: $this->logger,
				container: $this->container,
				actingUserId: $this->currentUid()
			)
		);

		return $adapter;
	}//end getPaymentProvider()

	/**
	 * The broker credential of a provider, refused when the broker or the credential is missing.
	 *
	 * Fail closed on both halves. Without the broker, or without a credential, there
	 * is no key to call the PSP with, and deliberately no app-held fallback to reach
	 * for, because that fallback is the thing this change removes.
	 *
	 * @param string $name The provider name.
	 *
	 * @return string The credential id.
	 *
	 * @throws OCSNotFoundException When the broker is not available or no credential is selected.
	 */
	private function requireCredentialId(string $name): string {
		if (class_exists(BrokerHttpTransport::BROKER_CLASS) === false) {
			throw new OCSNotFoundException(
				'Payment provider ' . $name . ' cannot be used: the OpenRegister credential broker is not available.'
			);
		}

		$credentialId = $this->readString(setting: $this->settingKey(name: $name, key: 'credentialId'), default: '');
		if ($credentialId === '') {
			throw new OCSNotFoundException(
				'Payment provider ' . $name . ' has no credential. Select one from the credential broker in the '
				. 'POS payment settings.'
			);
		}

		return $credentialId;
	}//end requireCredentialId()

	/**
	 * The adapter settings of a provider: environment and test mode, then its own config entries.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array<string, mixed> The settings.
	 */
	private function providerSettings(string $name): array {
		$config = [
			'environment' => $this->readString(setting: $this->settingKey(name: $name, key: 'environment'), default: 'sandbox'),
			'testMode' => $this->readBool(setting: $this->settingKey(name: $name, key: 'testMode'), default: true),
		];

		foreach ($this->readObject(name: $name, key: 'config') as $key => $value) {
			if (is_string($key) === true) {
				$config[$key] = $value;
			}
		}

		return $config;
	}//end providerSettings()

	/**
	 * The calling user's UID, when there is a session.
	 *
	 * The broker's ownership guard needs an identity. On the webhook/background path
	 * there is no session, and the credential owner must come from elsewhere — today
	 * that means those paths cannot make brokered outbound calls, which is correct:
	 * a webhook should verify its HMAC and enqueue, not call back out.
	 *
	 * @return string|null The UID, or null when there is no session.
	 */
	private function currentUid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end currentUid()

	// ---------------------------------------------------------------------
	// Payment lifecycle (REQ-PAY-003 / REQ-PAY-004 / REQ-PAY-005).
	// ---------------------------------------------------------------------

	/**
	 * Initiate a payment for a transaction.
	 *
	 * @param string $transactionId The transaction id.
	 * @param string $providerName The provider name.
	 * @param string $paymentMethod The method (ideal, card, ...).
	 *
	 * @return array<string, mixed> { transaction, payment: { sessionId, redirectUrl, status } }
	 *
	 * @throws OCSNotFoundException When the transaction is not found.
	 * @throws OCSBadRequestException When provider or amount is invalid.
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-003
	 */
	#[Override]
	public function initiatePayment(string $transactionId, string $providerName, string $paymentMethod): array {
		$transaction = $this->loadTransaction(id: $transactionId);
		$status = (string)($transaction['status'] ?? '');
		if ($status !== 'confirmed') {
			throw new OCSBadRequestException('Transaction is not confirmed');
		}

		$start = new PaymentStart(transactionId: $transactionId, providerName: $providerName, paymentMethod: $paymentMethod);
		$result = $this->initiateWithProvider(start: $start, transaction: $transaction);
		if ($result['status'] === 'failed') {
			// Provider failure — DO NOT mutate the transaction state.
			return $this->paymentOutcome(transaction: $transaction, payment: $result);
		}

		$updated = $this->recordPaymentSession(start: $start, sessionId: $result['sessionId']);
		return $this->paymentOutcome(transaction: $updated, payment: $result);
	}//end initiatePayment()

	/**
	 * Ask the provider to start the payment for the transaction's total.
	 *
	 * @param PaymentStart         $start       The transaction, provider and method.
	 * @param array<string, mixed> $transaction The confirmed transaction.
	 *
	 * @return array<string, mixed> The provider's answer.
	 */
	private function initiateWithProvider(PaymentStart $start, array $transaction): array {
		$provider = $this->getPaymentProvider(name: $start->providerName);

		$amount = (float)($transaction['total'] ?? 0);
		return $provider->initiate(
			transactionData: $transaction,
			amount: $amount,
			paymentMethod: $start->paymentMethod
		);
	}//end initiateWithProvider()

	/**
	 * Record a started payment's provider, session and method on the transaction.
	 *
	 * @param PaymentStart $start     The transaction, provider and method.
	 * @param string       $sessionId The provider's payment session id.
	 *
	 * @return array<string, mixed> The updated transaction.
	 */
	private function recordPaymentSession(PaymentStart $start, string $sessionId): array {
		return $this->saveTransaction(
			id: $start->transactionId,
			patch: [
				'paymentProvider' => $start->providerName,
				'paymentSessionId' => $sessionId,
				'paymentStatus' => 'pending',
				'paymentMethod' => $start->paymentMethod,
			]
		);
	}//end recordPaymentSession()

	/**
	 * The answer of a payment call: the transaction and the provider's result.
	 *
	 * @param array<string, mixed> $transaction The transaction.
	 * @param array<string, mixed> $payment     The provider's result.
	 *
	 * @return array{transaction: array<string, mixed>, payment: array<string, mixed>}
	 */
	private function paymentOutcome(array $transaction, array $payment): array {
		return [
			'transaction' => $transaction,
			'payment' => $payment,
		];
	}//end paymentOutcome()

	/**
	 * Capture an authorized payment.
	 *
	 * @param string $transactionId The transaction id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-004
	 */
	#[Override]
	public function capturePayment(string $transactionId): array {
		$transaction = $this->loadTransaction(id: $transactionId);
		$sessionId = (string)($transaction['paymentSessionId'] ?? '');
		$providerName = (string)($transaction['paymentProvider'] ?? '');

		if ($providerName === '' || $sessionId === '') {
			throw new OCSBadRequestException('No payment session to capture');
		}

		$result = $this->getPaymentProvider(name: $providerName)->capture(sessionId: $sessionId);
		if ($result['status'] === 'failed') {
			return [
				'transaction' => $transaction,
				'payment' => $result,
			];
		}

		return $this->settleCaptured(transactionId: $transactionId, result: $result);
	}//end capturePayment()

	/**
	 * Store the captured payment status on the transaction and announce a settlement.
	 *
	 * @param string               $transactionId The transaction id.
	 * @param array<string, mixed> $result        The provider's capture result.
	 *
	 * @return array<string, mixed> The updated transaction and the payment.
	 */
	private function settleCaptured(string $transactionId, array $result): array {
		$newStatus = $result['status'];
		$updated = $this->saveTransaction(
			id: $transactionId,
			patch: ['paymentStatus' => $newStatus]
		);

		if ($newStatus === 'settled') {
			$this->emitSettledEvent(transaction: $updated);
		}

		return [
			'transaction' => $updated,
			'payment' => $result,
		];
	}//end settleCaptured()

	/**
	 * Refund a settled (or captured) payment — manager only.
	 *
	 * @param string $transactionId The transaction id.
	 * @param string $reason The refund reason.
	 * @param string $userId The acting user id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws OCSForbiddenException When the caller is not a POS manager.
	 * @throws OCSBadRequestException When the transaction is not refundable, or no reason is given.
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-005
	 * @spec openspec/specs/pos-payment-methods/spec.md#requirement-a-payment-is-reversed-only-with-a-reason
	 */
	#[Override]
	public function refundPayment(string $transactionId, string $reason, string $userId): array {
		$this->assertMayRefund(userId: $userId, reason: $reason);

		$transaction = $this->refundableTransaction(transactionId: $transactionId);
		$result = $this->refundWithProvider(transaction: $transaction, reason: $reason);
		if ($result['status'] === 'failed') {
			return $this->paymentOutcome(transaction: $transaction, payment: $result);
		}

		$updated = $this->completeRefund(refund: new PaymentRefund(transactionId: $transactionId, reason: $reason), result: $result);
		return $this->paymentOutcome(transaction: $updated, payment: $result);
	}//end refundPayment()

	/**
	 * Refuse a refund by anyone but a POS manager, or without a reason.
	 *
	 * @param string $userId The acting user id.
	 * @param string $reason The refund reason.
	 *
	 * @return void
	 *
	 * @throws OCSForbiddenException When the caller is not a POS manager.
	 * @throws OCSBadRequestException When no reason is given.
	 */
	private function assertMayRefund(string $userId, string $reason): void {
		if ($this->isManager(userId: $userId) === false) {
			throw new OCSForbiddenException('Manager permission required');
		}

		// The reason is written to the reversal and read back in the tax audit trail.
		if (trim($reason) === '') {
			throw new OCSBadRequestException('A reason is required to reverse a payment');
		}
	}//end assertMayRefund()

	/**
	 * Load a transaction whose payment is settled or captured and has a
	 * provider session to refund.
	 *
	 * @param string $transactionId The transaction id.
	 *
	 * @return array<string, mixed> The transaction.
	 *
	 * @throws OCSBadRequestException When the payment is not refundable.
	 */
	private function refundableTransaction(string $transactionId): array {
		$transaction = $this->loadTransaction(id: $transactionId);
		$paymentStatus = (string)($transaction['paymentStatus'] ?? '');
		if ($paymentStatus !== 'settled' && $paymentStatus !== 'captured') {
			throw new OCSBadRequestException('Transaction payment not settled');
		}

		if ((string)($transaction['paymentProvider'] ?? '') === '' || (string)($transaction['paymentSessionId'] ?? '') === '') {
			throw new OCSBadRequestException('No payment session to refund');
		}

		return $transaction;
	}//end refundableTransaction()

	/**
	 * Ask the transaction's provider to refund its payment session.
	 *
	 * @param array<string, mixed> $transaction The refundable transaction.
	 * @param string               $reason      The refund reason.
	 *
	 * @return array<string, mixed> The provider's answer.
	 */
	private function refundWithProvider(array $transaction, string $reason): array {
		$provider = $this->getPaymentProvider(name: (string)($transaction['paymentProvider'] ?? ''));
		return $provider->refund(sessionId: (string)($transaction['paymentSessionId'] ?? ''), reason: $reason);
	}//end refundWithProvider()

	/**
	 * Record a refund on the transaction and emit the refund event.
	 *
	 * @param PaymentRefund        $refund The transaction and the reason.
	 * @param array<string, mixed> $result The provider's answer, carrying the refund id.
	 *
	 * @return array<string, mixed> The updated transaction.
	 */
	private function completeRefund(PaymentRefund $refund, array $result): array {
		$updated = $this->recordRefund(refund: $refund);

		$this->emitRefundedEvent(
			transaction: $updated,
			refundId: $result['refundId'],
			reason: $refund->reason
		);

		return $updated;
	}//end completeRefund()

	/**
	 * Record a refund, its reason and its time on the transaction.
	 *
	 * @param PaymentRefund $refund The transaction and the reason.
	 *
	 * @return array<string, mixed> The updated transaction.
	 */
	private function recordRefund(PaymentRefund $refund): array {
		return $this->saveTransaction(
			id: $refund->transactionId,
			patch: [
				'paymentStatus' => 'refunded',
				'refundReason' => $refund->reason,
				'refundedAt' => $this->nowIso(),
			]
		);
	}//end recordRefund()

	// ---------------------------------------------------------------------
	// Webhook handling (REQ-PAY-006 / REQ-PAY-011).
	// ---------------------------------------------------------------------

	/**
	 * Validate + route a provider webhook.
	 *
	 * Signature failure returns `{ status: invalid }` → controller maps to
	 * STATUS_BAD_REQUEST (gate-9 webhook convention).
	 *
	 * The status vocabulary is the controller's HTTP contract, so each value
	 * states whether the delivery was consumed:
	 *   - `ok` / `duplicate` — consumed, answered 2xx, provider stops.
	 *   - `invalid`          — the delivery is not ours (bad signature or an
	 *                          unknown provider); 400, never retried.
	 *   - `ignored`          — well-formed but carries no session id, so there
	 *                          is nothing to match and a redelivery of the same
	 *                          bytes can never succeed; 2xx by design.
	 *   - `unmatched`        — signed, carries a session id, and nothing was
	 *                          persisted. MUST be answered with a retryable
	 *                          5xx (pipelinq#799).
	 *
	 * @param string $providerName The provider name.
	 * @param string $rawPayload The raw request body.
	 * @param string $signature The signature header value.
	 *
	 * @return array<string, mixed> { status: ok|invalid|ignored|unmatched|duplicate, transactionId?, error? }
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-006
	 */
	#[Override]
	public function handleWebhook(string $providerName, string $rawPayload, string $signature): array {
		if (in_array(needle: $providerName, haystack: self::PROVIDERS, strict: true) === false) {
			return $this->invalidWebhook(error: 'Unknown provider');
		}

		try {
			$provider = $this->getPaymentProvider(name: $providerName);
		} catch (Throwable $e) {
			return $this->invalidWebhook(error: 'Provider not configured');
		}

		return $this->verifiedWebhook(
			provider: $provider,
			webhook: new PaymentWebhook(providerName: $providerName, rawPayload: $rawPayload, signature: $signature)
		);
	}//end handleWebhook()

	/**
	 * The answer to a webhook delivery that is refused.
	 *
	 * @param string $error Why it is refused.
	 *
	 * @return array{status: string, error: string}
	 */
	private function invalidWebhook(string $error): array {
		return [
			'status' => 'invalid',
			'error' => $error,
		];
	}//end invalidWebhook()

	/**
	 * Verify a delivery's signature with its provider, then settle it; a
	 * signature that does not verify is logged and refused before parsing.
	 *
	 * @param PaymentProviderInterface $provider The provider adapter.
	 * @param PaymentWebhook           $webhook  The delivery.
	 *
	 * @return array<string, mixed> The webhook answer.
	 */
	private function verifiedWebhook(PaymentProviderInterface $provider, PaymentWebhook $webhook): array {
		if ($provider->validateWebhook(rawPayload: $webhook->rawPayload, signature: $webhook->signature) === false) {
			$this->logger->warning(
				'Pipelinq POS payment: invalid webhook signature',
				['provider' => $webhook->providerName]
			);
			return $this->invalidWebhook(error: 'Signature mismatch');
		}

		$envelope = $provider->parseWebhook(payload: $this->decodeWebhookPayload(rawPayload: $webhook->rawPayload));
		return $this->settleWebhookEnvelope(webhook: $webhook, envelope: $envelope);
	}//end verifiedWebhook()

	/**
	 * Decode a webhook body; an empty or non-object body is an empty payload.
	 *
	 * @param string $rawPayload The raw request body.
	 *
	 * @return array<mixed> The decoded payload.
	 */
	private function decodeWebhookPayload(string $rawPayload): array {
		$decoded = [];
		if ($rawPayload !== '') {
			$maybe = json_decode($rawPayload, true);
			if (is_array($maybe) === true) {
				$decoded = $maybe;
			}
		}

		return $decoded;
	}//end decodeWebhookPayload()

	/**
	 * Hand a parsed webhook to the settlement; a payload without a session
	 * is ignored.
	 *
	 * @param PaymentWebhook                                         $webhook  The delivery.
	 * @param array{sessionId: string, eventId: string, status: string} $envelope The provider's parsed envelope.
	 *
	 * @return array<string, mixed> The webhook answer.
	 */
	private function settleWebhookEnvelope(PaymentWebhook $webhook, array $envelope): array {
		$sessionId = $envelope['sessionId'];
		if ($sessionId === '') {
			return $this->ignoreSessionlessWebhook(providerName: $webhook->providerName);
		}

		return $this->handleSettlement(
			providerName: $webhook->providerName,
			sessionId: $sessionId,
			paymentStatus: $envelope['status'],
			eventId: $envelope['eventId']
		);
	}//end settleWebhookEnvelope()

	/**
	 * Log and ignore a webhook that names no session, so the provider does
	 * not retry an unknown payload forever.
	 *
	 * @param string $providerName The provider.
	 *
	 * @return array{status: string} The `ignored` answer.
	 */
	private function ignoreSessionlessWebhook(string $providerName): array {
		// Unknown payload — log + 200 so providers don't retry forever.
		$this->logger->info(
			'Pipelinq POS payment: webhook with no sessionId',
			['provider' => $providerName]
		);
		return ['status' => 'ignored'];
	}//end ignoreSessionlessWebhook()

	/**
	 * Handle a validated settlement update.
	 *
	 * @param string $providerName The provider name.
	 * @param string $sessionId The provider session id.
	 * @param string $paymentStatus The normalised lifecycle status.
	 * @param string $eventId The provider event id (idempotency key).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-006
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
	 */
	public function handleSettlement(string $providerName, string $sessionId, string $paymentStatus, string $eventId): array {
		$transaction = $this->findTransactionBySessionId(sessionId: $sessionId);
		if ($transaction === null) {
			return $this->unmatchedSettlement(providerName: $providerName, sessionId: $sessionId);
		}

		$update = new SettlementUpdate(
			paymentStatus: $paymentStatus,
			previousStatus: (string)($transaction['paymentStatus'] ?? ''),
			eventId: $eventId
		);
		return $this->settle(transaction: $transaction, update: $update);
	}//end handleSettlement()

	/**
	 * Apply a settlement update to its transaction once per provider event.
	 *
	 * @param array<string, mixed> $transaction The matched transaction.
	 * @param SettlementUpdate     $update      The settlement update.
	 *
	 * @return array<string, mixed>
	 */
	private function settle(array $transaction, SettlementUpdate $update): array {
		$id = (string)($transaction['@self']['id'] ?? ($transaction['id'] ?? ''));
		if ($this->isProcessedEvent(transaction: $transaction, eventId: $update->eventId) === true) {
			return [
				'status' => 'duplicate',
				'transactionId' => $id,
			];
		}

		$updated = $this->saveTransaction(id: $id, patch: $this->buildSettlementPatch(update: $update));
		$this->emitSettlementEvents(update: $update, transaction: $updated);

		return [
			'status' => 'ok',
			'transactionId' => $id,
		];
	}//end settle()

	/**
	 * Answer a settlement for a session this instance cannot match.
	 *
	 * NOT `ignored`. The provider sent a signed settlement for a session this
	 * instance cannot match, so nothing was persisted. `unmatched` is answered
	 * with a retryable 5xx by the controller so the provider redelivers; a 2xx
	 * here tells the provider the settlement is booked and the money is lost
	 * (pipelinq#799).
	 *
	 * @param string $providerName The provider.
	 * @param string $sessionId    The provider session id.
	 *
	 * @return array{status: string} The `unmatched` answer.
	 */
	private function unmatchedSettlement(string $providerName, string $sessionId): array {
		$this->logger->error(
			'Pipelinq POS payment: webhook for unmatched transaction; asking the provider to retry',
			[
				'provider' => $providerName,
				'session' => $sessionId,
			]
		);
		return ['status' => 'unmatched'];
	}//end unmatchedSettlement()

	/**
	 * Idempotency: whether the transaction already processed this provider event.
	 *
	 * @param array<string, mixed> $transaction The transaction.
	 * @param string               $eventId     The provider event id; an empty one never matches.
	 *
	 * @return bool True when this event was the last one processed.
	 */
	private function isProcessedEvent(array $transaction, string $eventId): bool {
		$lastEventId = (string)($transaction['paymentWebhookEventId'] ?? '');
		return $eventId !== '' && $lastEventId === $eventId;
	}//end isProcessedEvent()

	/**
	 * Build the transaction patch for a settlement update.
	 *
	 * @param SettlementUpdate $update The settlement update.
	 *
	 * @return array<string, mixed>
	 */
	private function buildSettlementPatch(SettlementUpdate $update): array {
		$patch = [
			'paymentStatus' => $update->paymentStatus,
			'paymentWebhookEventId' => $update->eventId,
		];

		if ($update->settlesNow() === true) {
			$patch['settledAt'] = $this->nowIso();
		}

		if ($update->refundsNow() === true) {
			$patch['refundedAt'] = $this->nowIso();
		}

		return $patch;
	}//end buildSettlementPatch()

	/**
	 * Emit the settled/refunded CloudEvent for a settlement update, if applicable.
	 *
	 * @param SettlementUpdate     $update      The settlement update (its event id is the refund id on refund).
	 * @param array<string, mixed> $transaction The updated transaction.
	 *
	 * @return void
	 */
	private function emitSettlementEvents(SettlementUpdate $update, array $transaction): void {
		if ($update->settlesNow() === true) {
			$this->emitSettledEvent(transaction: $transaction);
		}

		if ($update->refundsNow() === true) {
			$this->emitRefundedEvent(transaction: $transaction, refundId: $update->eventId, reason: 'Provider-initiated refund');
		}
	}//end emitSettlementEvents()

	/**
	 * Test the configured connection for a provider.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array{status: string, message: string}
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-007
	 */
	#[Override]
	public function testConnection(string $name): array {
		$this->assertKnownProvider(name: $name);

		try {
			$provider = $this->getPaymentProvider(name: $name);
		} catch (Throwable $e) {
			return [
				'status' => 'error',
				'message' => 'Provider niet geconfigureerd',
			];
		}

		$result = $provider->testConnection();
		$this->writeString(setting: $this->settingKey(name: $name, key: 'lastTestedAt'), value: $this->nowIso());
		$this->writeObject(setting: $this->settingKey(name: $name, key: 'testResult'), value: $result);

		return $result;
	}//end testConnection()

	// ---------------------------------------------------------------------
	// CloudEvent emission (REQ-PAY-011).
	// ---------------------------------------------------------------------

	/**
	 * Emit the `pipelinq.PosPayment.settled` CloudEvent.
	 *
	 * @param array<string, mixed> $transaction The settled transaction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
	 */
	public function emitSettledEvent(array $transaction): void {
		$payload = $this->buildSettledPayload(transaction: $transaction);
		$this->dispatch(eventName: self::EVENT_SETTLED, payload: $payload);
	}//end emitSettledEvent()

	/**
	 * Emit the `pipelinq.PosPayment.refunded` CloudEvent.
	 *
	 * @param array<string, mixed> $transaction The refunded transaction.
	 * @param string $refundId The provider refund id.
	 * @param string $reason The refund reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
	 */
	public function emitRefundedEvent(array $transaction, string $refundId, string $reason): void {
		$payload = $this->buildRefundedPayload(transaction: $transaction, refund: ['refundId' => $refundId, 'refundReason' => $reason]);
		$this->dispatch(eventName: self::EVENT_REFUNDED, payload: $payload);
	}//end emitRefundedEvent()

	// ---------------------------------------------------------------------
	// Internals — provider registry.
	// ---------------------------------------------------------------------

	/**
	 * Assert the provider name is one of the known providers.
	 *
	 * @param string $name The name.
	 *
	 * @return void
	 *
	 * @throws OCSBadRequestException
	 */
	private function assertKnownProvider(string $name): void {
		if (in_array(needle: $name, haystack: self::PROVIDERS, strict: true) === false) {
			throw new OCSBadRequestException('Provider ' . $name . ' is not configured');
		}
	}//end assertKnownProvider()

	/**
	 * Instantiate the concrete adapter for a provider.
	 *
	 * @param string $name The provider name.
	 * @param array<string, string> $credentials The decrypted credentials.
	 * @param array<string, mixed> $config The merged config.
	 *
	 * @return PaymentProviderInterface
	 */
	private function instantiateAdapter(string $name, array $credentials, array $config): PaymentProviderInterface {
		return match ($name) {
			'mollie' => new MollieAdapter(credentials: $credentials, config: $config, logger: $this->logger),
			'ccv' => new CcvAdapter(credentials: $credentials, config: $config, logger: $this->logger),
			'adyen' => new AdyenAdapter(credentials: $credentials, config: $config, logger: $this->logger),
			'stripe' => new StripeAdapter(credentials: $credentials, config: $config, logger: $this->logger),
			default => throw new OCSBadRequestException('Provider ' . $name . ' is not configured'),
		};
	}//end instantiateAdapter()

	/**
	 * Resolve decrypted credentials for a provider.
	 *
	 * @param string $name The provider name.
	 *
	 * @return array<string, string>
	 */
	private function resolveDecryptedCredentials(string $name): array {
		// The adapters' seventeen `if ($apiKey === '')` guards still expect a non-empty
		// credential. They get a clearly-labelled placeholder, not a key — the real one is
		// in the vault and the broker injects it. BrokerHttpTransport strips the auth
		// header the adapter builds from this, and CurlHttpTransport refuses to send any
		// request still carrying it, so it cannot reach the wire.
		$out = [];
		foreach (self::RETIRED_SECRET_FIELDS as $field) {
			$out[$field] = AbstractPaymentAdapter::BROKER_MANAGED_SECRET;
		}

		foreach (self::SENSITIVE_FIELDS as $field) {
			$out[$field] = $this->decryptedSetting(name: $name, field: $field);
		}

		return $out;
	}//end resolveDecryptedCredentials()

	/**
	 * One stored credential decrypted; '' when it is not stored or cannot be decrypted.
	 *
	 * @param string $name  The provider name.
	 * @param string $field The sensitive field.
	 *
	 * @return string The credential.
	 */
	private function decryptedSetting(string $name, string $field): string {
		$encrypted = $this->readString(setting: $this->settingKey(name: $name, key: $field), default: '');
		if ($encrypted === '') {
			return '';
		}

		try {
			return $this->crypto->decrypt($encrypted);
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq POS payment: failed to decrypt credential', ['provider' => $name, 'field' => $field]);
			return '';
		}
	}//end decryptedSetting()

	/**
	 * Human-readable display name for a provider.
	 *
	 * @param string $name The provider name.
	 *
	 * @return string
	 */
	private function displayNameFor(string $name): string {
		$map = [
			'mollie' => 'Mollie',
			'ccv' => 'CCV',
			'adyen' => 'Adyen',
			'stripe' => 'Stripe',
		];

		return ($map[$name] ?? ucfirst($name));
	}//end displayNameFor()

	/**
	 * Provider type (online vs. terminal).
	 *
	 * @param string $name The provider name.
	 *
	 * @return string
	 */
	private function typeFor(string $name): string {
		$map = [
			'mollie' => 'online',
			'stripe' => 'online',
			'ccv' => 'terminal',
			'adyen' => 'terminal',
		];

		return ($map[$name] ?? 'online');
	}//end typeFor()

	// ---------------------------------------------------------------------
	// Internals — IAppConfig accessors.
	// ---------------------------------------------------------------------

	/**
	 * The app-config key of one provider setting.
	 *
	 * @param string $name The provider name.
	 * @param string $key  The field name.
	 *
	 * @return string The key.
	 */
	private function settingKey(string $name, string $key): string {
		return self::CONFIG_PREFIX . $name . '.' . $key;
	}//end settingKey()

	/**
	 * Read a scalar config value as string.
	 *
	 * @param string $setting The app-config key, from settingKey().
	 * @param string $default The default.
	 *
	 * @return string
	 */
	private function readString(string $setting, string $default = ''): string {
		return $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			$setting,
			$default
		);
	}//end readString()

	/**
	 * Read a config boolean.
	 *
	 * @param string $setting The app-config key, from settingKey().
	 * @param bool $default The default.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) generic config accessor — the default IS the value being requested, not a behavioural branch
	 */
	private function readBool(string $setting, bool $default = false): bool {
		$raw = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			$setting,
			''
		);
		if ($raw === '') {
			return $default;
		}

		return ($raw === 'true' || $raw === '1');
	}//end readBool()

	/**
	 * Read a JSON-encoded object config value.
	 *
	 * @param string $name The provider name.
	 * @param string $key The field name.
	 *
	 * @return array<string, mixed>
	 */
	private function readObject(string $name, string $key): array {
		$raw = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			$this->settingKey(name: $name, key: $key),
			''
		);
		if ($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end readObject()

	/**
	 * Write a string config value.
	 *
	 * @param string $setting The app-config key, from settingKey().
	 * @param string $value The value.
	 *
	 * @return void
	 */
	private function writeString(string $setting, string $value): void {
		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			$setting,
			$value
		);
	}//end writeString()

	/**
	 * Write a boolean config value (as the string 'true'/'false').
	 *
	 * @param string $setting The app-config key, from settingKey().
	 * @param bool $value The value.
	 *
	 * @return void
	 */
	private function writeBool(string $setting, bool $value): void {
		$encoded = 'false';
		if ($value === true) {
			$encoded = 'true';
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			$setting,
			$encoded
		);
	}//end writeBool()

	/**
	 * Write a JSON-encoded object config value.
	 *
	 * @param string $setting The app-config key, from settingKey().
	 * @param array<string, mixed> $value The value.
	 *
	 * @return void
	 */
	private function writeObject(string $setting, array $value): void {
		$encoded = json_encode($value);
		if (is_string($encoded) === false) {
			return;
		}

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			$setting,
			$encoded
		);
	}//end writeObject()

	// ---------------------------------------------------------------------
	// Internals — OR ObjectService.
	// ---------------------------------------------------------------------

	/**
	 * Load a posTransaction by id (throws OCSNotFoundException when missing).
	 *
	 * @param string $id The id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws OCSNotFoundException
	 */
	private function loadTransaction(string $id): array {
		if ($id === '') {
			throw new OCSNotFoundException('Transaction not found');
		}

		$register = $this->registerId();
		$schema = $this->posTransactionSchema();
		if ($register === '' || $schema === '') {
			throw new OCSNotFoundException('Transaction not found');
		}

		$store = new PosTransactionStore(objectService: $this->transactionObjectService(), register: $register, schema: $schema);
		return $this->findTransactionData(store: $store, id: $id);
	}//end loadTransaction()

	/**
	 * Resolve OpenRegister's ObjectService for a transaction load.
	 *
	 * @return mixed
	 *
	 * @throws OCSNotFoundException When OpenRegister is unavailable.
	 */
	private function transactionObjectService(): mixed {
		// Availability established before the reach (ADR-083) — the lookup names
		// OpenRegister only as a string, so without this the dependency is
		// declared nowhere a reader or a gate can see it. Converting to a typed
		// constructor property is the ADR's preferred shape: pipelinq#1160.
		if (class_exists('\OCA\OpenRegister\Service\ObjectService') === false) {
			throw new OCSNotFoundException('Transaction storage unavailable');
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			throw new OCSNotFoundException('Transaction storage unavailable');
		}
	}//end transactionObjectService()

	/**
	 * Find one transaction and return it as an array.
	 *
	 * @param PosTransactionStore $store Where transactions are read.
	 * @param string              $id    The id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws OCSNotFoundException When the transaction cannot be found.
	 */
	private function findTransactionData(PosTransactionStore $store, string $id): array {
		try {
			$found = $store->objectService->find(id: $id, options: new ObjectFindOptions(register: $store->register, schema: $store->schema));
		} catch (Throwable $e) {
			throw new OCSNotFoundException('Transaction not found');
		}

		$data = $this->toArray(object: $found);
		if ($data === null) {
			throw new OCSNotFoundException('Transaction not found');
		}

		return $data;
	}//end findTransactionData()

	/**
	 * Find a transaction by paymentSessionId.
	 *
	 * `register` / `schema` MUST sit inside `filters`. OpenRegister's
	 * `ObjectService::prepareFindAllConfig()` reads the query context from
	 * `$config['filters']['register']` / `['schema']` and from nowhere else,
	 * even though `findAll()`'s own docblock lists them as top-level keys. A
	 * top-level pair leaves `currentRegister` / `currentSchema` untouched and
	 * `MagicMapper::findAll()` then logs a warning and returns `[]`
	 * (pipelinq#793) — which this method reported as `null`, i.e. as the
	 * ordinary "no such transaction" outcome, so every settlement webhook was
	 * discarded (pipelinq#799).
	 *
	 * `limit: 2` exists to detect a duplicate `paymentSessionId`; the second
	 * row is now actually inspected instead of being silently dropped.
	 *
	 * @param string $sessionId The session id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findTransactionBySessionId(string $sessionId): ?array {
		if ($sessionId === '') {
			return null;
		}

		$rows = $this->sessionTransactionRows(sessionId: $sessionId);
		if ($rows === []) {
			return null;
		}

		if (count($rows) > 1) {
			$this->logDuplicateSession(sessionId: $sessionId, rows: $rows);
		}

		return $rows[0];
	}//end findTransactionBySessionId()

	/**
	 * The transactions carrying one payment session id, or none when the lookup cannot run.
	 *
	 * @param string $sessionId The session id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function sessionTransactionRows(string $sessionId): array {
		$register = $this->registerId();
		$schema = $this->posTransactionSchema();
		if ($register === '' || $schema === '') {
			return [];
		}

		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return [];
		}

		$store = new PosTransactionStore(objectService: $objectService, register: $register, schema: $schema);
		return $this->findBySessionId(store: $store, sessionId: $sessionId);
	}//end sessionTransactionRows()

	/**
	 * Run the paymentSessionId lookup, logging a failed one.
	 *
	 * @param PosTransactionStore $store     Where transactions are read.
	 * @param string              $sessionId The session id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function findBySessionId(PosTransactionStore $store, string $sessionId): array {
		try {
			$result = $store->objectService->findAll(
				config: [
					'filters' => ['paymentSessionId' => $sessionId, 'register' => $store->register, 'schema' => $store->schema],
					'limit' => 2,
				]
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Pipelinq POS payment: transaction lookup by session id failed',
				['session' => $sessionId, 'class' => get_class($e), 'exception' => $e->getMessage()]
			);
			return [];
		}//end try

		return $this->resultToArray(result: $result);
	}//end findBySessionId()

	/**
	 * Log two transactions carrying one provider session id.
	 *
	 * Two transactions carrying one provider session id is data corruption on
	 * the money path: the settlement would land on whichever row the store
	 * happened to return first. Surface it.
	 *
	 * @param string                           $sessionId The session id.
	 * @param array<int, array<string, mixed>> $rows      The matching transactions.
	 *
	 * @return void
	 */
	private function logDuplicateSession(string $sessionId, array $rows): void {
		$this->logger->error(
			'Pipelinq POS payment: paymentSessionId is not unique; settling the first match',
			[
				'session' => $sessionId,
				'matches' => array_map(
					static function (array $row): string {
						return (string)($row['@self']['id'] ?? ($row['id'] ?? ''));
					},
					$rows
				),
			]
		);
	}//end logDuplicateSession()

	/**
	 * Save a patch onto a posTransaction.
	 *
	 * @param string $id The id.
	 * @param array<string, mixed> $patch The fields to set.
	 *
	 * @return array<string, mixed>
	 */
	private function saveTransaction(string $id, array $patch): array {
		$current = $this->loadTransaction(id: $id);
		unset($current['@self']);

		foreach ($patch as $key => $value) {
			$current[$key] = $value;
		}

		$register = $this->registerId();
		$schema = $this->posTransactionSchema();

		// Fail closed on an unconfigured register/schema. Today this is
		// defence in depth, not a live hole: loadTransaction() above reads the
		// same two ids and throws OCSNotFoundException on '', so this branch is
		// currently unreachable (and is therefore not covered by a test — a
		// test asserting it would be asserting loadTransaction's behaviour).
		// It is stated locally anyway because the write MUST NOT run on an
		// empty id: an empty id is not the same as "no id" to ObjectService,
		// which skips setRegister()/setSchema() for an empty value and would
		// persist the transaction into whatever register/schema context an
		// earlier call in the same request left behind. The guard must not
		// depend on a read further up staying where it is.
		if ($register === '' || $schema === '') {
			$this->logger->warning(
				'Pipelinq POS payment: saveTransaction refused — register/posTransaction_schema not configured',
				['transactionId' => $id]
			);
			return $current;
		}

		$saved = $this->persistTransaction(current: $current, where: ['id' => $id, 'target' => new ObjectFindTarget(register: $register, schema: $schema)]);

		return ($saved ?? $current);
	}//end saveTransaction()

	/**
	 * Write a transaction to OpenRegister; null (after a warning) when the write fails.
	 *
	 * @param array<string, mixed>                       $current The transaction as it should be stored.
	 * @param array{id: string, target: ObjectFindTarget} $where   The transaction uuid and the register and schema
	 *                                                             it goes into.
	 *
	 * @return array<string, mixed>|null The saved transaction, or the given one when OpenRegister answers nothing; null on failure.
	 */
	private function persistTransaction(array $current, array $where): ?array {
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$saved = $objectService->saveObject(object: $current, options: new ObjectSaveOptions(target: $where['target'], uuid: $where['id']));
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq POS payment: saveTransaction failed', ['transactionId' => $where['id']]);
			return null;
		}

		return ($this->toArray(object: $saved) ?? $current);
	}//end persistTransaction()

	/**
	 * Pipelinq register id (from app config).
	 *
	 * Fails closed: '' means "unconfigured", and every caller refuses the
	 * OpenRegister call on it. An empty register must never be handed to
	 * OpenRegister — ObjectService skips setRegister() for an empty value, so
	 * the query silently inherits whatever register context an earlier call in
	 * the same request left on the shared service instance. The empty case is
	 * logged so an unprovisioned instance is visible rather than silent.
	 *
	 * @return string The configured register id, or '' when unconfigured.
	 */
	private function registerId(): string {
		$registerId = $this->resolvedRegisterId();
		if ($registerId === '') {
			$this->logger->warning(
				'Pipelinq POS payment: app-config "register" is not configured; transaction storage is refused, not run unscoped'
			);
		}

		return $registerId;
	}//end registerId()

	/**
	 * PosTransaction schema id (from app config).
	 *
	 * Fails closed: '' means "unconfigured", and every caller refuses the
	 * OpenRegister call on it. An empty schema must never be handed to
	 * OpenRegister — ObjectService skips setSchema() for an empty value, so the
	 * write silently lands in whatever schema context an earlier call in the
	 * same request left on the shared service instance. The empty case is
	 * logged so an unprovisioned instance is visible rather than silent.
	 *
	 * @return string The configured schema id, or '' when unconfigured.
	 */
	private function posTransactionSchema(): string {
		$schemaId = $this->appConfig->getValueString(AppIdentity::APP_ID, 'posTransaction_schema', '');
		if ($schemaId === '') {
			$this->logger->warning(
				'Pipelinq POS payment: app-config "posTransaction_schema" is not configured; storage is refused, not run unscoped'
			);
		}

		return $schemaId;
	}//end posTransactionSchema()

	/**
	 * Group lookup: true when the user is in the POS managers group.
	 *
	 * @param string $userId The user id.
	 *
	 * @return bool
	 */
	private function isManager(string $userId): bool {
		if ($userId === '') {
			return false;
		}

		$managersGroup = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'pos_managers_group',
			'pos_managers'
		);

		if ($this->groupMgr->isAdmin($userId) === true) {
			return true;
		}

		if ($this->groupMgr->isInGroup($userId, $managersGroup) === true) {
			return true;
		}

		return false;
	}//end isManager()

	/**
	 * Normalise an OpenRegister result list into a plain array of rows.
	 *
	 * @param mixed $result The result.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function resultToArray(mixed $result): array {
		if (is_array($result) === true) {
			// Handle envelope shapes like { results: [...] } or flat lists.
			$hasResultsEnvelope = isset($result['results']) === true && is_array($result['results']) === true;
			$rows = $result;
			if ($hasResultsEnvelope === true) {
				$rows = $result['results'];
			}

			$out = [];
			foreach ($rows as $row) {
				$arr = $this->toArray(object: $row);
				if ($arr !== null) {
					$out[] = $arr;
				}
			}

			return $out;
		}

		return [];
	}//end resultToArray()

	// ---------------------------------------------------------------------
	// Internals — CloudEvent payload builders.
	// ---------------------------------------------------------------------

	/**
	 * Build the CloudEvent payload for a settled transaction.
	 *
	 * @param array<string, mixed> $transaction The transaction.
	 *
	 * @return array<string, mixed>
	 */
	private function buildSettledPayload(array $transaction): array {
		$id = (string)($transaction['@self']['id'] ?? ($transaction['id'] ?? ''));

		return [
			'specversion' => '1.0',
			'type' => self::EVENT_SETTLED,
			'source' => self::EVENT_SOURCE,
			'id' => $this->uuid(),
			'time' => $this->nowIso(),
			'datacontenttype' => 'application/json',
			'data' => [
				'transactionId' => $id,
				'reference' => (string)($transaction['reference'] ?? ''),
				'paymentProvider' => (string)($transaction['paymentProvider'] ?? ''),
				'paymentMethod' => (string)($transaction['paymentMethod'] ?? ''),
				'paymentSessionId' => (string)($transaction['paymentSessionId'] ?? ''),
				'total' => (float)($transaction['total'] ?? 0),
				'settledAt' => (string)($transaction['settledAt'] ?? $this->nowIso()),
			],
		];
	}//end buildSettledPayload()

	/**
	 * Build the CloudEvent payload for a refunded transaction.
	 *
	 * @param array<string, mixed> $transaction The transaction.
	 * @param array<string, string> $refund The `refundId` and `refundReason`.
	 *
	 * @return array<string, mixed>
	 */
	private function buildRefundedPayload(array $transaction, array $refund): array {
		$id = (string)($transaction['@self']['id'] ?? ($transaction['id'] ?? ''));

		return [
			'specversion' => '1.0',
			'type' => self::EVENT_REFUNDED,
			'source' => self::EVENT_SOURCE,
			'id' => $this->uuid(),
			'time' => $this->nowIso(),
			'datacontenttype' => 'application/json',
			'data' => [
				'transactionId' => $id,
				'reference' => (string)($transaction['reference'] ?? ''),
				'paymentProvider' => (string)($transaction['paymentProvider'] ?? ''),
				'paymentSessionId' => (string)($transaction['paymentSessionId'] ?? ''),
				'total' => (float)($transaction['total'] ?? 0),
			] + $refund + ['refundedAt' => (string)($transaction['refundedAt'] ?? $this->nowIso())],
		];
	}//end buildRefundedPayload()

	/**
	 * Dispatch a CloudEvent through OR's WebhookService (fire-and-forget).
	 *
	 * @param string $eventName The event name.
	 * @param array<string, mixed> $payload The CloudEvent envelope.
	 *
	 * @return void
	 */
	private function dispatch(string $eventName, array $payload): void {
		try {
			$webhookService = $this->container->get('OCA\\OpenRegister\\Service\\WebhookService');
			$event = new Event();
			$webhookService->dispatchEvent(
				_event: $event,
				eventName: $eventName,
				payload: $payload
			);
		} catch (Throwable $e) {
			$this->logger->info(
				'Pipelinq POS payment: CloudEvent not dispatched (no consumer or OR unavailable)',
				['event' => $eventName]
			);
		}//end try
	}//end dispatch()

	/**
	 * Now in ISO-8601 UTC.
	 *
	 * @return string
	 */
	private function nowIso(): string {
		return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:sP');
	}//end nowIso()
}//end class
