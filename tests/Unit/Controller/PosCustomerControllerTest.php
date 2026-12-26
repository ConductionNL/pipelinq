<?php

/**
 * Unit tests for PosCustomerController.
 *
 * Covers the POS customer-link wire contract:
 *   - Every action demands a session user (401) and the service is never
 *     reached without one.
 *   - `attach` validates the customer reference before delegating (422), maps
 *     the missing-transaction and non-mutable-status paths (404 / 422), and
 *     returns the updated transaction under the documented `transaction` key.
 *   - `detach` clears the link and reports the updated transaction.
 *   - `history` returns the summarised rows under the `history` key and honours
 *     the `limit` query parameter.
 *
 * Two tests drive the REAL PosCustomerLinkService (with a doubled OpenRegister
 * ObjectService) to assert the read-modify-write contract: OpenRegister's
 * saveObject is PUT-semantic, so a partial write-back silently nulls every
 * field the payload omits.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Pipelinq\Controller\PosCustomerController;
use OCA\Pipelinq\Service\PosCustomerLinkService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSNotFoundException;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for PosCustomerController.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class PosCustomerControllerTest extends TestCase {

	private PosCustomerController $controller;

	/**
	 * @var PosCustomerLinkService&MockObject
	 */
	private PosCustomerLinkService $service;

	/**
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * @var IUserSession&MockObject
	 */
	private IUserSession $session;

	/**
	 * Saves captured from the doubled ObjectService, as [schema, uuid, payload].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $saves = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->service = $this->createMock(PosCustomerLinkService::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->saves = [];

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new PosCustomerController($this->request,
			$this->service,
			$this->session,
			$l10n,
			$this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * Make the session resolve to a user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function loginAs(string $uid = 'cashier'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->session->method('getUser')->willReturn($user);
	}//end loginAs()

	/**
	 * Stub the request params.
	 *
	 * @param array<string, mixed> $params The params.
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParam')
			->willReturnCallback(
				static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default)
			);
	}//end withParams()

	// ---- search ------------------------------------------------------------

	/**
	 * @return void
	 */
	public function testSearchRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects($this->never())->method('searchCustomers');

		$response = $this->controller->search();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Authentication required', $response->getData()['error']);
	}//end testSearchRequiresAuthentication()

	/**
	 * @return void
	 */
	public function testSearchReturnsDecoratedCustomers(): void {
		$this->loginAs();
		$this->withParams(['query' => 'ada', 'limit' => '5']);

		$this->service->expects($this->once())
			->method('searchCustomers')
			->with('ada', 5)
			->willReturn(
				[
					[
						'id' => 'c-1',
						'name' => 'Ada Lovelace',
						'email' => 'ada@example.com',
						'doNotContact' => false,
						'marketingConsent' => true,
					],
				]
			);

		$response = $this->controller->search();
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('customers', $data);
		$this->assertSame('c-1', $data['customers'][0]['id']);
		$this->assertFalse($data['customers'][0]['doNotContact']);
	}//end testSearchReturnsDecoratedCustomers()

	/**
	 * @return void
	 */
	public function testSearchMaps422ForTooShortQuery(): void {
		$this->loginAs();
		$this->withParams(['query' => 'a']);
		$this->service->method('searchCustomers')
			->willThrowException(new OCSBadRequestException('Query must be at least 2 characters'));

		$response = $this->controller->search();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertArrayNotHasKey('customers', $response->getData());
	}//end testSearchMaps422ForTooShortQuery()

	// ---- attach ------------------------------------------------------------

	/**
	 * @return void
	 */
	public function testAttachRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects($this->never())->method('attachCustomer');

		$response = $this->controller->attach(id: 'tx-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testAttachRequiresAuthentication()

	/**
	 * @return void
	 */
	public function testAttachRejectsMissingCustomerReference(): void {
		$this->loginAs();
		$this->withParams([]);
		$this->service->expects($this->never())->method('attachCustomer');

		$response = $this->controller->attach(id: 'tx-1');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('customer UUID is required', $response->getData()['error']);
	}//end testAttachRejectsMissingCustomerReference()

	/**
	 * @return void
	 */
	public function testAttachReturnsUpdatedTransaction(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1', 'marketingConsent' => 'true']);

		$this->service->expects($this->once())
			->method('attachCustomer')
			->with('tx-1', 'c-1', true)
			->willReturn(
				[
					'id' => 'tx-1',
					'customer' => 'c-1',
					'marketingConsent' => true,
					'consentSyncStatus' => 'success',
					'status' => 'draft',
				]
			);

		$response = $this->controller->attach(id: 'tx-1');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('transaction', $data);
		$this->assertSame('c-1', $data['transaction']['customer']);
		$this->assertTrue($data['transaction']['marketingConsent']);
		$this->assertSame('success', $data['transaction']['consentSyncStatus']);
	}//end testAttachReturnsUpdatedTransaction()

	/**
	 * Consent is opt-IN: an absent flag must never be read as consent.
	 *
	 * @return void
	 */
	public function testAttachDefaultsMarketingConsentToFalse(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1']);

		$this->service->expects($this->once())
			->method('attachCustomer')
			->with('tx-1', 'c-1', false)
			->willReturn(['id' => 'tx-1', 'customer' => 'c-1', 'marketingConsent' => false]);

		$response = $this->controller->attach(id: 'tx-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertFalse($response->getData()['transaction']['marketingConsent']);
	}//end testAttachDefaultsMarketingConsentToFalse()

	/**
	 * A JSON boolean consent flag is taken as it is.
	 *
	 * @return void
	 */
	public function testAttachTakesABooleanConsentAsItIs(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1', 'marketingConsent' => true]);

		$this->service->expects($this->once())
			->method('attachCustomer')
			->with('tx-1', 'c-1', true)
			->willReturn(['id' => 'tx-1', 'customer' => 'c-1', 'marketingConsent' => true]);

		$this->assertSame(Http::STATUS_OK, $this->controller->attach(id: 'tx-1')->getStatus());
	}//end testAttachTakesABooleanConsentAsItIs()

	/**
	 * @return void
	 */
	public function testAttachMaps404WhenTransactionOrCustomerMissing(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1']);
		$this->service->method('attachCustomer')
			->willThrowException(new OCSNotFoundException('Transaction not found'));

		$response = $this->controller->attach(id: 'missing');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayNotHasKey('transaction', $response->getData());
	}//end testAttachMaps404WhenTransactionOrCustomerMissing()

	/**
	 * A settled sale is closed: a customer may not be attached after the fact.
	 *
	 * @return void
	 */
	public function testAttachMaps422WhenTransactionIsNotMutable(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1']);
		$this->service->method('attachCustomer')
			->willThrowException(new OCSBadRequestException('Customer can only be linked to an open transaction'));

		$response = $this->controller->attach(id: 'settled-tx');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			'Customer can only be linked to an open transaction',
			$response->getData()['error']
		);
	}//end testAttachMaps422WhenTransactionIsNotMutable()

	/**
	 * @return void
	 */
	public function testAttachMaps500OnUnexpectedFailureWithoutLeakingInternals(): void {
		$this->loginAs();
		$this->withParams(['customer' => 'c-1']);
		$this->service->method('attachCustomer')
			->willThrowException(new RuntimeException('SQLSTATE[08006] connection refused'));

		$response = $this->controller->attach(id: 'tx-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame('An unexpected error occurred', $response->getData()['error']);
		$this->assertStringNotContainsString('SQLSTATE', (string)$response->getData()['error']);
	}//end testAttachMaps500OnUnexpectedFailureWithoutLeakingInternals()

	// ---- detach ------------------------------------------------------------

	/**
	 * @return void
	 */
	public function testDetachRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects($this->never())->method('detachCustomer');

		$response = $this->controller->detach(id: 'tx-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testDetachRequiresAuthentication()

	/**
	 * Detaching clears the link and the transaction-scoped consent.
	 *
	 * @return void
	 */
	public function testDetachClearsCustomerAndConsent(): void {
		$this->loginAs();

		$this->service->expects($this->once())
			->method('detachCustomer')
			->with('tx-1')
			->willReturn(
				[
					'id' => 'tx-1',
					'customer' => null,
					'marketingConsent' => false,
					'consentSyncStatus' => '',
				]
			);

		$response = $this->controller->detach(id: 'tx-1');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertNull($data['transaction']['customer']);
		$this->assertFalse($data['transaction']['marketingConsent']);
	}//end testDetachClearsCustomerAndConsent()

	/**
	 * @return void
	 */
	public function testDetachMaps404WhenTransactionMissing(): void {
		$this->loginAs();
		$this->service->method('detachCustomer')
			->willThrowException(new OCSNotFoundException('Transaction not found'));

		$response = $this->controller->detach(id: 'missing');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testDetachMaps404WhenTransactionMissing()

	/**
	 * @return void
	 */
	public function testDetachMaps422WhenTransactionIsNotMutable(): void {
		$this->loginAs();
		$this->service->method('detachCustomer')
			->willThrowException(new OCSBadRequestException('Customer can only be unlinked from an open transaction'));

		$response = $this->controller->detach(id: 'settled-tx');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
	}//end testDetachMaps422WhenTransactionIsNotMutable()

	// ---- history -----------------------------------------------------------

	/**
	 * @return void
	 */
	public function testHistoryRequiresAuthentication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->service->expects($this->never())->method('getCustomerHistory');

		$response = $this->controller->history(id: 'c-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('Authentication required', $response->getData()['error']);
	}//end testHistoryRequiresAuthentication()

	/**
	 * @return void
	 */
	public function testHistoryReturnsSummarisedRows(): void {
		$this->loginAs();
		$this->withParams([]);

		$this->service->method('getCustomerHistory')->willReturn(
			[
				[
					'id' => 'tx-9',
					'reference' => 'POS-2026-0009',
					'createdAt' => '2026-08-10T10:00:00+00:00',
					'total' => 42.5,
					'totalTax' => 7.38,
					'tenderType' => 'cash',
					'status' => 'settled',
					'itemCount' => 3,
				],
			]
		);

		$response = $this->controller->history(id: 'c-1');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertArrayHasKey('history', $data);
		$this->assertSame('POS-2026-0009', $data['history'][0]['reference']);
		$this->assertSame(42.5, $data['history'][0]['total']);
		$this->assertSame('settled', $data['history'][0]['status']);
	}//end testHistoryReturnsSummarisedRows()

	/**
	 * The `limit` query parameter reaches the service; absent, 0 is passed so
	 * the admin-configured depth applies.
	 *
	 * @return void
	 */
	public function testHistoryForwardsTheLimitParameter(): void {
		$this->loginAs();
		$this->withParams(['limit' => '25']);

		$this->service->expects($this->once())
			->method('getCustomerHistory')
			->with('c-1', 25)
			->willReturn([]);

		$response = $this->controller->history(id: 'c-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['history' => []], $response->getData());
	}//end testHistoryForwardsTheLimitParameter()

	/**
	 * The customer id is taken straight off the URL and handed to the service
	 * unchanged — there is no per-caller narrowing, so ANY authenticated user
	 * may read ANY customer's purchase history by guessing a UUID.
	 *
	 * @return void
	 */
	public function testHistoryUsesTheUrlCustomerIdWithoutNarrowingItToTheCaller(): void {
		$this->loginAs(uid: 'any-cashier');
		$this->withParams([]);

		$this->service->expects($this->once())
			->method('getCustomerHistory')
			->with('someone-elses-customer-uuid', 0)
			->willReturn([['id' => 'tx-9', 'total' => 42.5, 'status' => 'settled']]);

		$response = $this->controller->history(id: 'someone-elses-customer-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(1, $response->getData()['history']);
	}//end testHistoryUsesTheUrlCustomerIdWithoutNarrowingItToTheCaller()

	/**
	 * @return void
	 */
	public function testHistoryMaps404WhenRegisterIsNotConfigured(): void {
		$this->loginAs();
		$this->withParams([]);
		$this->service->method('getCustomerHistory')
			->willThrowException(new OCSNotFoundException('POS register or schema is not configured'));

		$response = $this->controller->history(id: 'c-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertArrayNotHasKey('history', $response->getData());
	}//end testHistoryMaps404WhenRegisterIsNotConfigured()

	// ---- read-modify-write contract (real service) --------------------------

	/**
	 * Build a controller backed by the REAL link service and a doubled
	 * OpenRegister ObjectService that records every save.
	 *
	 * @param array<string, mixed> $contact The stored contact object.
	 * @param array<string, mixed> $transaction The stored transaction object.
	 * @param array<string, mixed> $params The request params.
	 *
	 * @return PosCustomerController
	 */
	private function controllerWithRealService(
		array $contact,
		array $transaction,
		array $params,
	): PosCustomerController {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		// Both callbacks mirror the ADR-084 signatures: nine parameters and an
		// `?ObjectEntityInterface` for find(), twelve and a non-nullable one for
		// saveObject(). The service calls them with NAMED arguments and PHP
		// fills the gaps with the declared defaults, so a short callback bound
		// `[]` to `string $register` and raised inside the double.
		$objectService->method('find')
			->willReturnCallback(
				static function (int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true) use ($contact, $transaction): ?ObjectEntityInterface {
					$_extend = $options?->extend ?? [];
					$files = $options?->files ?? false;
					$register = $options?->register;
					$schema = $options?->schema;
					$_render = $options?->render ?? true;
					$_audit = $options?->audit ?? true;
					$row = null;
					if ((string)$schema === 'contact-schema') {
						$row = ((string)$id === (string)$contact['id']) ? $contact : null;
					} elseif ((string)$id === (string)$transaction['id']) {
						$row = $transaction;
					}

					if ($row === null) {
						return null;
					}

					$entity = new ObjectEntity();
					$entity->setUuid((string)$id);
					$entity->setRegister((string)$register);
					$entity->setSchema((string)$schema);
					$entity->setObject($row);

					return $entity;
				}
			);
		$objectService->method('saveObject')
			->willReturnCallback(
				function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface {
					$extend = $options->extend ?? [];
					$register = $options->target->register;
					$schema = $options->target->schema;
					$uuid = $options->uuid;
					$silent = $options->policy->silent ?? false;
					$_validation = $options->policy->validation ?? true;
					$uploadedFiles = $options->uploadedFiles;
					$currentUser = $options->actor->currentUser;
					$failIfExists = $options->policy->failIfExists ?? false;
					$this->saves[] = [(string)$schema, (string)$uuid, $object];

					$entity = new ObjectEntity();
					$entity->setUuid((string)$uuid);
					$entity->setRegister((string)$register);
					$entity->setSchema((string)$schema);
					$entity->setObject($object);

					return $entity;
				}
			);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')
			->willReturnCallback(
				static fn (string $app, string $key, string $default = '') : string => match ($key) {
					'register' => 'pos-register',
					'contact_schema' => 'contact-schema',
					'posTransaction_schema' => 'transaction-schema',
					default => $default,
				}
			);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')
			->willReturnCallback(
				static fn (string $name, mixed $default = null): mixed => ($params[$name] ?? $default)
			);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('cashier');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$service = new PosCustomerLinkService($appConfig,
			$this->createMock(LoggerInterface::class),
			objectService: $objectService,
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		return new PosCustomerController($request,
			$service,
			$session,
			$l10n,
			$this->createMock(LoggerInterface::class),
		);
	}//end controllerWithRealService()

	/**
	 * Attaching a customer writes the transaction back through a PUT-semantic
	 * save, so every field the payload omits is nulled. The unrelated fields of
	 * the sale must survive the write.
	 *
	 * @return void
	 */
	public function testAttachPreservesUnrelatedTransactionFields(): void {
		$controller = $this->controllerWithRealService(
			contact: ['id' => 'c-1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com'],
			transaction: [
				'id' => 'tx-1',
				'status' => 'draft',
				'reference' => 'POS-2026-0001',
				'total' => 42.5,
				'totalTax' => 7.38,
				'lines' => ['line-1', 'line-2'],
			],
			params: ['customer' => 'c-1']
		);

		$response = $controller->attach(id: 'tx-1');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$transactionSaves = array_values(
			array_filter($this->saves, static fn (array $save): bool => $save[0] === 'transaction-schema')
		);

		$this->assertCount(1, $transactionSaves);
		$payload = $transactionSaves[0][2];

		$this->assertSame('c-1', $payload['customer']);
		$this->assertSame('POS-2026-0001', $payload['reference']);
		$this->assertSame(42.5, $payload['total']);
		$this->assertSame(7.38, $payload['totalTax']);
		$this->assertSame(['line-1', 'line-2'], $payload['lines']);
	}//end testAttachPreservesUnrelatedTransactionFields()

	/**
	 * Capturing marketing consent also writes the linked CONTACT. That write is
	 * PUT-semantic too, so it must carry the contact's other stored fields —
	 * otherwise a cashier ticking the opt-in box erases the customer record.
	 *
	 * @return void
	 */
	public function testAttachWithConsentPreservesUnrelatedContactFields(): void {
		// Unreachable while the bug stands; kept so the intended contract is on record.
		$controller = $this->controllerWithRealService(
			contact: [
				'id' => 'c-1',
				'name' => 'Ada Lovelace',
				'email' => 'ada@example.com',
				'vatNumber' => 'NL001234567B01',
				'billingAddress' => 'Analytical Engine Lane 1',
				'notes' => 'Preferred customer',
			],
			transaction: ['id' => 'tx-1', 'status' => 'draft', 'total' => 42.5],
			params: ['customer' => 'c-1', 'marketingConsent' => 'true']
		);

		$response = $controller->attach(id: 'tx-1');
		$this->assertSame(Http::STATUS_OK, $response->getStatus());

		$contactSaves = array_values(
			array_filter($this->saves, static fn (array $save): bool => $save[0] === 'contact-schema')
		);

		$this->assertCount(1, $contactSaves);
		$payload = $contactSaves[0][2];

		$this->assertTrue($payload['marketingConsent']);
		$this->assertArrayHasKey('vatNumber', $payload);
		$this->assertSame('NL001234567B01', $payload['vatNumber']);
		$this->assertSame('Analytical Engine Lane 1', $payload['billingAddress']);
		$this->assertSame('Preferred customer', $payload['notes']);
	}//end testAttachWithConsentPreservesUnrelatedContactFields()
}//end class
