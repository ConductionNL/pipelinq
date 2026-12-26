<?php

/**
 * Scenario tests for PosPaymentService — the webhook, refusal and credential paths end to end.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-003
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-004
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-005
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-006
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-010
 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Controller\PosPaymentController;
use OCA\Pipelinq\Service\Payment\BrokerHttpTransport;
use OCA\Pipelinq\Service\PosPaymentService;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Drives the real PosPaymentService (and, for the HTTP status, the real
 * controller) over an in-memory transaction store.
 */
class PosPaymentScenarioTest extends TestCase {

	/**
	 * In-memory app config.
	 *
	 * @var array<string, string>
	 */
	private array $config = [
		'register' => 'pipelinq',
		'posTransaction_schema' => 'posTransaction',
	];

	/**
	 * Stored transactions, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * Every saved transaction, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saves = [];

	/**
	 * Every dispatched CloudEvent: name => payload.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $events = [];

	/**
	 * Every id the container was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $resolved = [];

	/**
	 * The in-memory OpenRegister ObjectService.
	 *
	 * @return object
	 */
	private function objectService(): object {
		$test = $this;
		return new class($test) {
			/**
			 * @param PosPaymentScenarioTest $test The owning test.
			 */
			public function __construct(private PosPaymentScenarioTest $test) {
			}

			/**
			 * @param int|string             $id      The uuid.
			 * @param ObjectFindOptions|null $options The options.
			 *
			 * @return ObjectEntity|null
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$row = $this->test->row(uuid: (string)$id);
				if ($row === null) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setObject($row);
				return $entity;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = []): array {
				return $this->test->rowsWithSession(sessionId: (string)($config['filters']['paymentSessionId'] ?? ''));
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				return $this->test->store(uuid: (string)$options->uuid, object: $object);
			}
		};
	}//end objectService()

	/**
	 * A stored row with its @self, or null.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	public function row(string $uuid): ?array {
		if (isset($this->rows[$uuid]) === false) {
			return null;
		}

		return $this->rows[$uuid] + ['@self' => ['id' => $uuid], 'id' => $uuid];
	}//end row()

	/**
	 * The stored rows carrying a payment session id.
	 *
	 * @param string $sessionId The session id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rowsWithSession(string $sessionId): array {
		$out = [];
		foreach (array_keys($this->rows) as $uuid) {
			if (($this->rows[$uuid]['paymentSessionId'] ?? null) === $sessionId) {
				$out[] = $this->row(uuid: (string)$uuid);
			}
		}

		return $out;
	}//end rowsWithSession()

	/**
	 * Store a saved row.
	 *
	 * @param string               $uuid   The uuid.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed>
	 */
	public function store(string $uuid, array $object): array {
		unset($object['@self'], $object['id']);
		$this->rows[$uuid] = $object;
		$this->saves[] = $object;
		return (array)$this->row(uuid: $uuid);
	}//end store()

	/**
	 * Record a dispatched CloudEvent.
	 *
	 * @param string               $name    The event name.
	 * @param array<string, mixed> $payload The CloudEvent.
	 *
	 * @return void
	 */
	public function recordEvent(string $name, array $payload): void {
		$this->events[] = [$name, $payload];
	}//end recordEvent()

	/**
	 * Build the real service over the in-memory store.
	 *
	 * @param LoggerInterface|null $logger The logger, or a silent one.
	 *
	 * @return PosPaymentService
	 */
	private function service(?LoggerInterface $logger = null): PosPaymentService {
		$objects = $this->objectService();
		$webhooks = new class($this) {
			/**
			 * @param PosPaymentScenarioTest $test The owning test.
			 */
			public function __construct(private PosPaymentScenarioTest $test) {
			}

			/**
			 * @param object               $_event    The event.
			 * @param string               $eventName The name.
			 * @param array<string, mixed> $payload   The CloudEvent.
			 *
			 * @return void
			 */
			public function dispatchEvent(object $_event, string $eventName, array $payload): void {
				$this->test->recordEvent(name: $eventName, payload: $payload);
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objects, $webhooks): object {
				$this->resolved[] = $id;
				return match ($id) {
					'OCA\\OpenRegister\\Service\\ObjectService' => $objects,
					'OCA\\OpenRegister\\Service\\WebhookService' => $webhooks,
					default => throw new \RuntimeException('container: ' . $id),
				};
			}
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);

		$crypto = $this->createMock(originalClassName: ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'ENC:' . $plain);
		$crypto->method('decrypt')->willReturnCallback(static fn (string $cipher): string => substr($cipher, 4));

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('cashier');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new PosPaymentService(
			container: $container,
			appConfig: $appConfig,
			crypto: $crypto,
			groupMgr: $this->createMock(originalClassName: IGroupManager::class),
			userSession: $session,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
		);
	}//end service()

	/**
	 * Give Mollie a broker credential and an (encrypted) webhook secret.
	 *
	 * @return void
	 */
	private function configureMollie(): void {
		if (BrokerHttpTransport::isAvailable() === false) {
			$this->markTestSkipped(message: 'OpenRegister credential broker class not loadable');
		}

		$this->config['payment_provider.mollie.credentialId'] = 'cred-1';
		$this->config['payment_provider.mollie.webhookSecret'] = 'ENC:whsec_mollie';
	}//end configureMollie()

	/**
	 * Deliver a Mollie webhook signed with the stored secret.
	 *
	 * @param PosPaymentService    $service The service.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return array<string, mixed> The webhook answer.
	 */
	private function signedMollieWebhook(PosPaymentService $service, array $payload): array {
		$raw = (string)json_encode($payload);
		return $service->handleWebhook(
			providerName: 'mollie',
			rawPayload: $raw,
			signature: hash_hmac('sha256', $raw, 'whsec_mollie')
		);
	}//end signedMollieWebhook()

	/**
	 * A signed Mollie "paid" webhook moves a pending transaction straight to
	 * settled — no capture step — and emits the settled CloudEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-004
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
	 */
	public function testASignedMolliePaidWebhookSettlesTheTransactionDirectly(): void {
		$this->configureMollie();
		$this->rows['tx-1'] = [
			'status' => 'confirmed',
			'reference' => 'TXN-2026-0001',
			'paymentProvider' => 'mollie',
			'paymentMethod' => 'ideal',
			'paymentSessionId' => 'tr_WDqYK6vllg',
			'paymentStatus' => 'pending',
			'total' => 21.53,
		];

		$result = $this->signedMollieWebhook(service: $this->service(), payload: ['id' => 'tr_WDqYK6vllg', 'status' => 'paid']);

		$this->assertSame(expected: ['status' => 'ok', 'transactionId' => 'tx-1'], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $this->saves);
		$this->assertSame(expected: 'settled', actual: $this->rows['tx-1']['paymentStatus']);
		$this->assertArrayHasKey(key: 'settledAt', array: $this->rows['tx-1']);

		$this->assertCount(expectedCount: 1, haystack: $this->events);
		[$name, $event] = $this->events[0];
		$this->assertSame(expected: 'pipelinq.PosPayment.settled', actual: $name);
		$this->assertSame(expected: '1.0', actual: $event['specversion']);
		$this->assertSame(expected: 'pipelinq.PosPayment.settled', actual: $event['type']);
		$this->assertSame(expected: '/apps/pipelinq/pos/payment', actual: $event['source']);
		$this->assertSame(expected: 'application/json', actual: $event['datacontenttype']);
		$this->assertSame(
			expected: [
				'transactionId' => 'tx-1',
				'reference' => 'TXN-2026-0001',
				'paymentProvider' => 'mollie',
				'paymentMethod' => 'ideal',
				'paymentSessionId' => 'tr_WDqYK6vllg',
				'total' => 21.53,
			],
			actual: array_diff_key($event['data'], ['settledAt' => true])
		);
		$this->assertSame(expected: $this->rows['tx-1']['settledAt'], actual: $event['data']['settledAt']);
	}//end testASignedMolliePaidWebhookSettlesTheTransactionDirectly()

	/**
	 * A wrongly-signed webhook is refused before anything is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-006
	 */
	public function testAWronglySignedWebhookChangesNothing(): void {
		$this->configureMollie();
		$this->rows['tx-1'] = ['status' => 'confirmed', 'paymentSessionId' => 'tr_1', 'paymentStatus' => 'pending'];

		$result = $this->service()->handleWebhook(
			providerName: 'mollie',
			rawPayload: '{"id":"tr_1","status":"paid"}',
			signature: hash_hmac('sha256', '{"id":"tr_1","status":"paid"}', 'some-other-secret')
		);

		$this->assertSame(expected: ['status' => 'invalid', 'error' => 'Signature mismatch'], actual: $result);
		$this->assertSame(expected: [], actual: $this->saves);
		$this->assertSame(expected: 'pending', actual: $this->rows['tx-1']['paymentStatus']);
	}//end testAWronglySignedWebhookChangesNothing()

	/**
	 * A signed Mollie "refunded" webhook marks the transaction refunded and
	 * emits the refunded CloudEvent with the reason and the amount.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-005
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-011
	 */
	public function testASignedMollieRefundedWebhookMarksTheTransactionRefunded(): void {
		$this->configureMollie();
		$this->rows['tx-2'] = ['status' => 'confirmed', 'paymentSessionId' => 'tr_2', 'paymentStatus' => 'settled', 'total' => 10.0];

		$result = $this->signedMollieWebhook(service: $this->service(), payload: ['id' => 'tr_2', 'status' => 'refunded', 'eventId' => 'evt-r']);

		$this->assertSame(expected: 'ok', actual: $result['status']);
		$this->assertSame(expected: 'refunded', actual: $this->rows['tx-2']['paymentStatus']);
		$this->assertArrayHasKey(key: 'refundedAt', array: $this->rows['tx-2']);

		$this->assertCount(expectedCount: 1, haystack: $this->events);
		[$name, $event] = $this->events[0];
		$this->assertSame(expected: 'pipelinq.PosPayment.refunded', actual: $name);
		$this->assertSame(expected: 'pipelinq.PosPayment.refunded', actual: $event['type']);
		$this->assertSame(expected: 'Provider-initiated refund', actual: $event['data']['refundReason']);
		$this->assertSame(expected: 10.0, actual: $event['data']['total']);
	}//end testASignedMollieRefundedWebhookMarksTheTransactionRefunded()

	/**
	 * A signed Mollie "expired" webhook marks the payment failed and leaves
	 * the transaction confirmed, so the cashier can start a new payment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-010
	 */
	public function testASignedMollieExpiredWebhookFailsThePaymentOnly(): void {
		$this->configureMollie();
		$this->rows['tx-3'] = ['status' => 'confirmed', 'paymentSessionId' => 'tr_3', 'paymentStatus' => 'pending'];

		$result = $this->signedMollieWebhook(service: $this->service(), payload: ['id' => 'tr_3', 'status' => 'expired']);

		$this->assertSame(expected: 'ok', actual: $result['status']);
		$this->assertSame(expected: 'failed', actual: $this->rows['tx-3']['paymentStatus']);
		$this->assertSame(expected: 'confirmed', actual: $this->rows['tx-3']['status']);
		$this->assertSame(expected: [], actual: $this->events);
	}//end testASignedMollieExpiredWebhookFailsThePaymentOnly()

	/**
	 * Initiating with a provider that does not exist answers 422 with
	 * "Provider fake_provider is not configured" and does not touch the
	 * transaction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#REQ-PAY-003
	 */
	public function testAnUnknownProviderIsRefusedWith422AndTheTransactionStaysConfirmed(): void {
		$this->rows['tx-4'] = ['status' => 'confirmed', 'total' => 50.0];

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['providerName' => 'fake_provider', 'paymentMethod' => 'card'][$key] ?? $default)
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('cashier');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$controller = new PosPaymentController(
			request: $request,
			service: $this->service(),
			session: $session,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$response = $controller->initiate('tx-4');

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Provider fake_provider is not configured'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $this->saves);
		$this->assertSame(expected: 'confirmed', actual: $this->rows['tx-4']['status']);
	}//end testAnUnknownProviderIsRefusedWith422AndTheTransactionStaysConfirmed()

	/**
	 * A provider the admin switched off takes no new payment: initiate answers
	 * 422 before any adapter is built, saves nothing, and the transaction stays
	 * confirmed. The same provider's webhooks still settle the transactions it
	 * already holds (testASignedMolliePaidWebhookSettlesTheTransactionDirectly
	 * runs with Mollie inactive).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#requirement-provider-configuration-ui-req-pay-007
	 */
	public function testADisabledProviderTakesNoNewPayment(): void {
		$this->rows['tx-6'] = ['status' => 'confirmed', 'total' => 21.53];
		$this->config['payment_provider.mollie.credentialId'] = 'cred-1';
		$this->config['payment_provider.mollie.isActive'] = 'false';

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (['providerName' => 'mollie', 'paymentMethod' => 'ideal'][$key] ?? $default)
		);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('cashier');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$controller = new PosPaymentController(
			request: $request,
			service: $this->service(),
			session: $session,
			l10n: $l10n,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
		$response = $controller->initiate('tx-6');

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Provider mollie is disabled'], actual: $response->getData());
		$this->assertSame(expected: [], actual: $this->saves);
		$this->assertNotContains(needle: BrokerHttpTransport::BROKER_CLASS, haystack: $this->resolved);
		$this->assertSame(expected: 'confirmed', actual: $this->rows['tx-6']['status']);
	}//end testADisabledProviderTakesNoNewPayment()

	/**
	 * A provider with no broker credential fails closed, naming the missing
	 * credential, before any transport — let alone the broker — is reached.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#requirement-pipelinq-holds-no-psp-api-key
	 */
	public function testAProviderWithoutACredentialCannotTakeAPayment(): void {
		if (BrokerHttpTransport::isAvailable() === false) {
			$this->markTestSkipped(message: 'OpenRegister credential broker class not loadable');
		}

		$this->rows['tx-5'] = ['status' => 'confirmed', 'total' => 12.5];
		$this->config['payment_provider.mollie.isActive'] = 'true';

		try {
			$this->service()->initiatePayment(transactionId: 'tx-5', providerName: 'mollie', paymentMethod: 'ideal');
			$this->fail(message: 'initiatePayment must refuse a provider without a credential');
		} catch (OCSNotFoundException $e) {
			$this->assertStringContainsString(needle: 'Payment provider mollie has no credential', haystack: $e->getMessage());
		}

		$this->assertNotContains(needle: BrokerHttpTransport::BROKER_CLASS, haystack: $this->resolved);
		$this->assertSame(expected: [], actual: $this->saves);
	}//end testAProviderWithoutACredentialCannotTakeAPayment()

	/**
	 * A submitted apiKey is not stored and the submission is logged as ignored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-payment-provider-adapter/spec.md#requirement-pipelinq-holds-no-psp-api-key
	 */
	public function testASubmittedApiKeyIsLoggedAsIgnored(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'a retired credential field was submitted and ignored'),
			['provider' => 'mollie', 'field' => 'apiKey']
		);

		$this->service(logger: $logger)->updateProvider(name: 'mollie', data: ['apiKey' => 'sk_live_1234567890abcdef']);

		$this->assertStringNotContainsString(needle: 'sk_live_1234567890abcdef', haystack: (string)json_encode($this->config));
	}//end testASubmittedApiKeyIsLoggedAsIgnored()
}//end class
