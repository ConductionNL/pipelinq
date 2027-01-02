<?php

/**
 * Contract tests for ContractController.
 *
 * Covers `POST /api/contracts` (numbering and term defaults),
 * `GET /api/contracts/{id}/figures` and `GET /api/contracts/metrics/renewal`
 * (a period aggregate). Lifecycle moves run through OpenRegister's object
 * actions on the salesContract lifecycle, not through this controller.
 *
 * ContractService and RecurringRevenueService are the REAL classes; only the
 * OpenRegister ObjectService is replaced by an in-memory double that mirrors
 * the upstream contract (see the docblocks on each double for the exact
 * behaviour reproduced).
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ContractController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Middleware\CrmPrivilegeMiddleware;
use OCA\Pipelinq\Middleware\CrmPrivilegeRefused;
use OCA\Pipelinq\Service\ContractFiguresService;
use OCA\Pipelinq\Service\ContractService;
use OCA\Pipelinq\Service\RecurringRevenueService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * ContractController contract coverage.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A controller contract test
 *  necessarily wires the whole collaborator graph the endpoint touches.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)   Multiple rejection paths of
 *  one state machine plus the aggregate endpoint.
 */
class ContractControllerTest extends TestCase {
	/**
	 * In-memory OpenRegister ObjectService double.
	 *
	 * @var object
	 */
	private object $objects;

	/**
	 * The user session double.
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * The group manager double.
	 *
	 * @var IGroupManager
	 */
	private IGroupManager $groupManager;

	/**
	 * The request double.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * Set up the shared doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->request = $this->createMock(IRequest::class);
		$this->objects = $this->buildTolerantStore();
	}//end setUp()

	/**
	 * A store whose `find()` swallows any extra positional arguments.
	 *
	 * Mirrors the deliberately-simplified OpenRegister surface the unit tier
	 * has always assumed, so the lifecycle guards below can be exercised even
	 * where the caller's argument order does not line up with the upstream
	 * signature.
	 *
	 * @return object The store.
	 */
	private function buildTolerantStore(): object {
		return new class {
			/**
			 * Rows keyed by uuid.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $store = [];

			/**
			 * Every saveObject() payload, in call order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * Seed one row.
			 *
			 * @param string $uuid Row uuid.
			 * @param string $schema Schema slug.
			 * @param array<string, mixed> $data Row body.
			 *
			 * @return void
			 */
			public function seed(string $uuid, string $schema, array $data): void {
				$data['id'] = $uuid;
				$data['@self'] = ['id' => $uuid, 'register' => 'pipelinq', 'schema' => $schema];
				$this->store[$uuid] = $data;
			}//end seed()

			/**
			 * Read one row.
			 *
			 * ⚠️ This signature MIRRORS `OCA\OpenRegister\Service\ObjectService::find()`
			 * parameter for parameter, and that is load-bearing. It used to be
			 * `find(int|string $id, mixed ...$rest)` — "tolerating any trailing
			 * arguments" — which silently absorbed
			 * `find($id, $registerId, $schemaId)`, the positional call the
			 * controller actually shipped. Against the real service that call
			 * puts a string into `?array $_extend` and raises a TypeError, so
			 * `ContractController::transition` (since removed) returned 404 to *every* caller,
			 * owner included, and its `isAuthorized()` guard never ran (#801).
			 * A double shaped to what the caller passes cannot detect that the
			 * caller is wrong.
			 *
			 * @param int|string $id Object id.
			 * @param array|null $_extend Extend directives.
			 * @param bool $files Include files.
			 * @param mixed $register Register id or slug.
			 * @param mixed $schema Schema id or slug.
			 * @param bool $_rbac RBAC posture.
			 * @param bool $_multitenancy Tenancy posture.
			 * @param bool $_render Render posture.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(
				int|string $id,
				?ObjectFindOptions $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?array {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$_render = $options?->render ?? true;
				$row = ($this->store[(string)$id] ?? null);
				if ($row === null || ($row['_deleted'] ?? null) !== null) {
					return null;
				}

				return $row;
			}//end find()

			/**
			 * Query rows scoped by the register/schema carried in `filters`.
			 *
			 * @param array<string, mixed> $config Query config.
			 * @param bool $_rbac RBAC posture.
			 * @param bool $_multitenancy Tenancy posture.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$filters = ($config['filters'] ?? []);
				$register = (string)($filters['register'] ?? '');
				$schema = (string)($filters['schema'] ?? '');
				if ($register === '' || $schema === '') {
					return [];
				}

				$out = [];
				foreach ($this->store as $row) {
					if (($row['_deleted'] ?? null) !== null) {
						continue;
					}

					if ((string)($row['@self']['schema'] ?? '') === $schema) {
						$out[] = $row;
					}
				}

				return $out;
			}//end findAll()

			/**
			 * Write one row.
			 *
			 * @param array<string, mixed> $object Payload.
			 * @param array|null $extend Extend list.
			 * @param mixed $register Register context.
			 * @param mixed $schema Schema context.
			 * @param string|null $uuid Target uuid.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$key = ($uuid ?? ('new-' . (count($this->store) + 1)));
				$object['id'] = $key;
				$object['@self'] = ['id' => $key, 'register' => (string)$register, 'schema' => (string)$schema];
				$this->store[$key] = $object;
				$this->saves[] = $object;
				return $object;
			}//end saveObject()
		};
	}//end buildTolerantStore()

	/**
	 * A store declaring the upstream OpenRegister ObjectService signature.
	 *
	 * `find(int|string $id, ?array $_extend = [], bool $files = false,
	 * Register|string|int|null $register = null, Schema|string|int|null
	 * $schema = null, ...)` — i.e. the second and third positional parameters
	 * are the extend list and the files flag, NOT register and schema.
	 *
	 * @return object The store.
	 */
	private function buildUpstreamSignatureStore(): object {
		return new class {
			/**
			 * Rows keyed by uuid.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $store = [];

			/**
			 * Every saveObject() payload, in call order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saves = [];

			/**
			 * Seed one row.
			 *
			 * @param string $uuid Row uuid.
			 * @param string $schema Schema slug.
			 * @param array<string, mixed> $data Row body.
			 *
			 * @return void
			 */
			public function seed(string $uuid, string $schema, array $data): void {
				$data['id'] = $uuid;
				$data['@self'] = ['id' => $uuid, 'register' => 'pipelinq', 'schema' => $schema];
				$this->store[$uuid] = $data;
			}//end seed()

			/**
			 * Read one row.
			 *
			 * @param int|string $id Object id.
			 * @param array|null $_extend Extend list.
			 * @param bool $files Include files.
			 * @param mixed $register Register context.
			 * @param mixed $schema Schema context.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(
				int|string $id,
				?ObjectFindOptions $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?array {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				return ($this->store[(string)$id] ?? null);
			}//end find()

			/**
			 * Query rows scoped by the register/schema carried in `filters`.
			 *
			 * @param array<string, mixed> $config Query config.
			 * @param bool $_rbac RBAC posture.
			 * @param bool $_multitenancy Tenancy posture.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$filters = ($config['filters'] ?? []);
				if ((string)($filters['register'] ?? '') === '' || (string)($filters['schema'] ?? '') === '') {
					return [];
				}

				return array_values($this->store);
			}//end findAll()

			/**
			 * Write one row.
			 *
			 * @param array<string, mixed> $object Payload.
			 * @param array|null $extend Extend list.
			 * @param mixed $register Register context.
			 * @param mixed $schema Schema context.
			 * @param string|null $uuid Target uuid.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): array {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$key = ($uuid ?? 'new');
				$object['id'] = $key;
				$this->store[$key] = $object;
				$this->saves[] = $object;
				return $object;
			}//end saveObject()
		};
	}//end buildUpstreamSignatureStore()

	/**
	 * Build the controller against the given object store.
	 *
	 * @param object                     $store  The ObjectService double.
	 * @param array<string, string>|null $config The app config, or the configured register and schema.
	 *
	 * @return ContractController
	 */
	private function buildController(object $store, ?array $config = null): ContractController {
		$config ??= ['register' => 'pipelinq', 'contract_schema' => 'salesContract'];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($store): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $store;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				return ($config[$key] ?? $default);
			}
		);

		$logger = $this->createMock(LoggerInterface::class);

		return new ContractController(
			request: $this->request,
			contractService: new ContractService(
				appConfig: $appConfig,
				container: $container,
				logger: $logger,
			),
			revenueService: new RecurringRevenueService(
				appConfig: $appConfig,
				container: $container,
				logger: $logger,
				registerResolver: new RegisterResolverService(appConfig: $appConfig),
			),
			userSession: $this->userSession,
			accessPolicy: new ObjectOwnerAccessPolicy(
				groupManager: $this->groupManager,
				appConfig: $this->createMock(IAppConfig::class)
			),
			container: $container,
			logger: $logger,
			figuresService: new ContractFiguresService(
				revenueService: new RecurringRevenueService(appConfig: $appConfig, container: $container, logger: $logger, registerResolver: new RegisterResolverService(appConfig: $appConfig)),
			),
		);
	}//end buildController()

	/**
	 * Sign a user in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signIn(string $uid = 'owner-1'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Stub the request body.
	 *
	 * @param array<string, mixed> $body The body values.
	 *
	 * @return void
	 */
	private function withBody(array $body): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default)
		);
		$this->request->method('getParams')->willReturn($body);
	}//end withBody()

	/**
	 * A contract made from a won lead gets its own number, starts today as a
	 * draft, takes the lead's value per interval and names the lead.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-renewal-tracking/spec.md#requirement-a-won-lead-can-be-turned-into-a-numbered-contract
	 */
	public function testCreateFromAWonLeadFillsTheTermAndNamesTheLead(): void {
		$this->signIn();
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->objects->seed('c-1', 'salesContract', ['contractNumber' => 'CON-'.date('Y').'-0001', 'status' => 'active', 'ownerId' => 'owner-1']);
		$this->withBody(body: ['title' => 'Onderhoud', 'clientRef' => 'client-1', 'value' => 5200, 'sourceLeadRef' => 'lead-1', '_route' => 'x']);

		$response = $this->buildController(store: $this->objects)->create();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$saved = end($this->objects->saves);
		$this->assertSame(expected: 'draft', actual: $saved['status']);
		$this->assertSame(expected: 'client-1', actual: $saved['clientRef']);
		$this->assertSame(expected: 5200, actual: $saved['valuePerInterval']);
		$this->assertSame(expected: 5200, actual: $saved['value']);
		$this->assertSame(expected: 'lead-1', actual: $saved['sourceLeadRef']);
		$this->assertSame(expected: date('Y-m-d'), actual: $saved['startDate']);
		$this->assertNotSame(expected: 'CON-'.date('Y').'-0001', actual: $saved['contractNumber']);
		$this->assertArrayNotHasKey(key: '_route', array: $saved);
	}//end testCreateFromAWonLeadFillsTheTermAndNamesTheLead()

	/**
	 * A start date and a value per interval that are given are kept.
	 *
	 * @return void
	 */
	public function testCreateKeepsAGivenTerm(): void {
		$this->signIn();
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->withBody(body: ['title' => 'Support', 'clientRef' => 'client-1', 'value' => 100, 'valuePerInterval' => 80, 'startDate' => '2027-01-01']);

		$this->buildController(store: $this->objects)->create();

		$saved = end($this->objects->saves);
		$this->assertSame(expected: '2027-01-01', actual: $saved['startDate']);
		$this->assertSame(expected: 80, actual: $saved['valuePerInterval']);
		$this->assertSame(expected: 80, actual: $saved['value']);
	}//end testCreateKeepsAGivenTerm()

	/**
	 * Unauthenticated renewal metrics are refused with 401.
	 *
	 * @return void
	 */
	public function testRenewalMetricsRequiresAuthentication(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->withBody([]);

		$controller = $this->buildController($this->objects);
		$middleware = new CrmPrivilegeMiddleware(
			check: new CrmPrivilegeCheck($this->userSession, new ObjectOwnerAccessPolicy(
				groupManager: $this->groupManager,
				appConfig: $this->createMock(IAppConfig::class)
			)),
			l10n: $this->createStub(IL10N::class)
		);
		try {
			$middleware->beforeController($controller, 'renewalMetrics');
			$response = $controller->renewalMetrics();
		} catch (CrmPrivilegeRefused $refused) {
			$response = $middleware->afterException($controller, 'renewalMetrics', $refused);
		}

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Authentication required'], $response->getData());
	}//end testRenewalMetricsRequiresAuthentication()

	/**
	 * GET /api/contracts/metrics/renewal returns the aggregate computed over
	 * the SEEDED contracts — not zeros.
	 *
	 * Two renewed and one churned contract close inside the window, so the
	 * renewal rate is 2/3 and the churned MRR is the churned contract's
	 * quarterly value normalised to a month.
	 *
	 * @return void
	 */
	public function testRenewalMetricsAggregatesTheSeededContracts(): void {
		$this->signIn();
		// See the sibling test: an instance-wide aggregate needs the privileged
		// caller, because there is no single object whose ownership could grant
		// access instead.
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->objects->seed(
			'c-10',
			'salesContract',
			['status' => 'renewed', 'endDate' => '2026-06-01', 'billingInterval' => 'monthly', 'valuePerInterval' => 100]
		);
		$this->objects->seed(
			'c-11',
			'salesContract',
			['status' => 'renewed', 'endDate' => '2026-06-15', 'billingInterval' => 'annual', 'valuePerInterval' => 1200]
		);
		$this->objects->seed(
			'c-12',
			'salesContract',
			['status' => 'churned', 'endDate' => '2026-06-20', 'billingInterval' => 'quarterly', 'valuePerInterval' => 300]
		);
		// Outside the requested window — must not be counted.
		$this->objects->seed(
			'c-13',
			'salesContract',
			['status' => 'churned', 'endDate' => '2020-01-01', 'billingInterval' => 'monthly', 'valuePerInterval' => 999]
		);
		$this->withBody(['from' => '2026-06-01', 'to' => '2026-06-30']);

		$response = $this->buildController($this->objects)->renewalMetrics();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'renewed' => 2,
				'churned' => 1,
				'renewalRate' => 66.7,
				'churnedMrr' => 100.0,
			],
			$response->getData()
		);
	}//end testRenewalMetricsAggregatesTheSeededContracts()

	/**
	 * A soft-deleted contract must not be counted by the aggregate.
	 *
	 * @return void
	 */
	public function testRenewalMetricsExcludesSoftDeletedContracts(): void {
		$this->signIn();
		// renewalMetrics aggregates the whole contract book, so it now asks
		// isPrivileged() rather than per-contract ownership — there is no
		// single contract to own. This test is about the aggregation, so it
		// needs the caller that may see company-wide figures.
		$this->groupManager->method('isInGroup')->willReturn(true);
		$this->objects->seed(
			'c-20',
			'salesContract',
			['status' => 'renewed', 'endDate' => '2026-06-01', 'billingInterval' => 'monthly', 'valuePerInterval' => 100]
		);
		$this->objects->seed(
			'c-21',
			'salesContract',
			[
				'status' => 'churned',
				'endDate' => '2026-06-02',
				'billingInterval' => 'monthly',
				'valuePerInterval' => 500,
				'_deleted' => ['deleted' => '2026-06-03T00:00:00+00:00'],
			]
		);
		$this->withBody(['from' => '2026-06-01', 'to' => '2026-06-30']);

		$response = $this->buildController($this->objects)->renewalMetrics();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $response->getData()['renewed']);
		$this->assertSame(0, $response->getData()['churned']);
		$this->assertSame(0.0, $response->getData()['churnedMrr']);
	}//end testRenewalMetricsExcludesSoftDeletedContracts()
	/**
	 * The figures endpoint answers the contract's figures to its owner.
	 *
	 * @return void
	 */
	public function testFiguresReadTheContract(): void {
		$this->signIn();
		$this->objects->seed('c-9', 'salesContract', ['status' => 'expiring', 'ownerId' => 'owner-1', 'billingInterval' => 'annual', 'valuePerInterval' => 42000]);

		$response = $this->buildController($this->objects)->figures(id: 'c-9');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(3500.0, $response->getData()['monthlyValue']);
	}//end testFiguresReadTheContract()

	/**
	 * A stranger gets no figures.
	 *
	 * @return void
	 */
	public function testFiguresAreRefusedToAStranger(): void {
		$this->signIn(uid: 'intruder');
		$this->groupManager->method('isInGroup')->willReturn(false);
		$this->objects->seed('c-9', 'salesContract', ['status' => 'active', 'ownerId' => 'owner-1']);

		$response = $this->buildController($this->objects)->figures(id: 'c-9');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testFiguresAreRefusedToAStranger()

	/**
	 * Without a session the figures are refused.
	 *
	 * @return void
	 */
	public function testFiguresRequireAuthentication(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->buildController($this->objects)->figures(id: 'c-9');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testFiguresRequireAuthentication()

	/**
	 * A contract that does not exist is not found.
	 *
	 * @return void
	 */
	public function testFiguresOfAMissingContractAreNotFound(): void {
		$this->signIn();

		$response = $this->buildController($this->objects)->figures(id: 'c-missing');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testFiguresOfAMissingContractAreNotFound()

	/**
	 * Without a configured contract schema nothing is read and the contract is not found.
	 *
	 * @return void
	 */
	public function testFiguresWithoutAConfiguredSchemaAreNotFound(): void {
		$this->signIn();
		$this->objects->seed('c-9', 'salesContract', ['status' => 'active', 'ownerId' => 'owner-1']);

		$response = $this->buildController($this->objects, ['register' => 'pipelinq'])->figures(id: 'c-9');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testFiguresWithoutAConfiguredSchemaAreNotFound()

	/**
	 * A contract the store answers as an entity is serialised before it is read.
	 *
	 * @return void
	 */
	public function testFiguresReadAContractEntity(): void {
		$this->signIn();
		$store = new class {
			/**
			 * Answer every contract as an entity.
			 *
			 * @param int|string             $id      The contract id.
			 * @param ObjectFindOptions|null $options The find options.
			 *
			 * @return object The entity.
			 */
			public function find(int|string $id, ?ObjectFindOptions $options = null): object {
				return new class {
					/**
					 * The contract.
					 *
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return ['id' => 'c-9', 'status' => 'active', 'ownerId' => 'owner-1', 'billingInterval' => 'monthly', 'valuePerInterval' => 250];
					}
				};
			}
		};

		$response = $this->buildController($store)->figures(id: 'c-9');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(250.0, $response->getData()['monthlyValue']);
	}//end testFiguresReadAContractEntity()
}//end class
