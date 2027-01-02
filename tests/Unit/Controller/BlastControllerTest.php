<?php

/**
 * Contract tests for BlastController.
 *
 * Covers `GET /api/blasts/{id}/deliveries` and `GET /api/blasts/{id}/attribution`.
 * BlastService and AttributionService are the REAL classes; only the
 * OpenRegister ObjectService is replaced by an in-memory double, so both
 * aggregates are asserted against SEEDED rows rather than against "the status
 * was 200".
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Controller\BlastController;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\ArticleService;
use OCA\Pipelinq\Service\AttributionService;
use OCA\Pipelinq\Service\BlastService;
use OCA\Pipelinq\Service\CampaignLinkDecorator;
use OCA\Pipelinq\Service\CampaignPerformanceService;
use OCA\Pipelinq\Service\CampaignSiteTraffic;
use OCA\Pipelinq\Service\Marketing\AbTestStatistics;
use OCA\Pipelinq\Service\Marketing\BlastPerformanceOverview;
use OCA\Pipelinq\Service\Marketing\MailTransportService;
use OCA\Pipelinq\Service\Marketing\PhysicalAddressRenderer;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SegmentService;
use OCA\Pipelinq\Tests\Unit\Support\FakeSlugResolver;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectFindOptions as PublishedObjectFindOptions;

/**
 * BlastController contract coverage.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A controller contract test
 *  necessarily wires the whole collaborator graph the endpoint touches.
 */
class BlastControllerTest extends TestCase {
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
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->userSession = $this->createStub(IUserSession::class);
		$this->objects = $this->buildObjectStore();
	}//end setUp()

	/**
	 * Build the in-memory ObjectService double.
	 *
	 * Register/schema context is taken ONLY from `$config['filters']`, exactly
	 * as ObjectService::prepareFindAllConfig() does; the remaining filter keys
	 * are object-field equality filters; soft-deleted rows are excluded from
	 * both reads and counts; `limit`/`offset` page the result.
	 *
	 * @return object The store.
	 */
	private function buildObjectStore(): object {
		return new class extends \OCA\OpenRegister\Service\ObjectService {
			/**
			 * Rows keyed by uuid.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $store = [];

			/**
			 * Seed one row.
			 *
			 * @param string $uuid Row uuid.
			 * @param string $register Register slug.
			 * @param string $schema Schema slug.
			 * @param array<string, mixed> $data Row body.
			 *
			 * @return void
			 */
			public function seed(string $uuid, string $register, string $schema, array $data): void {
				$data['id'] = $uuid;
				$data['@self'] = ['id' => $uuid, 'register' => $register, 'schema' => $schema];
				$this->store[$uuid] = $data;
			}//end seed()

			/**
			 * Store one row, keyed by its uuid, and answer it as an entity.
			 *
			 * @param array<string, mixed>|ObjectEntity                            $object        The row.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions                 $options       The options.
			 * @param bool                                                         $_rbac         Unused.
			 * @param bool                                                         $_multitenancy Unused.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array|ObjectEntity $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				$uuid = (string)($options->uuid ?? 'new-' . count($this->store));
				$this->store[$uuid] = (array)$object;
				$entity = new ObjectEntity();
				$entity->setUuid($uuid);
				$entity->setObject((array)$object);

				return $entity;
			}//end saveObject()

			/**
			 * Read one row.
			 *
			 * Mirrors ObjectService::find() exactly — the parent declares nine
			 * parameters and an `?ObjectEntityInterface` return, and PHP checks
			 * signature compatibility at CLASS-LOAD time, so a narrower override
			 * is a fatal before test 1 rather than a test failure (ADR-084).
			 *
			 * @param int|string $id Object id.
			 * @param array<string, mixed>|null $_extend Unused.
			 * @param bool $files Unused.
			 * @param string|int|null $register Unused (single-register store).
			 * @param string|int|null $schema Unused (single-schema store).
			 * @param bool $_rbac Unused.
			 * @param bool $_multitenancy Unused.
			 * @param bool $_render Unused.
			 * @param bool $_audit Unused.
			 *
			 * @return ObjectEntityInterface|null The row, wrapped as an entity.
			 */
			public function find(
				int|string $id,
				ObjectFindOptions|PublishedObjectFindOptions|null $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?ObjectEntityInterface {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$_render = $options?->render ?? true;
				$_audit = $options?->audit ?? true;
				$row = ($this->store[(string)$id] ?? null);
				if ($row === null || ($row['_deleted'] ?? null) !== null) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setObject($row);

				return $entity;
			}//end find()

			/**
			 * Match the stored rows against a query config.
			 *
			 * @param array<string, mixed> $config Query config.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			private function match(array $config): array {
				$filters = ($config['filters'] ?? []);
				$register = (string)($filters['register'] ?? '');
				$schema = (string)($filters['schema'] ?? '');
				if ($register === '' || $schema === '') {
					return [];
				}

				$reserved = ['register', 'schema', 'registers', 'schemas', 'extend'];
				$fields = [];
				foreach ($filters as $key => $value) {
					if (in_array($key, $reserved, true) === true || str_starts_with((string)$key, '_') === true) {
						continue;
					}

					$fields[$key] = $value;
				}

				$out = [];
				foreach ($this->store as $row) {
					if (($row['_deleted'] ?? null) !== null) {
						continue;
					}

					if ((string)($row['@self']['register'] ?? '') !== $register) {
						continue;
					}

					if ((string)($row['@self']['schema'] ?? '') !== $schema) {
						continue;
					}

					$matches = true;
					foreach ($fields as $key => $value) {
						if (($row[$key] ?? null) !== $value) {
							$matches = false;
							break;
						}
					}

					if ($matches === true) {
						$out[] = $row;
					}
				}

				return $out;
			}//end match()

			/**
			 * Query rows.
			 *
			 * @param array<string, mixed> $config Query config.
			 * @param bool $_rbac RBAC posture.
			 * @param bool $_multitenancy Tenancy posture.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$out = $this->match(config: $config);
				$offset = (int)($config['offset'] ?? 0);
				$limit = ($config['limit'] ?? null);
				if ($limit === null) {
					return array_slice($out, $offset);
				}

				return array_slice($out, $offset, (int)$limit);
			}//end findAll()

			/**
			 * Count rows (unpaged, per the ObjectService contract).
			 *
			 * @param array<string, mixed> $config Query config.
			 *
			 * @return int
			 */
			public function count(array $config = []): int {
				return count($this->match(config: $config));
			}//end count()
		};
	}//end buildObjectStore()

	/**
	 * Build the controller under test.
	 *
	 * @param bool                 $privileged Whether the caller holds CRM rights.
	 * @param array<string, mixed> $params     The request parameters.
	 *
	 * @return BlastController
	 */
	private function buildController(bool $privileged = true, array $params = []): BlastController {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $this->objects;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				$map = [
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'attributionLink_schema' => 'attributionLink',
				];

				return ($map[$key] ?? $default);
			}
		);

		$logger = $this->createStub(LoggerInterface::class);
		$segmentService = $this->createStub(SegmentService::class);
		$segmentService->method('getSegmentSchemaSlugPublic')->willReturn('segment');
		$blastService = new BlastService(
			appConfig: $appConfig,
			segmentService: $segmentService,
			mailTransportService: new MailTransportService(
				container: $container,
				appConfig: $appConfig,
				mailer: $this->createStub(IMailer::class),
				articleService: $this->createStub(ArticleService::class),
				connectorRegister: FakeSlugResolver::connectorRegister(),
				logger: $logger,
				addressRenderer: new PhysicalAddressRenderer(),
				recipientNames: new \OCA\Pipelinq\Service\Marketing\RecipientNameReader($container, $appConfig, new \Psr\Log\NullLogger(), new \OCA\Pipelinq\Service\RegisterResolverService($appConfig)),
				registerResolver: new RegisterResolverService(appConfig: $appConfig),
			),
			logger: $logger,
			container: $container,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);
		$attributionService = new AttributionService(
			appConfig: $appConfig,
			logger: $logger,
			container: $container,
			registerResolver: new RegisterResolverService(appConfig: $appConfig),);
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1788516000);

		$request = $this->createStub(type: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);

		return new BlastController(
			request: $request,
			blastService: $blastService,
			attributionService: $attributionService,
			userSession: $this->userSession,
			policy: $this->createConfiguredMock(ObjectOwnerAccessPolicy::class, ['isPrivileged' => $privileged, 'mayAccess' => $privileged]),
			performanceService: new CampaignPerformanceService(
				time: $time,
				blastService: $blastService,
				attributionService: $attributionService,
				traffic: new CampaignSiteTraffic(
					container: $container,
					appConfig: $appConfig,
					decorator: new CampaignLinkDecorator(appConfig: $appConfig),
					logger: $logger,
				),
			),
			performanceOverview: new BlastPerformanceOverview(
				blastService: $blastService,
				attributionService: $attributionService,
				segmentService: $segmentService,
				statistics: new AbTestStatistics(),
				timeFactory: $time,
			),
		);
	}//end buildController()

	/**
	 * Sign a user in.
	 *
	 * @return void
	 */
	private function signIn(): void {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('operator-1');
		$this->userSession->method('getUser')->willReturn($user);
	}//end signIn()

	/**
	 * Seed a Blast plus three of its deliveries and one belonging to a
	 * different Blast (which must never leak into the scoped list).
	 *
	 * @return void
	 */
	private function seedDeliveries(): void {
		$this->objects->seed('blast-1', 'pipelinq', 'blast', ['name' => 'June newsletter', 'status' => 'sent']);
		$this->objects->seed('blast-2', 'pipelinq', 'blast', ['name' => 'Other', 'status' => 'draft']);

		foreach (['d-1' => 'delivered', 'd-2' => 'opened', 'd-3' => 'bounced'] as $uuid => $status) {
			$this->objects->seed($uuid,
				'pipelinq',
				'blastDelivery',
				['blastId' => 'blast-1', 'status' => $status, 'contactId' => 'c-' . $uuid]
			);
		}

		$this->objects->seed(
			'd-other',
			'pipelinq',
			'blastDelivery',
			['blastId' => 'blast-2', 'status' => 'delivered', 'contactId' => 'c-other']
		);
	}//end seedDeliveries()

	/**
	 * Unauthenticated delivery listing is refused with 401.
	 *
	 * @return void
	 */
	public function testDeliveriesRequiresAuthentication(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->buildController()->deliveries(id: 'blast-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testDeliveriesRequiresAuthentication()

	/**
	 * A signed-in user without CRM rights cannot create a Blast, and nothing is stored.
	 *
	 * @return void
	 */
	public function testCreateIsRefusedForAnUnprivilegedCaller(): void {
		$this->signIn();
		$before = $this->objects->store;

		$response = $this->buildController(privileged: false)->create();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'Forbidden'], $response->getData());
		$this->assertSame($before, $this->objects->store);
	}//end testCreateIsRefusedForAnUnprivilegedCaller()

	/**
	 * GET /api/blasts/{id}/deliveries returns the SEEDED rows for that Blast
	 * only, inside the documented `{data, pagination}` envelope.
	 *
	 * @return void
	 */
	public function testDeliveriesReturnsTheSeededRowsScopedToTheBlast(): void {
		$this->signIn();
		$this->seedDeliveries();

		$response = $this->buildController()->deliveries(id: 'blast-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();

		$this->assertSame(['data', 'pagination'], array_keys($data));
		$this->assertCount(3, $data['data']);
		$this->assertSame(
			['delivered', 'opened', 'bounced'],
			array_column($data['data'], 'status')
		);
		foreach ($data['data'] as $row) {
			$this->assertSame('blast-1', $row['blastId']);
		}

		$this->assertSame(
			['page' => 1, 'limit' => 20, 'total' => 3, 'pages' => 1],
			$data['pagination']
		);
	}//end testDeliveriesReturnsTheSeededRowsScopedToTheBlast()

	/**
	 * Paging is applied server-side: page 2 with a page size of 2 returns the
	 * remaining row while `total` still reports the full count.
	 *
	 * @return void
	 */
	public function testDeliveriesPagesTheSeededRows(): void {
		$this->signIn();
		$this->seedDeliveries();

		$response = $this->buildController()->deliveries(id: 'blast-1', page: 2, limit: 2);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();

		$this->assertCount(1, $data['data']);
		$this->assertSame('bounced', $data['data'][0]['status']);
		$this->assertSame(
			['page' => 2, 'limit' => 2, 'total' => 3, 'pages' => 2],
			$data['pagination']
		);
	}//end testDeliveriesPagesTheSeededRows()

	/**
	 * A soft-deleted delivery must not be listed nor counted.
	 *
	 * @return void
	 */
	public function testDeliveriesExcludesSoftDeletedRowsFromDataAndTotal(): void {
		$this->signIn();
		$this->seedDeliveries();
		$this->objects->store['d-2']['_deleted'] = ['deleted' => '2026-06-01T00:00:00+00:00'];

		$response = $this->buildController()->deliveries(id: 'blast-1');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertCount(2, $data['data']);
		$this->assertSame(2, $data['pagination']['total']);
	}//end testDeliveriesExcludesSoftDeletedRowsFromDataAndTotal()

	/**
	 * An empty Blast id yields the documented empty envelope rather than the
	 * whole delivery table.
	 *
	 * @return void
	 */
	public function testDeliveriesWithAnEmptyIdReturnsAnEmptyEnvelope(): void {
		$this->signIn();
		$this->seedDeliveries();

		$response = $this->buildController()->deliveries(id: '');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([], $data['data']);
		$this->assertSame(0, $data['pagination']['total']);
	}//end testDeliveriesWithAnEmptyIdReturnsAnEmptyEnvelope()

	/**
	 * Unauthenticated attribution read is refused with 401.
	 *
	 * @return void
	 */
	public function testAttributionRequiresAuthentication(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->buildController()->attribution(id: 'blast-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testAttributionRequiresAuthentication()

	/**
	 * Unauthenticated performance read is refused with 401.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-attribution/specs/marketing-campaign-attribution/spec.md#requirement-campaign-performance-joins-site-sessions-to-a-blast
	 */
	public function testPerformanceRequiresAuthentication(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->buildController()->performance(id: 'blast-1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testPerformanceRequiresAuthentication()

	/**
	 * An unknown Blast yields a generic 404 on the performance read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-attribution/specs/marketing-campaign-attribution/spec.md#requirement-campaign-performance-joins-site-sessions-to-a-blast
	 */
	public function testPerformanceOnAnUnknownBlastReturnsNotFound(): void {
		$this->signIn();

		$response = $this->buildController()->performance(id: 'ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Not found'], $response->getData());
	}//end testPerformanceOnAnUnknownBlastReturnsNotFound()

	/**
	 * Sending or cancelling a Blast that does not exist answers 404, not 200.
	 *
	 * Found by the Newman reach collection: both routes answered 200 with
	 * status "not-found" in the body.
	 *
	 * @return void
	 */
	public function testSendAndCancelOnAnUnknownBlastReturnNotFound(): void {
		$this->signIn();

		$send = $this->buildController()->send(id: 'ghost');
		$this->assertSame(Http::STATUS_NOT_FOUND, $send->getStatus());
		$this->assertSame('not-found', $send->getData()['status']);

		$cancel = $this->buildController()->cancel(id: 'ghost');
		$this->assertSame(Http::STATUS_NOT_FOUND, $cancel->getStatus());
		$this->assertSame(['status' => 'not-found', 'cancelledDeliveries' => 0], $cancel->getData());
	}//end testSendAndCancelOnAnUnknownBlastReturnNotFound()

	/**
	 * With no `blast.traffic_portal` the read reports not connected and
	 * still carries the campaign slug and the attribution numbers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-attribution/specs/marketing-campaign-attribution/spec.md#requirement-campaign-performance-joins-site-sessions-to-a-blast
	 */
	public function testPerformanceReportsNoPortalForASeededBlast(): void {
		$this->signIn();
		$this->objects->store['blast-1'] = ['uuid' => 'blast-1', 'name' => 'Q4 gemeente outreach', 'totals' => ['opened' => 3]];

		$response = $this->buildController()->performance(id: 'blast-1', from: '2026-08-01', to: '2026-08-31');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('blast-1', $data['blastId']);
		$this->assertSame('q4-gemeente-outreach', $data['campaign']);
		$this->assertFalse($data['connected']);
		$this->assertSame('no_portal', $data['reason']);
		$this->assertNull($data['site']);
		$this->assertSame(['from' => '2026-08-01', 'to' => '2026-08-31'], $data['window']);
		$this->assertSame(3, $data['email']['opened']);
		$this->assertArrayHasKey('dealCount', $data['deals']);
	}//end testPerformanceReportsNoPortalForASeededBlast()

	/**
	 * The performance overview refuses an anonymous caller with 401 and a non-CRM user with 403.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function testPerformanceOverviewRefusesCallersWithoutTheCrmCapability(): void {
		$anonymous = $this->buildController()->performanceOverview();
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->getStatus());

		$this->signIn();
		$unprivileged = $this->buildController(privileged: false)->performanceOverview();
		$this->assertSame(Http::STATUS_FORBIDDEN, $unprivileged->getStatus());
	}//end testPerformanceOverviewRefusesCallersWithoutTheCrmCapability()

	/**
	 * The performance overview answers the seeded blasts of the period in one read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/blast-performance-endpoint/specs/marketing-campaign-attribution/spec.md#requirement-one-endpoint-answers-the-blast-performance-overview
	 */
	public function testPerformanceOverviewAnswersTheSeededBlastsOfThePeriod(): void {
		$this->signIn();
		$this->objects->seed('blast-a', 'pipelinq', 'blast', ['name' => 'Spring A', 'status' => 'sent', 'sentAt' => '2026-08-01T10:00:00Z', 'totals' => ['sent' => 1000, 'delivered' => 1000, 'opened' => 300, 'clicked' => 50]]);
		$this->objects->seed('blast-b', 'pipelinq', 'blast', ['name' => 'Spring B', 'status' => 'sent', 'sentAt' => '2026-08-01T10:00:00Z', 'abVariantOf' => 'blast-a', 'totals' => ['sent' => 1000, 'delivered' => 1000, 'opened' => 310, 'clicked' => 80]]);
		$this->objects->seed('blast-old', 'pipelinq', 'blast', ['name' => 'Winter', 'status' => 'sent', 'sentAt' => '2026-01-05T10:00:00Z', 'totals' => ['delivered' => 10]]);
		$this->objects->seed('al-1', 'pipelinq', 'attributionLink', ['blastId' => 'blast-b', 'dealId' => 'deal-1', 'attributedValue' => 1200]);
		$this->objects->seed('al-2', 'pipelinq', 'attributionLink', ['blastId' => 'blast-old', 'dealId' => 'deal-2', 'attributedValue' => 900]);

		$response = $this->buildController()->performanceOverview(from: '2026-08-01', to: '2026-08-31');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$ids = array_column($data['overview'], 'id');
		sort($ids);
		$this->assertSame(['blast-a', 'blast-b'], $ids);
		$this->assertCount(1, $data['abTests']);
		$this->assertSame('b', $data['abTests'][0]['higherVariant']);
		$this->assertTrue($data['abTests'][0]['final']);
		$this->assertSame(1, $data['attribution']['dealCount']);
		$this->assertSame(1200.0, $data['attribution']['attributedValue']);
		$this->assertSame(['blast-b'], array_column($data['attribution']['blasts'], 'id'));
	}//end testPerformanceOverviewAnswersTheSeededBlastsOfThePeriod()

	/**
	 * An unknown Blast yields a generic 404.
	 *
	 * @return void
	 */
	public function testAttributionOnAnUnknownBlastReturnsNotFound(): void {
		$this->signIn();

		$response = $this->buildController()->attribution(id: 'ghost');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Not found'], $response->getData());
	}//end testAttributionOnAnUnknownBlastReturnsNotFound()

	/**
	 * GET /api/blasts/{id}/attribution sums the SEEDED attribution links,
	 * de-duplicates the deal ids and scopes to the requested Blast.
	 *
	 * @return void
	 */
	public function testAttributionSumsTheSeededLinks(): void {
		$this->signIn();
		$this->seedDeliveries();

		$this->objects->seed(
			'al-1',
			'pipelinq',
			'attributionLink',
			['blastId' => 'blast-1', 'dealId' => 'deal-1', 'attributedValue' => 1500.5]
		);
		// Same deal seen twice — dealCount must not double-count it.
		$this->objects->seed(
			'al-2',
			'pipelinq',
			'attributionLink',
			['blastId' => 'blast-1', 'dealId' => 'deal-1', 'attributedValue' => 499.5]
		);
		$this->objects->seed(
			'al-3',
			'pipelinq',
			'attributionLink',
			['blastId' => 'blast-1', 'dealId' => 'deal-2', 'attributedValue' => 1000]
		);
		// Another Blast's link must not be counted.
		$this->objects->seed(
			'al-other',
			'pipelinq',
			'attributionLink',
			['blastId' => 'blast-2', 'dealId' => 'deal-9', 'attributedValue' => 99999]
		);

		$response = $this->buildController()->attribution(id: 'blast-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'blastId' => 'blast-1',
				'dealCount' => 2,
				'attributedValue' => 3000.0,
				'currency' => 'EUR',
			],
			$response->getData()
		);
	}//end testAttributionSumsTheSeededLinks()

	/**
	 * A Blast with no attribution links returns an explicit zero summary — the
	 * documented shape, not an empty body.
	 *
	 * @return void
	 */
	public function testAttributionReturnsAZeroSummaryWithoutLinks(): void {
		$this->signIn();
		$this->seedDeliveries();

		$response = $this->buildController()->attribution(id: 'blast-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			[
				'blastId' => 'blast-1',
				'dealCount' => 0,
				'attributedValue' => 0.0,
				'currency' => 'EUR',
			],
			$response->getData()
		);
	}//end testAttributionReturnsAZeroSummaryWithoutLinks()

	/**
	 * A soft-deleted attribution link must not be counted.
	 *
	 * @return void
	 */
	public function testAttributionExcludesSoftDeletedLinks(): void {
		$this->signIn();
		$this->seedDeliveries();
		$this->objects->seed(
			'al-1',
			'pipelinq',
			'attributionLink',
			['blastId' => 'blast-1', 'dealId' => 'deal-1', 'attributedValue' => 100.0]
		);
		$this->objects->seed(
			'al-deleted',
			'pipelinq',
			'attributionLink',
			[
				'blastId' => 'blast-1',
				'dealId' => 'deal-2',
				'attributedValue' => 900.0,
				'_deleted' => ['deleted' => '2026-06-01T00:00:00+00:00'],
			]
		);

		$response = $this->buildController()->attribution(id: 'blast-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(1, $response->getData()['dealCount']);
		$this->assertSame(100.0, $response->getData()['attributedValue']);
	}//end testAttributionExcludesSoftDeletedLinks()
	/**
	 * show and update: an unknown Blast is a generic 404, an unprivileged caller is refused,
	 * an empty name is a 400, and an incomplete create body is a 400 with the reason.
	 *
	 * @return void
	 */
	public function testShowUpdateAndCreateRefusals(): void {
		$this->signIn();
		$before = $this->objects->store;

		$show = $this->buildController()->show(id: 'ghost');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $show->getStatus());
		$this->assertSame(expected: ['error' => 'Not found'], actual: $show->getData());

		$forbidden = $this->buildController(privileged: false)->update(id: 'blast-1');
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $forbidden->getStatus());

		$noName = $this->buildController()->update(id: 'blast-1');
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $noName->getStatus());
		$this->assertSame(expected: ['error' => 'Invalid name'], actual: $noName->getData());

		$create = $this->buildController()->create();
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $create->getStatus());
		$this->assertIsString(actual: $create->getData()['error']);
		$this->assertSame(expected: $before, actual: $this->objects->store);
	}//end testShowUpdateAndCreateRefusals()
	/**
	 * show answers a seeded Blast; update renames it, and an unknown Blast is a 404.
	 *
	 * @return void
	 */
	public function testShowAndRenameASeededBlast(): void {
		$this->signIn();
		$this->objects->seed('blast-1', 'pipelinq', 'blast', ['name' => 'June newsletter', 'status' => 'draft']);

		$show = $this->buildController()->show(id: 'blast-1');
		$this->assertSame(expected: Http::STATUS_OK, actual: $show->getStatus());
		$this->assertSame(expected: 'June newsletter', actual: $show->getData()['name']);

		$ghost = $this->buildController(params: ['name' => 'Renamed'])->update(id: 'ghost');
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $ghost->getStatus());

		$renamed = $this->buildController(params: ['name' => '  July newsletter '])->update(id: 'blast-1');
		$this->assertSame(expected: Http::STATUS_OK, actual: $renamed->getStatus());
		$this->assertSame(expected: 'July newsletter', actual: $renamed->getData()['name']);
	}//end testShowAndRenameASeededBlast()

	/**
	 * Create answers 201 with a draft Blast, and takes `createdBy` from the session:
	 * a `createdBy` in the body is never read.
	 *
	 * @spec openspec/specs/marketing-api/spec.md#scenario-post-api-blasts-creates-new-blast-in-draft
	 * @spec openspec/specs/marketing-api/spec.md#scenario-user-identity-from-iusersession-only
	 *
	 * @return void
	 */
	public function testCreateAnswers201WithADraftBlastStampedWithTheSessionUser(): void {
		$this->signIn();
		$this->objects->seed('seg-1', 'pipelinq', 'segment', ['name' => 'Dutch contacts']);
		$this->objects->seed('tmpl-1', 'pipelinq', 'campaignTemplate', ['name' => 'Newsletter']);

		$response = $this->buildController(
			params: [
				'name' => 'June newsletter',
				'segmentId' => 'seg-1',
				'templateId' => 'tmpl-1',
				'channel' => 'email',
				'connectorSourceId' => 'src-1',
				'createdBy' => 'admin-user-id',
			]
		)->create();

		$this->assertSame(expected: Http::STATUS_CREATED, actual: $response->getStatus());
		$blast = $response->getData();
		$this->assertSame(expected: 'draft', actual: $blast['status']);
		$this->assertSame(expected: 'June newsletter', actual: $blast['name']);
		$this->assertSame(expected: 'operator-1', actual: $blast['createdBy']);
	}//end testCreateAnswers201WithADraftBlastStampedWithTheSessionUser()

	/**
	 * An unknown segmentId is a 400 with the generic "Invalid segment", and nothing is stored.
	 *
	 * @spec openspec/specs/marketing-api/spec.md#scenario-error-responses-use-generic-messages
	 *
	 * @return void
	 */
	public function testCreateWithAnInvalidSegmentIsAGeneric400(): void {
		$this->signIn();
		$before = $this->objects->store;

		$response = $this->buildController(
			params: ['name' => 'June', 'segmentId' => 'ghost', 'templateId' => 'tmpl-1', 'channel' => 'email']
		)->create();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Invalid segment'], actual: $response->getData());
		$this->assertSame(expected: $before, actual: $this->objects->store);
	}//end testCreateWithAnInvalidSegmentIsAGeneric400()

	/**
	 * The list answers `data[]` plus a `pagination` object, and a status filter keeps only matching Blasts.
	 *
	 * @spec openspec/specs/marketing-api/spec.md#scenario-get-api-blasts-returns-paginated-list-with-filters
	 *
	 * @return void
	 */
	public function testIndexFiltersByStatusAndReturnsAPaginatedEnvelope(): void {
		$this->signIn();
		$this->objects->seed('blast-1', 'pipelinq', 'blast', ['name' => 'June', 'status' => 'sent']);
		$this->objects->seed('blast-2', 'pipelinq', 'blast', ['name' => 'July', 'status' => 'draft']);
		$this->objects->seed('blast-3', 'pipelinq', 'blast', ['name' => 'August', 'status' => 'sent']);

		$response = $this->buildController()->index(status: 'sent', page: 1, limit: 20);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$envelope = $response->getData();
		$this->assertArrayHasKey(key: 'pagination', array: $envelope);
		$names = array_column($envelope['data'], 'name');
		sort($names);
		$this->assertSame(expected: ['August', 'June'], actual: $names);
		$this->assertSame(expected: ['sent'], actual: array_values(array_unique(array_column($envelope['data'], 'status'))));
	}//end testIndexFiltersByStatusAndReturnsAPaginatedEnvelope()
}//end class
