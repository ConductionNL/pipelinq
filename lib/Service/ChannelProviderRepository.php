<?php

/**
 * Pipelinq ChannelProviderRepository.
 *
 * Read-side helper for the channelProvider schema. Exposes a thin,
 * test-friendly API over OpenRegister so {@see SmsAdapter} /
 * {@see WhatsAppAdapter} can pick the right provider row without
 * duplicating OR plumbing.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\ChannelProviderRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SchemaRowQuery;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ChannelProviderRepository — ordered listing + lookup helpers.
 *
 * Public entry points:
 * - listActive(kind) — every active provider of a kind, sorted by
 *   priority ascending (lower wins).
 * - findById(id) — load one provider row by UUID/slug.
 * - findByVendor(kind, vendor) — find the first active row matching
 *   both `kind` and `vendor` (used by SmsAdapter.providerHint).
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
class ChannelProviderRepository implements ChannelProviderRepositoryInterface {
	use PayloadToArray;
	use ConfiguredRegisterSlug;
	use ContainerObjectService;
	use SchemaRowQuery;

	/**
	 * Default channelProvider schema slug.
	 */
	private const DEFAULT_SCHEMA_SLUG = 'channelProvider';

	/**
	 * Default pipelinq register slug.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig App config.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Every active provider of the given kind, sorted by priority.
	 *
	 * @param string $kind `whatsapp-cloud-api` / `whatsapp-bsp` / `sms`.
	 *
	 * @return array<int, array<string, mixed>> Provider rows.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	#[Override]
	public function listActive(string $kind): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$rows = $this->findSchemaRows(
			objectService: $objectService,
			filters: ['kind' => $kind, 'active' => true],
			failure: 'ChannelProviderRepository.listActive: findAll failed',
			context: ['kind' => $kind]
		);
		return $this->byPriority(rows: $this->activeOnly(rows: $rows));
	}//end listActive()

	/**
	 * The rows as plain arrays, without the inactive ones.
	 *
	 * Defence in depth: the schema filter "active=true" should already remove
	 * inactive rows, but some OR backends don't honour boolean filters consistently.
	 *
	 * @param mixed $rows The rows as the store returned them; anything but a list reads as no rows.
	 *
	 * @return array<int, array<string, mixed>> The active rows.
	 */
	private function activeOnly(mixed $rows): array {
		if (is_iterable($rows) === false) {
			return [];
		}

		$out = [];
		foreach ($rows as $row) {
			$arr = $this->toArray(value: $row);
			if (((bool)($arr['active'] ?? true)) === false) {
				continue;
			}

			$out[] = $arr;
		}

		return $out;
	}//end activeOnly()

	/**
	 * The provider rows, lowest priority number first; a row without a priority counts as 100.
	 *
	 * @param array<int, array<string, mixed>> $rows The provider rows.
	 *
	 * @return array<int, array<string, mixed>> The sorted rows.
	 */
	private function byPriority(array $rows): array {
		usort(
			$rows,
			static fn (array $a, array $b): int => ((int)($a['priority'] ?? 100) <=> (int)($b['priority'] ?? 100))
		);

		return $rows;
	}//end byPriority()

	/**
	 * Load one provider row by id, under the caller's RBAC.
	 *
	 * @param string $id Provider UUID / slug.
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	#[Override]
	public function findById(string $id): ?array {
		return $this->lookup(id: $id, scope: []);
	}//end findById()

	/**
	 * Load one provider row by id as the system, for a signed inbound webhook.
	 *
	 * A provider's inbound webhook is a PublicPage with no user, so under
	 * OpenRegister's RBAC the row is never found. The webhook reads the row
	 * whose secret then verifies the callback; the row stays in-process and
	 * is never returned to the caller.
	 *
	 * @param string $id Provider UUID / slug.
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	#[Override]
	public function findByIdForWebhook(string $id): ?array {
		return $this->lookup(id: $id, scope: ['_rbac' => false, '_multitenancy' => false]);
	}//end findByIdForWebhook()

	/**
	 * Load one provider row by id with the given OpenRegister access scope.
	 *
	 * @param string $id Provider UUID / slug.
	 * @param array<string, bool> $scope Named `_rbac` / `_multitenancy` arguments.
	 *
	 * @return array<string, mixed>|null Row or null.
	 */
	private function lookup(string $id, array $scope): ?array {
		if ($id === '') {
			return null;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		return $this->findProvider(objectService: $objectService, id: $id, scope: $scope);
	}//end lookup()

	/**
	 * Find one provider row, logging a miss.
	 *
	 * @param object              $objectService OpenRegister's ObjectService.
	 * @param string              $id            Provider UUID / slug.
	 * @param array<string, bool> $scope         Named `_rbac` / `_multitenancy` arguments.
	 *
	 * @return array<string, mixed>|null Row or null.
	 */
	private function findProvider(object $objectService, string $id, array $scope): array|null {
		try {
			$entity = $objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $this->getRegisterSlug(), schema: $this->getSchemaSlug()),
				_rbac: $scope['_rbac'] ?? true,
				_multitenancy: $scope['_multitenancy'] ?? true
			);
		} catch (Throwable $e) {
			$this->logger->info('ChannelProviderRepository.findById: not found', ['id' => $id, 'exception' => $e->getMessage()]);
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end findProvider()

	/**
	 * First active row matching kind + vendor.
	 *
	 * @param string $kind Provider kind.
	 * @param string $vendor Vendor key (twilio / messagebird / ...).
	 *
	 * @return array<string, mixed>|null Row or null.
	 * @spec openspec/specs/outbound-messaging/spec.md#REQ-OM-004
	 */
	#[Override]
	public function findByVendor(string $kind, string $vendor): ?array {
		foreach ($this->listActive(kind: $kind) as $row) {
			if ((string)($row['vendor'] ?? '') === $vendor) {
				return $row;
			}
		}

		return null;
	}//end findByVendor()

	/**
	 * Schema slug (app-config overridable).
	 *
	 * @return string Slug.
	 */
	private function getSchemaSlug(): string {
		$slug = $this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'channelProvider_schema',
			''
		);

		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_SCHEMA_SLUG;
	}//end getSchemaSlug()
}//end class
