<?php

/**
 * Pipelinq WebhookProcessorJob.
 *
 * Drains the internal `webhook_queue` (populated by openconnector's
 * webhook ingress) and routes each event to the appropriate adapter
 * (WhatsApp or SMS) for processing.
 *
 * @category BackgroundJob
 * @package  OCA\Pipelinq\BackgroundJob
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
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\SmsAdapterInterface;
use OCA\Pipelinq\Kernel\Contracts\WhatsAppAdapterInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCA\Pipelinq\Util\SchemaRowQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Drains the internal webhook queue.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Bridges OR + two
 * adapters + logger.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
class WebhookProcessorJob extends TimedJob {
	use PayloadToArray;
	use ConfiguredRegisterSlug;
	use ContainerObjectService;
	use SavedPayloadId;
	use SchemaRowQuery;

	/**
	 * Default register slug.
	 */
	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	/**
	 * Default webhook_queue schema slug.
	 */
	private const DEFAULT_SCHEMA_SLUG = 'webhookQueue';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time Time factory.
	 * @param ContainerInterface $container DI container.
	 * @param IAppConfig $appConfig App config.
	 * @param WhatsAppAdapterInterface $whatsAppAdapter WhatsApp adapter.
	 * @param SmsAdapterInterface $smsAdapter SMS adapter.
	 * @param LoggerInterface $logger Logger.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private WhatsAppAdapterInterface $whatsAppAdapter,
		private SmsAdapterInterface $smsAdapter,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
		parent::__construct(time: $time);

		// Drain the queue every minute.
		$this->setInterval(seconds: 60);
		$this->setTimeSensitivity(sensitivity: self::TIME_SENSITIVE);
	}//end __construct()

	/**
	 * Drain the queue.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	#[Override]
	protected function run($argument): void {
		try {
			$this->drain();
		} catch (Throwable $e) {
			$this->logger->error(
				'WebhookProcessorJob failed',
				['exception' => $e->getMessage()]
			);
		}
	}//end run()

	/**
	 * Drain `status: queued` rows.
	 *
	 * @return void
	 */
	private function drain(): void {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		$rows = $this->queuedRows(objectService: $objectService);
		if (is_array($rows) === false || $rows === []) {
			return;
		}

		foreach ($rows as $raw) {
			$this->processRow(objectService: $objectService, raw: $raw);
		}//end foreach
	}//end drain()

	/**
	 * The queued webhook rows, or null (logged) when they cannot be read.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 *
	 * @return mixed
	 */
	private function queuedRows(object $objectService): mixed {
		return $this->findSchemaRows(
			objectService: $objectService,
			filters: ['status' => 'queued'],
			failure: 'WebhookProcessorJob.drain: findAll failed',
			context: []
		);
	}//end queuedRows()

	/**
	 * Process one queued webhook row: dispatch to the channel adapter and
	 * persist the outcome.
	 *
	 * @param object $objectService OR ObjectService.
	 * @param mixed $raw Raw queued row (entity or array).
	 *
	 * @return void
	 */
	private function processRow(object $objectService, mixed $raw): void {
		$arr    = $this->toArray(value: $raw);
		$result = $this->dispatchRow(row: $arr);

		$arr['status'] = (string)$result['status'];
		$arr['processedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$arr['result'] = $result;

		$this->saveOutcome(objectService: $objectService, row: $arr);
	}//end processRow()

	/**
	 * Dispatch one queued row to its channel adapter; a throwing adapter becomes a processingFailed result.
	 *
	 * @param array<string, mixed> $row The queued row.
	 *
	 * @return array<string, mixed> The adapter result.
	 */
	private function dispatchRow(array $row): array {
		try {
			return $this->dispatchChannel(
				channel: (string)($row['channel'] ?? ''),
				inbound: [
					'rawBody' => (string)($row['rawBody'] ?? ''),
					'signature' => (string)($row['signature'] ?? ''),
					'providerId' => (string)($row['providerId'] ?? ''),
				]
			);
		} catch (Throwable $e) {
			return $this->dispatchFailed(row: $row, error: $e);
		}
	}//end dispatchRow()

	/**
	 * Log an adapter that threw and answer the processingFailed result.
	 *
	 * @param array<string, mixed> $row   The queued row.
	 * @param Throwable            $error What the adapter threw.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function dispatchFailed(array $row, Throwable $error): array {
		$this->logger->warning(
			'WebhookProcessorJob.drain: processing failed',
			['id' => $this->extractId(payload: $row), 'exception' => $error->getMessage()]
		);

		return ['status' => 'processingFailed', 'error' => $error->getMessage()];
	}//end dispatchFailed()

	/**
	 * Persist a processed row's outcome.
	 *
	 * @param object               $objectService OR ObjectService.
	 * @param array<string, mixed> $row           The row with its status and result.
	 *
	 * @return void
	 */
	private function saveOutcome(object $objectService, array $row): void {
		try {
			$objectService->saveObject(object: $row, options: $this->saveOptions(row: $row));
		} catch (Throwable $e) {
			$this->logger->warning(
				'WebhookProcessorJob.drain: save failed',
				['id' => $this->extractId(payload: $row), 'exception' => $e->getMessage()]
			);
		}
	}//end saveOutcome()

	/**
	 * Save a processed row over its own object: the row's id when it has one.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(array $row): ObjectSaveOptions {
		$uuid = $this->extractId(payload: $row);
		if ($uuid === '') {
			$uuid = null;
		}

		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $this->getRegisterSlug(), schema: $this->getSchemaSlug()),
			uuid: $uuid
		);
	}//end saveOptions()

	/**
	 * Dispatch a webhook to the adapter matching its channel.
	 *
	 * @param string $channel Channel identifier.
	 * @param array{rawBody: string, signature: string, providerId: string} $inbound The raw body, the provider signature header and the message id.
	 *
	 * @return array<string, mixed> Adapter result (unknownChannel when unmatched).
	 */
	private function dispatchChannel(string $channel, array $inbound): array {
		if ($channel === 'whatsapp') {
			return $this->whatsAppAdapter->handleInboundWebhook(
				rawBody: $inbound['rawBody'],
				signature: $inbound['signature'],
				providerId: $inbound['providerId'],
			);
		}

		if ($channel === 'sms') {
			return $this->smsAdapter->handleInboundWebhook(
				rawBody: $inbound['rawBody'],
				signature: $inbound['signature'],
				providerId: $inbound['providerId'],
			);
		}

		return ['status' => 'unknownChannel'];
	}//end dispatchChannel()

	/**
	 * Schema slug.
	 *
	 * @return string Slug.
	 */
	private function getSchemaSlug(): string {
		$slug = $this->appConfig->getValueString(AppIdentity::APP_ID, 'webhookQueue_schema', '');
		if ($slug !== '') {
			return $slug;
		}

		return self::DEFAULT_SCHEMA_SLUG;
	}//end getSchemaSlug()
}//end class
