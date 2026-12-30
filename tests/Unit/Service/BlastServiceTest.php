<?php

/**
 * Unit tests for BlastService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/changes/marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ArticleService;
use OCA\Pipelinq\Service\BlastService;
use OCA\Pipelinq\Service\Marketing\MailTransportService;
use OCA\Pipelinq\Service\Marketing\PhysicalAddressRenderer;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SegmentService;
use OCA\Pipelinq\Tests\Unit\Support\FakeSlugResolver;
use OCP\IAppConfig;
use OCP\Mail\IMailer;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for BlastService — A/B split determinism, send orchestration,
 * rate-limit resolution, and totals roll-up.
 *
 * @spec openspec/changes/marketing-segmentation-and-blast-04-blast-attribution-services/tasks.md#task-2.3
 */
class BlastServiceTest extends TestCase {

	private ContainerInterface $container;

	private IAppConfig $appConfig;

	private SegmentService $segmentService;

	private LoggerInterface $logger;

	private IMailer $mailer;

	private object $objectService;

	/**
	 * Service under test, instantiated in setUp().
	 *
	 * @var BlastService
	 */
	private BlastService $service;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->segmentService = $this->createMock(SegmentService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->mailer = $this->createMock(IMailer::class);

		$this->objectService = new class {

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @var array<string, array<string, mixed>>
			 */
			public array $store = [];

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $deliveries = [];

			/**
			 * Mock find() — returns a stored blast or a delivery by id.
			 *
			 * @param string $id Identifier.
			 * @param mixed $register Register slug.
			 * @param mixed $schema Schema slug.
			 *
			 * @return array<string, mixed>|null Payload or null.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				return ($this->store[$id] ?? null);
			}//end find()

			/**
			 * Every config `findAll()` was handed, newest last.
			 *
			 * Recorded so a test can assert what was pushed DOWN to
			 * OpenRegister rather than only what came back: an ordering that
			 * never leaves the service is invisible to a result-shaped
			 * assertion, because the fake returns rows in insertion order
			 * either way.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $findAllConfigs = [];

			/**
			 * Mock findAll() — mirrors the real OR ObjectService signature
			 * (single $config array) and returns delivery rows filtered by
			 * blastId and optional status / contactId, honouring limit/offset.
			 *
			 * @param array<string, mixed> $config Configuration with `filters`,
			 *                                     `limit`, `offset`.
			 *
			 * @return array<int, array<string, mixed>> Rows.
			 */
			public function findAll(array $config = []): array {
				$this->findAllConfigs[] = $config;
				$out = $this->matchDeliveries(filters: ($config['filters'] ?? []));

				$offset = (int)($config['offset'] ?? 0);
				$limit = $config['limit'] ?? null;
				if ($offset > 0 || $limit !== null) {
					$out = array_slice($out, $offset, $limit);
				}

				return $out;
			}//end findAll()

			/**
			 * Mock count() — counts the rows the matching findAll would return,
			 * ignoring limit/offset.
			 *
			 * @param array<string, mixed> $config Configuration with `filters`.
			 *
			 * @return int
			 */
			public function count(array $config = []): int {
				return count($this->matchDeliveries(filters: ($config['filters'] ?? [])));
			}//end count()

			/**
			 * Filter the in-memory delivery rows by the given field filters,
			 * ignoring the OR metadata keys register/schema.
			 *
			 * @param array<string, mixed> $filters Filter map.
			 *
			 * @return array<int, array<string, mixed>> Matching rows.
			 */
			private function matchDeliveries(array $filters): array {
				unset($filters['register'], $filters['schema']);
				$out = [];
				foreach ($this->deliveries as $delivery) {
					foreach ($filters as $k => $v) {
						if (($delivery[$k] ?? null) !== $v) {
							continue 2;
						}
					}

					$out[] = $delivery;
				}

				return $out;
			}//end matchDeliveries()

			/**
			 * Mock saveObject() — records the saved payload + writes it
			 * back to the in-memory store keyed by id.
			 *
			 * @param array $object Payload.
			 * @param mixed $register Register.
			 * @param mixed $schema Schema.
			 * @param string|null $uuid Existing id.
			 *
			 * @return array<string, mixed> The saved payload.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ($uuid === null || $uuid === '') {
					$uuid = ('saved-' . count($this->saved));
				}

				$object['uuid'] = $uuid;
				$this->saved[] = $object;
				$this->store[$uuid] = $object;
				return $object;
			}//end saveObject()
		};

		$this->container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $this->objectService;
				}

				// ComplianceService and OpenConnector's CallService intentionally
				// absent — BlastService should fall back to the closed-fail path.
				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '50',
					default => $default,
				};
			}
		);

		$this->service = $this->buildService($this->container, $this->appConfig);
	}//end setUp()

	/**
	 * Build a BlastService wired to a real MailTransportService over the
	 * given (test-local) container/appConfig — mirrors production wiring so
	 * the dispatch/send-path tests below exercise the real resolution +
	 * dispatch logic rather than a stubbed collaborator.
	 *
	 * @param ContainerInterface $container The container to resolve through.
	 * @param IAppConfig $appConfig The app config to read from.
	 *
	 * @return BlastService
	 */
	private function buildService(ContainerInterface $container, IAppConfig $appConfig): BlastService {
		$mailTransportService = new MailTransportService($container, $appConfig, $this->mailer, $this->createMock(ArticleService::class), FakeSlugResolver::connectorRegister(), $this->logger, new PhysicalAddressRenderer(), new \OCA\Pipelinq\Service\Marketing\RecipientNameReader($container, $appConfig, new \Psr\Log\NullLogger(), new \OCA\Pipelinq\Service\RegisterResolverService($appConfig)), new RegisterResolverService($appConfig));
		return new BlastService($container, $appConfig, $this->segmentService, $mailTransportService, $this->logger, new RegisterResolverService(appConfig: $appConfig));
	}//end buildService()

	/**
	 * Build a fake CallLog-shaped object mirroring the real
	 * `OCA\OpenConnector\Service\CallService::call()` return contract — an
	 * OpenRegister `ObjectEntity` exposing `getObject()` with `statusCode`
	 * and a `response.body` (UTF-8 JSON string).
	 *
	 * @param int $statusCode HTTP status code to report.
	 * @param array<string, mixed>|null $bodyJson JSON-decodable response
	 *                                            body, or null for an empty body.
	 *
	 * @return object Fake CallLog entity.
	 */
	public static function fakeCallLog(int $statusCode, ?array $bodyJson): object {
		$body = '';
		if ($bodyJson !== null) {
			$body = (string)json_encode($bodyJson);
		}

		return new class ($statusCode, $body) {

			public function __construct(private int $statusCode, private string $body) {
			}//end __construct()

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return [
					'statusCode' => $this->statusCode,
					'response' => [
						'statusCode' => $this->statusCode,
						'body' => $this->body,
						'encoding' => 'UTF-8',
					],
				];
			}//end getObject()
		};
	}//end fakeCallLog()

	/**
	 * variantFor returns "A" when abSplitPercent is null or out-of-range.
	 *
	 * @return void
	 */
	public function testVariantForNoSplitReturnsA(): void {
		$this->assertSame('A', $this->service->variantFor('contact-1', null));
		$this->assertSame('A', $this->service->variantFor('contact-1', 0));
		$this->assertSame('A', $this->service->variantFor('contact-1', 101));
	}//end testVariantForNoSplitReturnsA()

	/**
	 * variantFor is deterministic: same input → same output across calls.
	 *
	 * @return void
	 */
	public function testVariantForIsDeterministicPerContact(): void {
		$first = $this->service->variantFor('contact-deterministic-1', 50);
		$second = $this->service->variantFor('contact-deterministic-1', 50);
		$third = $this->service->variantFor('contact-deterministic-1', 50);
		$this->assertSame($first, $second);
		$this->assertSame($second, $third);
	}//end testVariantForIsDeterministicPerContact()

	/**
	 * A contact lands in variant B exactly when its bucket (crc32 of the id, modulo 100)
	 * is strictly below the split, so the boundary decides and the same contact never flips.
	 *
	 * Buckets: contact-40 is 0, contact-55 is 10, contact-143 is 99.
	 *
	 * @return void
	 */
	public function testVariantForFollowsTheBucketAgainstTheSplit(): void {
		$this->assertSame('B', $this->service->variantFor('contact-40', 1));
		$this->assertSame('A', $this->service->variantFor('contact-55', 10));
		$this->assertSame('B', $this->service->variantFor('contact-55', 11));
		$this->assertSame('A', $this->service->variantFor('contact-143', 99));
		$this->assertSame('B', $this->service->variantFor('contact-143', 100));
		$this->assertSame('A', $this->service->variantFor('contact-143', 50));
	}//end testVariantForFollowsTheBucketAgainstTheSplit()

	/**
	 * variantFor approximates the requested split percentage across a
	 * large synthetic contact-id population (the spec demands ~2,000/4,000
	 * per variant at 50%; we permit a 10-point tolerance to stay
	 * deterministic without flake).
	 *
	 * @return void
	 */
	public function testVariantForApproximatesRequestedSplit(): void {
		$bCount = 0;
		$size = 4000;
		for ($i = 0; $i < $size; $i++) {
			if ($this->service->variantFor('contact-' . $i, 50) === 'B') {
				$bCount++;
			}
		}

		$percent = ($bCount * 100.0 / $size);
		$this->assertGreaterThan(40.0, $percent, 'B share should be > 40% for a 50/50 split');
		$this->assertLessThan(60.0, $percent, 'B share should be < 60% for a 50/50 split');
	}//end testVariantForApproximatesRequestedSplit()

	/**
	 * sliceMembersForAb routes members to the correct Blast id per
	 * variant assignment.
	 *
	 * @return void
	 */
	public function testSliceMembersForAbRoutesByVariant(): void {
		$members = [
			['contactId' => 'contact-1', 'email' => 'a@example.test'],
			['contactId' => 'contact-2', 'email' => 'b@example.test'],
			['contactId' => 'contact-3', 'email' => 'c@example.test'],
		];
		$sliced = $this->service->sliceMembersForAb($members, 50, 'parent-blast', 'child-blast');
		$this->assertCount(3, $sliced);
		foreach ($sliced as $row) {
			$expected = $this->service->variantFor($row['member']['contactId'], 50) === 'B' ? 'child-blast' : 'parent-blast';
			$this->assertSame($expected, $row['blastId']);
		}
	}//end testSliceMembersForAbRoutesByVariant()

	/**
	 * sliceMembersForAb sends everyone to the parent blast when no split
	 * is configured.
	 *
	 * @return void
	 */
	public function testSliceMembersForAbSendsAllToParentWithoutSplit(): void {
		$members = [
			['contactId' => 'contact-1', 'email' => 'a@example.test'],
			['contactId' => 'contact-2', 'email' => 'b@example.test'],
		];
		$sliced = $this->service->sliceMembersForAb($members, null, 'parent-blast', null);
		foreach ($sliced as $row) {
			$this->assertSame('parent-blast', $row['blastId']);
			$this->assertSame('A', $row['variant']);
		}
	}//end testSliceMembersForAbSendsAllToParentWithoutSplit()

	/**
	 * sendBlast skips and stays in draft when ComplianceService is
	 * unavailable — fail-closed default (no recipient is treated as
	 * having lawful basis).
	 *
	 * @spec openspec/specs/marketing-compliance/spec.md#scenario-send-blocked-with-missing-consent-list
	 *
	 * @return void
	 */
	public function testSendBlastFailsClosedWhenComplianceUnavailable(): void {
		$blast = [
			'uuid' => 'blast-1',
			'name' => 'Q4',
			'segmentId' => 'seg-1',
			'templateId' => 'tmpl-1',
			'channel' => 'email',
			'status' => 'draft',
		];
		$this->objectService->store['blast-1'] = $blast;
		$this->segmentService->method('getMembersForBlast')->willReturn(
			[
				['contactId' => 'c1', 'email' => 'c1@example.test'],
			]
		);

		$summary = $this->service->sendBlast('blast-1', false);
		$this->assertSame('skipped-no-consent', $summary['status']);
		$this->assertSame(0, $summary['queued']);
		$this->assertSame(1, $summary['skippedNoConsent']);
		$this->assertSame('draft', $this->objectService->store['blast-1']['status'], 'a blocked send leaves the Blast in draft');
	}//end testSendBlastFailsClosedWhenComplianceUnavailable()

	/**
	 * sendBlast refuses to queue when the Blast is not in `draft`.
	 *
	 * @return void
	 */
	public function testSendBlastRejectsNonDraftStatus(): void {
		$blast = [
			'uuid' => 'blast-sent',
			'segmentId' => 'seg-1',
			'templateId' => 'tmpl-1',
			'channel' => 'email',
			'status' => 'sent',
		];
		$this->objectService->store['blast-sent'] = $blast;
		$summary = $this->service->sendBlast('blast-sent', false);
		$this->assertSame('not-draft-sent', $summary['status']);
		$this->assertSame(0, $summary['queued']);
	}//end testSendBlastRejectsNonDraftStatus()

	/**
	 * sendBlast reports `not-found` when the Blast does not exist.
	 *
	 * @return void
	 */
	public function testSendBlastReportsNotFound(): void {
		$summary = $this->service->sendBlast('missing', false);
		$this->assertSame('not-found', $summary['status']);
	}//end testSendBlastReportsNotFound()

	/**
	 * sendBlast refuses a Blast that names neither a Segment nor a mailing
	 * list, and queues nothing. The guard sits ahead of audience resolution,
	 * so a Blast with no audience never reaches the compliance check.
	 *
	 * @spec openspec/specs/marketing-blast/spec.md#a-blast-with-no-audience-is-refused
	 *
	 * @return void
	 */
	public function testSendBlastWithoutAudienceIsRefused(): void {
		$this->objectService->store['blast-no-audience'] = [
			'uuid' => 'blast-no-audience',
			'segmentId' => '',
			'listId' => '',
			'templateId' => 'tmpl-1',
			'channel' => 'email',
			'status' => 'draft',
		];

		$summary = $this->service->sendBlast('blast-no-audience', false);

		$this->assertSame('no-audience', $summary['status']);
		$this->assertSame(0, $summary['queued']);
		$this->assertSame([], $this->objectService->deliveries);
	}//end testSendBlastWithoutAudienceIsRefused()

	/**
	 * updateBlastTotals recounts delivery statuses into the Blast totals
	 * map matching the schema's keys.
	 *
	 * @return void
	 */
	public function testUpdateBlastTotalsRecountsByStatus(): void {
		$blast = [
			'uuid' => 'blast-2',
			'segmentId' => 'seg-1',
			'channel' => 'email',
			'status' => 'sending',
			'totals' => [],
		];
		$this->objectService->store['blast-2'] = $blast;
		$this->objectService->deliveries = [
			['uuid' => 'd1', 'blastId' => 'blast-2', 'status' => 'sent'],
			['uuid' => 'd2', 'blastId' => 'blast-2', 'status' => 'sent'],
			['uuid' => 'd3', 'blastId' => 'blast-2', 'status' => 'delivered'],
			['uuid' => 'd4', 'blastId' => 'blast-2', 'status' => 'bounced'],
			['uuid' => 'd5', 'blastId' => 'other', 'status' => 'sent'],
		];

		$this->service->updateBlastTotals('blast-2');

		$persisted = end($this->objectService->saved);
		$this->assertIsArray($persisted);
		$this->assertSame(2, $persisted['totals']['sent']);
		$this->assertSame(1, $persisted['totals']['delivered']);
		$this->assertSame(1, $persisted['totals']['bounced']);
		$this->assertSame(0, $persisted['totals']['opened']);
		$this->assertSame(expected: 'sent', actual: $persisted['status'], message: 'no delivery is queued any more, so the mailing is sent');
	}//end testUpdateBlastTotalsRecountsByStatus()

	/**
	 * A sending blast stays sending while a delivery is queued or none was made,
	 * reads failed when every delivery failed, and a blast that is not sending
	 * keeps its status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	public function testUpdateBlastTotalsSettlesASendingBlast(): void {
		$cases = [
			'still queued' => ['sending', [['status' => 'sent'], ['status' => 'queued']], 'sending'],
			'nothing made yet' => ['sending', [], 'sending'],
			'all failed' => ['sending', [['status' => 'failed'], ['status' => 'failed']], 'failed'],
			'one went out' => ['sending', [['status' => 'failed'], ['status' => 'bounced']], 'sent'],
			'paused' => ['paused', [['status' => 'sent']], 'paused'],
		];

		foreach ($cases as $name => [$status, $rows, $expected]) {
			$this->objectService->store['blast-s'] = ['uuid' => 'blast-s', 'status' => $status, 'totals' => []];
			$this->objectService->deliveries = array_map(
				static fn (array $row, int $i): array => ($row + ['uuid' => 'd'.$i, 'blastId' => 'blast-s']),
				$rows,
				array_keys($rows)
			);

			$this->service->updateBlastTotals('blast-s');

			$persisted = end($this->objectService->saved);
			$this->assertSame(expected: $expected, actual: $persisted['status'], message: $name);
		}
	}//end testUpdateBlastTotalsSettlesASendingBlast()

	/**
	 * transitionQueuedDeliveries flips queued rows for a contact to
	 * `unsubscribed-before-send` without touching non-queued rows.
	 *
	 * @return void
	 */
	public function testTransitionQueuedDeliveriesFlipsOnlyQueuedRows(): void {
		$blast = [
			'uuid' => 'blast-3',
			'segmentId' => 'seg-1',
			'channel' => 'email',
			'status' => 'sending',
		];
		$this->objectService->store['blast-3'] = $blast;
		$this->objectService->deliveries = [
			['uuid' => 'd1', 'blastId' => 'blast-3', 'contactId' => 'c1', 'status' => 'queued'],
			['uuid' => 'd2', 'blastId' => 'blast-3', 'contactId' => 'c1', 'status' => 'sent'],
			['uuid' => 'd3', 'blastId' => 'blast-3', 'contactId' => 'c2', 'status' => 'queued'],
		];

		$this->service->transitionQueuedDeliveries('c1', 'blast-3');

		$statusForD1 = null;
		$statusForD2 = null;
		$statusForD3 = null;
		foreach ($this->objectService->saved as $row) {
			if ($row['uuid'] === 'd1') {
				$statusForD1 = $row['status'];
			}

			if ($row['uuid'] === 'd2') {
				$statusForD2 = $row['status'];
			}

			if ($row['uuid'] === 'd3') {
				$statusForD3 = $row['status'];
			}
		}

		$this->assertSame('unsubscribed-before-send', $statusForD1);
		$this->assertNull($statusForD2, 'sent rows must not be touched');
		$this->assertNull($statusForD3, 'other contact rows must not be touched');
	}//end testTransitionQueuedDeliveriesFlipsOnlyQueuedRows()

	/**
	 * createAbVariant clones name+segmentId+templateId, sets
	 * abVariantOf=parent, and defaults the name suffix to "(Variant B)".
	 *
	 * @return void
	 */
	public function testCreateAbVariantClonesParent(): void {
		$parent = [
			'uuid' => 'blast-parent',
			'name' => 'Q4 Gemeente',
			'segmentId' => 'seg-1',
			'templateId' => 'tmpl-1',
			'channel' => 'email',
			'connectorSourceId' => 'oc-source-1',
			'createdBy' => 'admin',
		];
		$this->objectService->store['blast-parent'] = $parent;

		$childId = $this->service->createAbVariant('blast-parent', []);
		$this->assertNotSame('', $childId);

		$child = end($this->objectService->saved);
		$this->assertSame('seg-1', $child['segmentId']);
		$this->assertSame('tmpl-1', $child['templateId']);
		$this->assertSame('email', $child['channel']);
		$this->assertSame('blast-parent', $child['abVariantOf']);
		$this->assertStringContainsString('Variant B', $child['name']);
	}//end testCreateAbVariantClonesParent()

	/**
	 * createAbVariant honours an override template id, name, and suffix
	 * supplied via the variantData payload — the child blast carries the
	 * overrides verbatim.
	 *
	 * @return void
	 */
	public function testCreateAbVariantHonoursOverrides(): void {
		$this->objectService->store['blast-parent2'] = [
			'uuid' => 'blast-parent2',
			'name' => 'Q4 Gemeente',
			'segmentId' => 'seg-1',
			'templateId' => 'tmpl-1',
			'channel' => 'email',
			'connectorSourceId' => 'oc-source-1',
		];
		$childId = $this->service->createAbVariant(
			'blast-parent2',
			['templateId' => 'tmpl-2', 'name' => 'Q4 Gemeente — Variant B (override)'],
		);
		$this->assertNotSame('', $childId);

		$child = end($this->objectService->saved);
		$this->assertSame('tmpl-2', $child['templateId']);
		$this->assertSame('Q4 Gemeente — Variant B (override)', $child['name']);
		$this->assertSame('blast-parent2', $child['abVariantOf']);
	}//end testCreateAbVariantHonoursOverrides()

	/**
	 * A parent read back without a uuid is still named as the variant's parent, by the id it was asked by.
	 *
	 * @return void
	 */
	public function testCreateAbVariantNamesParentByRequestedIdWhenItHasNoUuid(): void {
		$this->objectService->store['blast-parent3'] = [
			'name' => 'Q1 Gemeente',
			'segmentId' => 'seg-3',
			'templateId' => 'tmpl-3',
		];

		$childId = $this->service->createAbVariant('blast-parent3', []);
		$this->assertNotSame('', $childId);

		$child = end($this->objectService->saved);
		$this->assertSame('blast-parent3', $child['abVariantOf']);
		$this->assertSame('Q1 Gemeente (Variant B)', $child['name']);
		$this->assertSame('draft', $child['status']);
	}//end testCreateAbVariantNamesParentByRequestedIdWhenItHasNoUuid()

	/**
	 * Slice 09 — sendBlast with a wired ComplianceService queues compliant
	 * BlastDeliveries and skips non-compliant ones; the Blast transitions
	 * draft → sending.
	 *
	 * @return void
	 */
	public function testSendBlastQueuesCompliantSkipsNonCompliant(): void {
		$blast = [
			'uuid' => 'blast-q4',
			'name' => 'Q4 Outreach',
			'segmentId' => 'seg-q4',
			'templateId' => 'tmpl-q4',
			'channel' => 'email',
			'status' => 'draft',
		];
		$this->objectService->store['blast-q4'] = $blast;

		$this->segmentService->method('getMembersForBlast')->willReturn(
			[
				['contactId' => 'c-yes', 'email' => 'yes@example.test'],
				['contactId' => 'c-no',  'email' => 'no@example.test'],
			]
		);

		// Wire a ComplianceService stub via the container — c-no is in
		// the missingConsent list, c-yes passes.
		$compliance = new class {
			public function checkSegmentCompliance(string $segmentId, string $channel): array {
				return [
					'compliant' => false,
					'missingConsent' => ['c-no'],
					'missingCount' => 1,
				];
			}//end checkSegmentCompliance()
		};
		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($compliance, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\Pipelinq\\Service\\ComplianceService') {
					return $compliance;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);
		$this->service = $this->buildService($this->container, $this->appConfig);

		$summary = $this->service->sendBlast('blast-q4', false);

		$this->assertSame('queued', $summary['status']);
		$this->assertSame(1, $summary['queued']);
		$this->assertSame(1, $summary['skippedNoConsent']);
		$this->assertSame(1, $summary['variantA']);
		$this->assertSame(0, $summary['variantB']);

		// The one queued delivery row carries the compliant contact id.
		$deliveryRows = array_filter($this->objectService->saved,
			fn (array $row) => ($row['status'] ?? null) === 'queued',
		);
		$this->assertCount(1, $deliveryRows);
		$deliveryRow = array_values($deliveryRows)[0];
		$this->assertSame('c-yes', $deliveryRow['contactId']);

		// Blast transitioned to sending.
		$blastSaves = array_filter($this->objectService->saved,
			fn (array $row) => ($row['uuid'] ?? null) === 'blast-q4',
		);
		$finalBlast = end($blastSaves);
		$this->assertSame('sending', $finalBlast['status']);

		// The left-out contact is stored on the blast, for the consent tile.
		$this->assertSame(1, $finalBlast['skippedNoConsent']);
		$this->assertSame(0, $finalBlast['skippedSuppressed']);
	}//end testSendBlastQueuesCompliantSkipsNonCompliant()

	/**
	 * Send a draft blast through a ComplianceService that passes everyone.
	 *
	 * @param array<string, mixed> $blast The stored blast.
	 *
	 * @return array<string, mixed> The last saved state of the blast.
	 */
	private function sendCompliant(array $blast): array {
		$this->objectService->store[(string)$blast['uuid']] = $blast;
		$this->segmentService->method('getMembersForBlast')->willReturn(
			[['contactId' => 'c-yes', 'email' => 'yes@example.test']]
		);
		$compliance = new class {
			public function checkSegmentCompliance(string $segmentId, string $channel): array {
				return ['compliant' => true, 'missingConsent' => [], 'missingCount' => 0];
			}//end checkSegmentCompliance()
		};
		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($compliance, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\Pipelinq\\Service\\ComplianceService') {
					return $compliance;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);
		$this->service = $this->buildService($this->container, $this->appConfig);

		$this->service->sendBlast((string)$blast['uuid'], false);

		$blastSaves = array_values(
			array_filter($this->objectService->saved, fn (array $row) => ($row['uuid'] ?? null) === $blast['uuid'])
		);

		return end($blastSaves);
	}//end sendCompliant()

	/**
	 * A blast that starts sending keeps the template's subject and bodies, so a
	 * later template change does not change what it shows it sent (REQ-MMT-004).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-004
	 */
	public function testSendingBlastKeepsTheContentItIsSentWith(): void {
		$this->objectService->store['tmpl-oct'] = [
			'uuid' => 'tmpl-oct',
			'subject' => 'October news',
			'bodyHtml' => '<p>Hello {{preferredName}}</p>',
			'bodyText' => 'Hello {{preferredName}}',
		];

		$final = $this->sendCompliant(
			[
				'uuid' => 'blast-oct',
				'name' => 'October newsletter',
				'segmentId' => 'seg-1',
				'templateId' => 'tmpl-oct',
				'channel' => 'email',
				'status' => 'draft',
			]
		);

		$this->assertSame('sending', $final['status']);
		$this->assertSame('October news', $final['sentSubject']);
		$this->assertSame('<p>Hello {{preferredName}}</p>', $final['sentHtml']);
		$this->assertSame('Hello {{preferredName}}', $final['sentText']);

		// The template changes afterwards; the blast's record does not.
		$this->objectService->store['tmpl-oct']['subject'] = 'Changed subject';
		$this->assertSame('October news', $this->objectService->store['blast-oct']['sentSubject']);
	}//end testSendingBlastKeepsTheContentItIsSentWith()

	/**
	 * OpenRegister answers every declared property, an empty one as null. A
	 * blast read back with `sentSubject`, `sentHtml` and `sentText` null still
	 * takes the template's content when it starts sending (found live: no blast
	 * ever kept its content).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-marketing-mail-templates/tasks.md#task-2.7
	 */
	public function testABlastWithEmptySnapshotFieldsTakesTheTemplatesContent(): void {
		$this->objectService->store['tmpl-nov'] = [
			'uuid' => 'tmpl-nov',
			'subject' => 'November news',
			'bodyHtml' => '<p>Hello</p>',
			'bodyText' => 'Hello',
		];

		$final = $this->sendCompliant(
			blast: [
				'uuid' => 'blast-nov',
				'name' => 'November newsletter',
				'segmentId' => 'seg-1',
				'templateId' => 'tmpl-nov',
				'channel' => 'email',
				'status' => 'draft',
				'sentSubject' => null,
				'sentHtml' => null,
				'sentText' => null,
			]
		);

		$this->assertSame(expected: 'November news', actual: $final['sentSubject']);
		$this->assertSame(expected: '<p>Hello</p>', actual: $final['sentHtml']);
		$this->assertSame(expected: 'Hello', actual: $final['sentText']);
	}//end testABlastWithEmptySnapshotFieldsTakesTheTemplatesContent()

	/**
	 * A snapshot already on the blast is never overwritten by the current template.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/marketing-mail-templates/spec.md#REQ-MMT-004
	 */
	public function testAnExistingSnapshotIsKept(): void {
		$this->objectService->store['tmpl-oct'] = ['uuid' => 'tmpl-oct', 'subject' => 'New subject', 'bodyHtml' => '<p>new</p>', 'bodyText' => 'new'];

		$final = $this->sendCompliant(
			[
				'uuid' => 'blast-old',
				'name' => 'Resent',
				'segmentId' => 'seg-1',
				'templateId' => 'tmpl-oct',
				'channel' => 'email',
				'status' => 'draft',
				'sentSubject' => 'Original subject',
				'sentHtml' => '<p>original</p>',
				'sentText' => 'original',
			]
		);

		$this->assertSame('Original subject', $final['sentSubject']);
		$this->assertSame('<p>original</p>', $final['sentHtml']);
	}//end testAnExistingSnapshotIsKept()

	/**
	 * Without a readable template the blast still sends, with no snapshot invented.
	 *
	 * @return void
	 */
	public function testAMissingTemplateLeavesNoSnapshot(): void {
		$final = $this->sendCompliant(
			[
				'uuid' => 'blast-x',
				'name' => 'No template',
				'segmentId' => 'seg-1',
				'templateId' => 'tmpl-gone',
				'channel' => 'email',
				'status' => 'draft',
			]
		);

		$this->assertSame('sending', $final['status']);
		$this->assertArrayNotHasKey('sentSubject', $final);
	}//end testAMissingTemplateLeavesNoSnapshot()

	/**
	 * Slice 09 — sendBlast with abSplitPercent set on the parent creates
	 * the variant-B child Blast and persists deliveries against both
	 * blasts.
	 *
	 * @return void
	 */
	public function testSendBlastCreatesVariantChildOnAbSplit(): void {
		$blast = [
			'uuid' => 'blast-ab',
			'name' => 'A/B Trial',
			'segmentId' => 'seg-ab',
			'templateId' => 'tmpl-ab',
			'channel' => 'email',
			'status' => 'draft',
			'abSplitPercent' => 50,
		];
		$this->objectService->store['blast-ab'] = $blast;

		// 6 deterministic contact ids — at 50% some land in A, some in B.
		$members = [];
		for ($i = 1; $i <= 6; $i++) {
			$members[] = ['contactId' => 'ab-' . $i, 'email' => 'ab' . $i . '@example.test'];
		}

		$this->segmentService->method('getMembersForBlast')->willReturn($members);

		$compliance = new class {
			public function checkSegmentCompliance(string $segmentId, string $channel): array {
				return ['compliant' => true, 'missingConsent' => [], 'missingCount' => 0];
			}//end checkSegmentCompliance()
		};
		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($compliance, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\Pipelinq\\Service\\ComplianceService') {
					return $compliance;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);
		$this->service = $this->buildService($this->container, $this->appConfig);

		$summary = $this->service->sendBlast('blast-ab', false);

		$this->assertSame('queued', $summary['status']);
		$this->assertSame(6, $summary['queued']);
		$this->assertNotNull($summary['variantBlastId']);
		$this->assertGreaterThan(0, $summary['variantA']);
		$this->assertGreaterThan(0, $summary['variantB']);

		// Variant child Blast was created with abVariantOf = parent id.
		$variantId = $summary['variantBlastId'];
		$variantRow = array_values(
			array_filter($this->objectService->saved,
				fn (array $row) => ($row['uuid'] ?? null) === $variantId && isset($row['abVariantOf']),
			)
		);
		$this->assertNotEmpty($variantRow);
		$this->assertSame('blast-ab', $variantRow[0]['abVariantOf']);
	}//end testSendBlastCreatesVariantChildOnAbSplit()

	/**
	 * Slice 09 — dispatchBlastDeliveries POSTs to the resolved openconnector
	 * Source via `CallService::call()` exactly once per queued delivery,
	 * flips each row to `sent` with a providerId, and respects the
	 * rate-limit derived from the source's `rateLimitLimit`/`rateLimitWindow`
	 * (source value < caller → throttle helper invoked at least once between
	 * batches).
	 *
	 * @return void
	 */
	public function testDispatchBlastDeliveriesCallsOpenconnectorAndRespectsRateLimit(): void {
		$blast = [
			'uuid' => 'blast-dispatch',
			'segmentId' => 'seg-d',
			'templateId' => 'tmpl-d',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-x',
		];
		$template = [
			'uuid' => 'tmpl-d',
			'subject' => 'Hi {{contactId}}',
			'bodyHtml' => '<p>{{email}}</p>',
			'bodyText' => 'Hello {{email}}',
			'senderName' => 'Pipelinq',
			'senderEmail' => 'pipelinq@example.test',
		];
		$this->objectService->store['blast-dispatch'] = $blast;
		$this->objectService->store['tmpl-d'] = $template;
		// Source's rate limit is intentionally lower (1 msg/s) than the
		// caller-supplied rate (100/s) so the source config wins.
		$this->objectService->store['oc-source-x'] = [
			'uuid' => 'oc-source-x',
			'rateLimitLimit' => 1,
			'rateLimitWindow' => 1,
		];
		$this->objectService->deliveries = [
			['uuid' => 'dx-1', 'blastId' => 'blast-dispatch', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
			['uuid' => 'dx-2', 'blastId' => 'blast-dispatch', 'contactId' => 'c2', 'email' => 'c2@example.test', 'status' => 'queued'],
			['uuid' => 'dx-3', 'blastId' => 'blast-dispatch', 'contactId' => 'c3', 'email' => 'c3@example.test', 'status' => 'queued'],
		];
		// Tighten batch size to 2 so two batches run — the throttle hook
		// fires between them.
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '2',
					default => $default,
				};
			}
		);

		$callService = new class {

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $calls = [];

			/**
			 * Mock CallService::call — captures every dispatched call and
			 * returns a synthetic CallLog carrying a providerId derived from
			 * the recipient.
			 *
			 * @param object $source Resolved Source entity.
			 * @param string $endpoint Endpoint (relative to the source base URL).
			 * @param string $method HTTP method.
			 * @param array<string, mixed> $config Guzzle-shaped request config.
			 *
			 * @return object Fake CallLog entity.
			 */
			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = [
					'source' => $source,
					'endpoint' => $endpoint,
					'method' => $method,
					'config' => $config,
				];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-' . count($this->calls)]);
			}//end call()
		};

		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\OpenConnector\\Service\\CallService') {
					return $callService;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		// Use a throttle-counting subclass to assert the rate-limit hook
		// is invoked between batches without sleeping the test.
		$mailTransportService = new MailTransportService($this->container, $this->appConfig, $this->mailer, $this->createMock(ArticleService::class), FakeSlugResolver::connectorRegister(), $this->logger, new PhysicalAddressRenderer(), new \OCA\Pipelinq\Service\Marketing\RecipientNameReader($this->container, $this->appConfig, new \Psr\Log\NullLogger(), new \OCA\Pipelinq\Service\RegisterResolverService($this->appConfig)), new RegisterResolverService($this->appConfig));
		$service = new class($this->container, $this->appConfig, $this->segmentService, $mailTransportService, $this->logger, new RegisterResolverService(appConfig: $this->appConfig)) extends BlastService {

			/**
			 * @var integer
			 */
			public int $throttleCalls = 0;

			protected function throttle(float $seconds): void {
				$this->throttleCalls++;
			}//end throttle()
		};

		$dispatched = $service->dispatchBlastDeliveries('blast-dispatch', 100);

		$this->assertSame(3, $dispatched, 'every queued row was dispatched');
		$this->assertCount(3, $callService->calls, 'one CallService::call per row');
		foreach ($callService->calls as $call) {
			$this->assertSame('', $call['endpoint'], 'the source base URL is called directly');
			$this->assertSame('POST', $call['method']);
			$this->assertArrayHasKey('json', $call['config']);
			$this->assertArrayHasKey('to', $call['config']['json']);
			$this->assertArrayHasKey('subject', $call['config']['json']);
		}

		// Each row was flipped to `sent` with a providerId.
		$sentRows = array_filter($this->objectService->saved,
			fn (array $row) => ($row['status'] ?? null) === 'sent',
		);
		$this->assertCount(3, $sentRows);
		foreach ($sentRows as $row) {
			$this->assertNotEmpty((string)($row['providerId'] ?? ''));
			$this->assertNotEmpty((string)($row['sentAt'] ?? ''));
		}

		// batch_size=2 + 3 queued rows → 2 batches → throttle called
		// between batches at least once (source rate 1/s < caller 100).
		$this->assertGreaterThanOrEqual(
			1,
			$service->throttleCalls,
			'throttle helper must fire between batches when the source rate is tighter than the caller rate',
		);
	}//end testDispatchBlastDeliveriesCallsOpenconnectorAndRespectsRateLimit()

	/**
	 * Slice 09 — dispatchBlastDeliveries returns 0 and persists no rows when
	 * the referenced openconnector Source object does not exist (fail-closed).
	 *
	 * @return void
	 */
	public function testDispatchBlastDeliveriesFailsClosedWhenConnectorSourceNotFound(): void {
		$blast = [
			'uuid' => 'blast-no-oc',
			'segmentId' => 'seg-no-oc',
			'templateId' => 'tmpl-no-oc',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-missing',
		];
		$template = [
			'uuid' => 'tmpl-no-oc',
			'bodyHtml' => '<p>{{email}}</p>',
			'bodyText' => '{{email}}',
		];
		$this->objectService->store['blast-no-oc'] = $blast;
		$this->objectService->store['tmpl-no-oc'] = $template;
		$this->objectService->deliveries = [
			['uuid' => 'dn-1', 'blastId' => 'blast-no-oc', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		// 'oc-source-missing' is not in the objectService store — the
		// Integriq-register/schema:'source' lookup misses, so every
		// send call should fail-closed and the row should NOT flip to sent.
		$dispatched = $this->service->dispatchBlastDeliveries('blast-no-oc', 100);
		$this->assertSame(0, $dispatched);

		$sentRows = array_filter($this->objectService->saved,
			fn (array $row) => ($row['status'] ?? null) === 'sent',
		);
		$this->assertCount(0, $sentRows, 'no deliveries should flip to sent when the connector source is missing');
	}//end testDispatchBlastDeliveriesFailsClosedWhenConnectorSourceNotFound()

	/**
	 * Slice 09 — dispatchBlastDeliveries returns 0 and persists no rows when
	 * the connector source resolves but OpenConnector's `CallService` is
	 * unavailable (fail-closed). This is the scenario that used to be
	 * "SourceService unavailable" — `SourceService` no longer exists, so the
	 * equivalent hard dependency today is `CallService`.
	 *
	 * @return void
	 */
	public function testDispatchBlastDeliveriesFailsClosedWhenCallServiceUnavailable(): void {
		$blast = [
			'uuid' => 'blast-no-cs',
			'segmentId' => 'seg-no-cs',
			'templateId' => 'tmpl-no-cs',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-no-cs',
		];
		$template = [
			'uuid' => 'tmpl-no-cs',
			'bodyHtml' => '<p>{{email}}</p>',
			'bodyText' => '{{email}}',
		];
		$this->objectService->store['blast-no-cs'] = $blast;
		$this->objectService->store['tmpl-no-cs'] = $template;
		$this->objectService->store['oc-source-no-cs'] = ['uuid' => 'oc-source-no-cs'];
		$this->objectService->deliveries = [
			['uuid' => 'dn-2', 'blastId' => 'blast-no-cs', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		// The connector source resolves fine but CallService is NOT
		// registered in the container (setUp()'s default container mock) —
		// every send call should fail-closed and the row should NOT flip to
		// sent.
		$dispatched = $this->service->dispatchBlastDeliveries('blast-no-cs', 100);
		$this->assertSame(0, $dispatched);

		$sentRows = array_filter($this->objectService->saved,
			fn (array $row) => ($row['status'] ?? null) === 'sent',
		);
		$this->assertCount(0, $sentRows, 'no deliveries should flip to sent when CallService is unavailable');
	}//end testDispatchBlastDeliveriesFailsClosedWhenCallServiceUnavailable()

	/**
	 * Slice 09 — updateBlastTotals on a blast with no deliveries leaves
	 * every status counter at 0.
	 *
	 * @return void
	 */
	public function testUpdateBlastTotalsZeroesAllStatusesWhenNoDeliveries(): void {
		$blast = [
			'uuid' => 'blast-empty',
			'status' => 'sending',
			'totals' => ['sent' => 99, 'delivered' => 50],
		];
		$this->objectService->store['blast-empty'] = $blast;

		$this->service->updateBlastTotals('blast-empty');

		$persisted = end($this->objectService->saved);
		$this->assertSame(0, $persisted['totals']['sent']);
		$this->assertSame(0, $persisted['totals']['delivered']);
		$this->assertSame(0, $persisted['totals']['bounced']);
		$this->assertSame(0, $persisted['totals']['unsubscribed']);
		$this->assertSame(0, $persisted['totals']['complained']);
	}//end testUpdateBlastTotalsZeroesAllStatusesWhenNoDeliveries()

	/**
	 * marketing-email-open-click-tracking — with `blast.first_party_tracking`
	 * off (the default), the rendered body sent to openconnector is
	 * byte-for-byte unchanged: TrackingLinkService is never looked up.
	 *
	 * @return void
	 */
	public function testSendOneDeliveryDoesNotInjectTrackingWhenFlagOff(): void {
		$blast = [
			'uuid' => 'blast-flag-off',
			'templateId' => 'tmpl-flag',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-flag',
		];
		$template = [
			'uuid' => 'tmpl-flag',
			'subject' => 'Hi',
			'bodyHtml' => '<body><a href="https://pipelinq.nl/q4">Read more</a></body>',
		];
		$this->objectService->store['blast-flag-off'] = $blast;
		$this->objectService->store['tmpl-flag'] = $template;
		$this->objectService->store['oc-source-flag'] = ['uuid' => 'oc-source-flag'];
		$this->objectService->deliveries = [
			['uuid' => 'd-flag-off', 'blastId' => 'blast-flag-off', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = $config['json'];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-1']);
			}//end call()
		};

		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\OpenConnector\\Service\\CallService') {
					return $callService;
				}

				// TrackingLinkService must never be resolved when the flag is off.
				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$dispatched = $service->dispatchBlastDeliveries('blast-flag-off', 100);

		$this->assertSame(1, $dispatched);
		$this->assertSame(
			'<body><a href="https://pipelinq.nl/q4">Read more</a></body>',
			$callService->calls[0]['bodyHtml'],
		);
	}//end testSendOneDeliveryDoesNotInjectTrackingWhenFlagOff()

	/**
	 * marketing-email-open-click-tracking — with `blast.first_party_tracking`
	 * on, the rendered body is passed through
	 * `TrackingLinkService::injectTracking()` before being sent, keyed by
	 * the delivery's own id.
	 *
	 * @return void
	 */
	public function testSendOneDeliveryInjectsTrackingWhenFlagOn(): void {
		$blast = [
			'uuid' => 'blast-flag-on',
			'templateId' => 'tmpl-flag-on',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-flag-on',
		];
		$template = [
			'uuid' => 'tmpl-flag-on',
			'subject' => 'Hi',
			'bodyHtml' => '<body>original</body>',
		];
		$this->objectService->store['blast-flag-on'] = $blast;
		$this->objectService->store['tmpl-flag-on'] = $template;
		$this->objectService->store['oc-source-flag-on'] = ['uuid' => 'oc-source-flag-on'];
		$this->objectService->deliveries = [
			['uuid' => 'd-flag-on', 'blastId' => 'blast-flag-on', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '50',
					'blast.first_party_tracking' => 'true',
					default => $default,
				};
			}
		);

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = $config['json'];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-1']);
			}//end call()
		};

		$trackingLinkService = new class {
			/** @var array<int, array<string, string>> */
			public array $calls = [];

			public function injectTracking(string $html, string $blastDeliveryId): string {
				$this->calls[] = ['html' => $html, 'blastDeliveryId' => $blastDeliveryId];
				return ($html . '<!--tracked-->');
			}//end injectTracking()
		};

		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService, $trackingLinkService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\OpenConnector\\Service\\CallService') {
					return $callService;
				}

				if ($id === 'OCA\\Pipelinq\\Service\\TrackingLinkService') {
					return $trackingLinkService;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$dispatched = $service->dispatchBlastDeliveries('blast-flag-on', 100);

		$this->assertSame(1, $dispatched);
		$this->assertSame('<body>original</body><!--tracked-->', $callService->calls[0]['bodyHtml']);
		$this->assertCount(1, $trackingLinkService->calls);
		$this->assertSame('d-flag-on', $trackingLinkService->calls[0]['blastDeliveryId']);
	}//end testSendOneDeliveryInjectsTrackingWhenFlagOn()

	/**
	 * Dedicated shape-assertion test — resolveConnectorSource looks the
	 * Source up in the `openconnector`/`source` register+schema (not
	 * pipelinq's own `register` app-config register), and CallService::call
	 * is invoked with an empty relative endpoint (the source's own base URL
	 * is the send target), `POST`, and the rendered payload as a `json`
	 * body — the exact shape a real `OCA\OpenConnector\Service\CallService`
	 * expects.
	 *
	 * @return void
	 */
	public function testSendOneDeliveryResolvesSourceFromTheConnectorRegisterAndCallsCallServiceWithJsonPost(): void {
		$blast = [
			'uuid' => 'blast-shape',
			'templateId' => 'tmpl-shape',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-shape',
		];
		$template = [
			'uuid' => 'tmpl-shape',
			'subject' => 'Hi {{contactId}}',
			'bodyHtml' => '<p>{{email}}</p>',
		];
		$this->objectService->store['blast-shape'] = $blast;
		$this->objectService->store['tmpl-shape'] = $template;
		$this->objectService->store['oc-source-shape'] = ['uuid' => 'oc-source-shape'];
		$this->objectService->deliveries = [
			['uuid' => 'd-shape', 'blastId' => 'blast-shape', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		$objectService = new class ($this->objectService) {

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $findCalls = [];

			/**
			 * @param object $delegate The shared setUp() objectService mock.
			 */
			public function __construct(private object $delegate) {
			}//end __construct()

			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->findCalls[] = ['id' => $id, 'register' => $register, 'schema' => $schema];
				return $this->delegate->find($id, $options);
			}//end find()

			public function findAll(array $config = []): array {
				return $this->delegate->findAll($config);
			}//end findAll()

			public function count(array $config = []): int {
				return $this->delegate->count($config);
			}//end count()

			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				return $this->delegate->saveObject($object, $options);
			}//end saveObject()
		};

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = [
					'source' => $source,
					'endpoint' => $endpoint,
					'method' => $method,
					'config' => $config,
				];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-shape']);
			}//end call()
		};

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\OpenConnector\\Service\\CallService') {
					return $callService;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$dispatched = $service->dispatchBlastDeliveries('blast-shape', 100);

		$this->assertSame(1, $dispatched);

		// resolveConnectorSource() looked the Source up in Integriq's OWN
		// register/schema — not pipelinq's `register` app-config value
		// ('pipelinq' per setUp()'s appConfig mock).
		//
		// This asserted 'openconnector' until the slug resolution landed, and it
		// passed for exactly as long as the code pinned the same word, which is
		// what an assertion that copies the implementation buys you. It now names
		// the slug the INSTANCE carries: buildService() wires a resolver
		// describing a migrated instance, so the read must go to `integriq`.
		$sourceLookups = array_filter($objectService->findCalls, fn (array $c) => $c['id'] === 'oc-source-shape');
		$this->assertNotEmpty($sourceLookups, 'the connector source id must be looked up');
		foreach ($sourceLookups as $call) {
			$this->assertSame('integriq', $call['register']);
			$this->assertSame('source', $call['schema']);
		}

		// CallService::call() shape: empty relative endpoint (the source's
		// own base URL is the target), POST, rendered payload as JSON body.
		$this->assertCount(1, $callService->calls);
		$this->assertSame('', $callService->calls[0]['endpoint']);
		$this->assertSame('POST', $callService->calls[0]['method']);
		$expectedJson = [
			'to' => 'c1@example.test',
			'subject' => 'Hi c1',
			'bodyHtml' => '<p>c1@example.test</p>',
			'bodyText' => '',
			'senderName' => '',
			'senderEmail' => '',
			'replyTo' => '',
		];
		$this->assertSame(['json' => $expectedJson], $callService->calls[0]['config']);

		// The BlastDelivery was flipped to sent with the providerId parsed
		// from the CallLog's JSON response body.
		$sentRows = array_filter($this->objectService->saved,
			fn (array $row) => ($row['status'] ?? null) === 'sent',
		);
		$this->assertCount(1, $sentRows);
		$this->assertSame('p-shape', array_values($sentRows)[0]['providerId']);
	}//end testSendOneDeliveryResolvesSourceFromTheConnectorRegisterAndCallsCallServiceWithJsonPost()

	/**
	 * Phase 2 (marketing-campaign-attribution): the template body's links get
	 * utm_* parameters once per blast, before render and before the tracking
	 * wrap, and a container that cannot build the decorator sends the body
	 * as authored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-attribution/specs/marketing-campaign-attribution/spec.md#requirement-blast-links-carry-campaign-parameters
	 */
	public function testDispatchDecoratesTheTemplateBodyWithCampaignParameters(): void {
		$blast = [
			'uuid' => 'blast-utm',
			'name' => 'Spring newsletter',
			'templateId' => 'tmpl-utm',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-utm',
		];
		$template = [
			'uuid' => 'tmpl-utm',
			'subject' => 'Hi',
			'bodyHtml' => '<a href="https://example.org/?p=1">x</a><a href="{{unsubscribe_link}}">u</a>',
		];
		$this->objectService->store['blast-utm'] = $blast;
		$this->objectService->store['tmpl-utm'] = $template;
		$this->objectService->store['oc-source-utm'] = ['uuid' => 'oc-source-utm'];
		$this->objectService->deliveries = [
			[
				'uuid' => 'd-utm',
				'blastId' => 'blast-utm',
				'contactId' => 'c1',
				'email' => 'c1@example.test',
				'status' => 'queued',
				'unsubscribeUrl' => 'https://example.org/u/tok-1',
			],
		];

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '50',
					'blast.first_party_tracking' => 'true',
					default => $default,
				};
			}
		);

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = $config['json'];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-1']);
			}//end call()
		};

		$trackingLinkService = new class {
			/** @var array<int, string> */
			public array $seen = [];

			public function injectTracking(string $html, string $blastDeliveryId): string {
				$this->seen[] = $html;
				return ($html . '<!--tracked-->');
			}//end injectTracking()
		};

		$decorator = new \OCA\Pipelinq\Service\CampaignLinkDecorator($this->appConfig);
		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService, $trackingLinkService, $decorator) {
				return match ($id) {
					'OCA\\OpenRegister\\Service\\ObjectService' => $objectService,
					'OCA\\OpenConnector\\Service\\CallService' => $callService,
					'OCA\\Pipelinq\\Service\\TrackingLinkService' => $trackingLinkService,
					'OCA\\Pipelinq\\Service\\CampaignLinkDecorator' => $decorator,
					default => throw new \RuntimeException('not registered: ' . $id),
				};
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$this->assertSame(1, $service->dispatchBlastDeliveries('blast-utm', 100));

		$sent = $callService->calls[0]['bodyHtml'];
		$this->assertStringContainsString('utm_campaign=spring-newsletter', $sent);
		$this->assertStringContainsString('utm_content=blast-utm', $sent);
		// The unsubscribe merge tag is skipped by the decorator and only then
		// rendered into the recipient's link, so that link carries no utm_.
		$this->assertStringContainsString('href="https://example.org/u/tok-1"', $sent);
		$this->assertStringNotContainsString('u/tok-1?utm', $sent);
		$this->assertStringEndsWith('<!--tracked-->', $sent);
		// The tracking wrap saw the decorated body: decoration precedes it.
		$this->assertStringContainsString('utm_campaign=spring-newsletter', $trackingLinkService->seen[0]);
	}//end testDispatchDecoratesTheTemplateBodyWithCampaignParameters()

	/**
	 * A blast that belongs to a campaign carries the CAMPAIGN's source,
	 * medium and campaign value, not the per-blast defaults. The blast id
	 * stays in `utm_content`, which is what tells two mailings of one
	 * campaign apart in the portal's rollup.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaigns/specs/marketing-campaigns/spec.md#requirement-a-tracked-link-is-minted-from-the-campaign-when-there-is-one
	 */
	public function testDispatchStampsTheCampaignsUtmValuesWhenTheBlastHasACampaign(): void {
		$blast = [
			'uuid' => 'blast-camp',
			'name' => 'Spring newsletter',
			'templateId' => 'tmpl-camp',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-camp',
			'campaignId' => 'camp-1',
		];
		$this->objectService->store['blast-camp'] = $blast;
		$this->objectService->store['tmpl-camp'] = [
			'uuid' => 'tmpl-camp',
			'subject' => 'Hi',
			'bodyHtml' => '<a href="https://example.org/webinar">x</a>',
		];
		$this->objectService->store['oc-source-camp'] = ['uuid' => 'oc-source-camp'];
		$this->objectService->deliveries = [
			[
				'uuid' => 'd-camp',
				'blastId' => 'blast-camp',
				'contactId' => 'c1',
				'email' => 'c1@example.test',
				'status' => 'queued',
				'unsubscribeUrl' => 'https://example.org/u/tok-1',
			],
		];

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '50',
					default => $default,
				};
			}
		);

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = $config['json'];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-1']);
			}//end call()
		};

		$campaigns = new class {
			/** @var array<int, array<string, mixed>> */
			public array $asked = [];

			/**
			 * @param array<string, mixed> $blast The blast row.
			 *
			 * @return array<string, mixed> The campaign.
			 */
			public function forBlast(array $blast): array {
				$this->asked[] = $blast;
				return [
					'uuid' => 'camp-1',
					'utmCampaign' => 'webinar-ai-voor-gemeenten',
					'utmSource' => 'nieuwsbrief',
					'utmMedium' => 'social',
				];
			}//end forBlast()
		};

		$decorator = new \OCA\Pipelinq\Service\CampaignLinkDecorator($this->appConfig);
		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService, $decorator, $campaigns) {
				return match ($id) {
					'OCA\\OpenRegister\\Service\\ObjectService' => $objectService,
					'OCA\\OpenConnector\\Service\\CallService' => $callService,
					'OCA\\Pipelinq\\Service\\CampaignLinkDecorator' => $decorator,
					'OCA\\Pipelinq\\Service\\CampaignService' => $campaigns,
					default => throw new \RuntimeException('not registered: ' . $id),
				};
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$this->assertSame(1, $service->dispatchBlastDeliveries('blast-camp', 100));

		$sent = $callService->calls[0]['bodyHtml'];
		$this->assertStringContainsString('utm_source=nieuwsbrief', $sent);
		$this->assertStringContainsString('utm_medium=social', $sent);
		$this->assertStringContainsString('utm_campaign=webinar-ai-voor-gemeenten', $sent);
		$this->assertStringContainsString('utm_content=blast-camp', $sent);
		$this->assertStringNotContainsString('utm_campaign=spring-newsletter', $sent);
		$this->assertCount(1, $campaigns->asked);
	}//end testDispatchStampsTheCampaignsUtmValuesWhenTheBlastHasACampaign()

	/**
	 * A container without the decorator sends the body as authored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/marketing-campaign-attribution/specs/marketing-campaign-attribution/spec.md#requirement-blast-links-carry-campaign-parameters
	 */
	public function testDispatchWithoutADecoratorSendsLinksAsAuthored(): void {
		$blast = [
			'uuid' => 'blast-plain',
			'name' => 'Plain',
			'templateId' => 'tmpl-plain',
			'channel' => 'email',
			'status' => 'sending',
			'connectorSourceId' => 'oc-source-plain',
		];
		$this->objectService->store['blast-plain'] = $blast;
		$this->objectService->store['tmpl-plain'] = ['uuid' => 'tmpl-plain', 'subject' => 'Hi', 'bodyHtml' => '<a href="https://example.org/">x</a>'];
		$this->objectService->store['oc-source-plain'] = ['uuid' => 'oc-source-plain'];
		$this->objectService->deliveries = [
			['uuid' => 'd-plain', 'blastId' => 'blast-plain', 'contactId' => 'c1', 'email' => 'c1@example.test', 'status' => 'queued'],
		];

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'blast_schema' => 'blast',
					'blastDelivery_schema' => 'blastDelivery',
					'campaignTemplate_schema' => 'campaignTemplate',
					'blast.dispatch_batch_size' => '50',
					default => $default,
				};
			}
		);

		$callService = new class {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function call(array|object $source, string $endpoint, string $method, array $config): object {
				$this->calls[] = $config['json'];
				return BlastServiceTest::fakeCallLog(200, ['providerId' => 'p-1']);
			}//end call()
		};

		$objectService = $this->objectService;
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) use ($callService, $objectService) {
				return match ($id) {
					'OCA\\OpenRegister\\Service\\ObjectService' => $objectService,
					'OCA\\OpenConnector\\Service\\CallService' => $callService,
					default => throw new \RuntimeException('not registered: ' . $id),
				};
			}
		);

		$service = $this->buildService($this->container, $this->appConfig);
		$this->assertSame(1, $service->dispatchBlastDeliveries('blast-plain', 100));
		$this->assertSame('<a href="https://example.org/">x</a>', $callService->calls[0]['bodyHtml']);
	}//end testDispatchWithoutADecoratorSendsLinksAsAuthored()


	/**
	 * `listBlasts()` asks OpenRegister for the NEWEST blasts, not the first
	 * fifty ever written.
	 *
	 * The assertion is on the config pushed DOWN, not on the rows that came
	 * back, and that is the whole point: `findAll()` returns insertion order
	 * when no sort is given, so a service that forgot to ask for one produces
	 * exactly the same result shape from a fake as one that asked correctly.
	 * The only place the difference is visible is the request.
	 *
	 * Regression guard for the defect this replaced: every caller called this
	 * list "recent" — the docblock, the controller and PerformanceDashboard's
	 * own comment — while a page of fifty was the fifty OLDEST rows. On an
	 * instance past its first fifty sends the dashboard showed blasts nobody
	 * was asking about, and it read as an empty Attribution tab rather than as
	 * a wrong one.
	 *
	 * @return void
	 *
	 * @spec exclude Regression guard for a query-shape defect; no spec scenario
	 *               describes the ORDER the list endpoint asks for.
	 */
	public function testListBlastsAsksOpenRegisterForTheNewestFirst(): void {
		$this->objectService->findAllConfigs = [];

		$this->service->listBlasts(status: null, page: 1, limit: 50);

		$this->assertNotEmpty(
			$this->objectService->findAllConfigs,
			'listBlasts() must reach OpenRegister at all'
		);
		$config = $this->objectService->findAllConfigs[0];
		$this->assertArrayHasKey(
			'sort',
			$config,
			'listBlasts() must push an ORDER BY down to OpenRegister; without one '
			. 'findAll() answers in insertion order and "recent" is the oldest fifty'
		);
		$this->assertSame(['createdAt' => 'desc'], $config['sort']);
	}//end testListBlastsAsksOpenRegisterForTheNewestFirst()
}//end class
