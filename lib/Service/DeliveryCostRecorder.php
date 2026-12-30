<?php

/**
 * Pipelinq DeliveryCostRecorder.
 *
 * Records the cost of a delivered WhatsApp or SMS message from its provider's
 * delivery webhook.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\ConfiguredRegisterSlug;
use OCA\Pipelinq\Util\ConfiguredSchemaSlug;
use OCA\Pipelinq\Util\ConfiguredTenantId;
use OCA\Pipelinq\Util\ContainerObjectService;
use OCA\Pipelinq\Util\PayloadToArray;
use OCA\Pipelinq\Util\SavedPayloadId;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a delivery webhook, captures its cost once per message, saves it on
 * the message and adds it to the provider's budget.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It joins the webhook, the message store, the cost capture and the budget, each through one type.
 */
class DeliveryCostRecorder {
	use PayloadToArray;
	use ConfiguredRegisterSlug;
	use ConfiguredSchemaSlug;
	use ConfiguredTenantId;
	use SavedPayloadId;
	use ContainerObjectService;

	private const DEFAULT_REGISTER_SLUG = 'pipelinq';

	private const DEFAULT_SCHEMA_SLUG = 'channelMessage';

	/**
	 * Statuses that report a message as delivered.
	 */
	private const DELIVERED_STATUSES = ['delivered', 'read'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface                  $container        Container for OpenRegister's ObjectService.
	 * @param IAppConfig                          $appConfig        App config (tenant and schema slug).
	 * @param CostCaptureService                  $costCapture      Extracts the EUR cost from a payload.
	 * @param BudgetService                       $budgetService    The budget the cost is added to.
	 * @param LoggerInterface                     $logger           Logger.
	 * @param RegisterResolverServiceInterface    $registerResolver Resolves the register slug.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private CostCaptureService $costCapture,
		private BudgetService $budgetService,
		private LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
	) {
	}//end __construct()

	/**
	 * Record the cost a delivery webhook reports, if the body is a delivery event.
	 *
	 * @param DeliveryWebhook $webhook The verified webhook.
	 *
	 * @return array{costRecorded: bool}|null Null when the body is not a delivery event.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function recordFromWebhook(DeliveryWebhook $webhook): array|null {
		$event = $this->deliveryEvent(rawBody: $webhook->rawBody);
		if ($event === null) {
			return null;
		}

		return ['costRecorded' => $this->recordEvent(event: $event, webhook: $webhook)];
	}//end recordFromWebhook()

	/**
	 * Capture, save and budget the cost of one delivery event.
	 *
	 * @param array{id: string, payload: array<string, mixed>} $event   The delivery event.
	 * @param DeliveryWebhook                                  $webhook The webhook it came in.
	 *
	 * @return bool True when a cost was recorded now.
	 */
	private function recordEvent(array $event, DeliveryWebhook $webhook): bool {
		$message = $this->uncostedMessage(externalMessageId: $event['id'], providerId: $webhook->providerId);
		if ($message === null) {
			return false;
		}

		$delivered = $this->deliveredMessage(event: $event, webhook: $webhook);
		$captured = $this->costCapture->capture(payload: $event['payload'], message: $delivered);
		if ($this->saveCost(message: $message, captured: $captured) === false) {
			return false;
		}

		$charge = new ProviderCost(tenantId: $this->getTenantId(), providerId: $webhook->providerId, costEur: $captured['costEur']);
		$this->budgetService->recordCost(charge: $charge);
		return true;
	}//end recordEvent()

	/**
	 * The message as the cost capture prices it.
	 *
	 * @param array{id: string, payload: array<string, mixed>} $event   The delivery event.
	 * @param DeliveryWebhook                                  $webhook The webhook it came in.
	 *
	 * @return DeliveredMessage The route and tariff.
	 */
	private function deliveredMessage(array $event, DeliveryWebhook $webhook): DeliveredMessage {
		$category = (string)($event['payload']['pricing']['category'] ?? (new MessageTariff())->category);
		return new DeliveredMessage(route: $webhook->route, tariff: new MessageTariff(category: $category));
	}//end deliveredMessage()

	/**
	 * The message id and cost fields of a delivery event, or null for any other body.
	 *
	 * @param string $rawBody The webhook body.
	 *
	 * @return array{id: string, payload: array<string, mixed>}|null The event.
	 */
	private function deliveryEvent(string $rawBody): array|null {
		$decoded = $this->decodeBody(rawBody: $rawBody);
		$status = ($decoded['entry'][0]['changes'][0]['value']['statuses'][0] ?? null);
		if (is_array($status) === true) {
			return $this->deliveredEvent(id: (string)($status['id'] ?? ''), payload: $status);
		}

		if (isset($decoded['Body']) === true || isset($decoded['body']) === true) {
			return null;
		}

		$id = (string)($decoded['MessageSid'] ?? ($decoded['SmsSid'] ?? ($decoded['externalMessageId'] ?? '')));
		return $this->deliveredEvent(id: $id, payload: $decoded);
	}//end deliveryEvent()

	/**
	 * A delivery event when the message is named and reported as delivered.
	 *
	 * @param string               $id      The provider's message id.
	 * @param array<string, mixed> $payload The event payload to read the state and cost from.
	 *
	 * @return array{id: string, payload: array<string, mixed>}|null The event.
	 */
	private function deliveredEvent(string $id, array $payload): array|null {
		$state = strtolower((string)($payload['status'] ?? ($payload['MessageStatus'] ?? ($payload['SmsStatus'] ?? ''))));
		if ($id === '' || in_array($state, self::DELIVERED_STATUSES, true) === false) {
			return null;
		}

		return ['id' => $id, 'payload' => $payload];
	}//end deliveredEvent()

	/**
	 * The outbound message the provider id names on this provider, when no cost was captured for it yet.
	 *
	 * @param string $externalMessageId The provider's message id.
	 * @param string $providerId        The channelProvider the webhook arrived on.
	 *
	 * @return array<string, mixed>|null The message row.
	 */
	private function uncostedMessage(string $externalMessageId, string $providerId): array|null {
		foreach ($this->messageRows(externalMessageId: $externalMessageId, providerId: $providerId) as $row) {
			$message = $this->toArray(value: $row);
			if (isset($message['metadata']['costSource']) === true) {
				return null;
			}

			return $message;
		}

		return null;
	}//end uncostedMessage()

	/**
	 * The outbound messages carrying the provider's message id, sent through this provider.
	 *
	 * The lookup runs without RBAC and multitenancy, so the provider filter is what keeps
	 * one provider's verified webhook from costing another provider's message.
	 *
	 * @param string $externalMessageId The provider's message id.
	 * @param string $providerId        The channelProvider the webhook arrived on.
	 *
	 * @return iterable<mixed> The rows, none when OpenRegister is unavailable or the lookup fails.
	 */
	private function messageRows(string $externalMessageId, string $providerId): iterable {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$filter = $this->messageFilter(externalMessageId: $externalMessageId, providerId: $providerId);
			return $objectService->findAll(config: $filter, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning('DeliveryCostRecorder.messageRows: findAll failed', ['exception' => $e->getMessage()]);
			return [];
		}
	}//end messageRows()

	/**
	 * The lookup config for an outbound message.
	 *
	 * @param string $externalMessageId The provider's message id.
	 * @param string $providerId        The channelProvider the message was sent through.
	 *
	 * @return array{filters: array<string, string>} The config.
	 */
	private function messageFilter(string $externalMessageId, string $providerId): array {
		return [
			'filters' => [
				'externalMessageId' => $externalMessageId,
				'providerId' => $providerId,
				'direction' => 'outbound',
				'register' => $this->getRegisterSlug(),
				'schema' => $this->messageSchema(),
			],
		];
	}//end messageFilter()

	/**
	 * Save the message with its captured cost.
	 *
	 * @param array<string, mixed> $message  The message row.
	 * @param array<string, mixed> $captured The captured costEur and metadata.
	 *
	 * @return bool True when the save succeeded.
	 */
	private function saveCost(array $message, array $captured): bool {
		$message['costEur'] = $captured['costEur'];
		$message['metadata'] = array_merge((array)($message['metadata'] ?? []), $captured['metadata']);
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return false;
		}

		return $this->saveRow(objectService: $objectService, message: $message);
	}//end saveCost()

	/**
	 * Save a message row; a failed save is logged.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $message       The message row.
	 *
	 * @return bool True when the save succeeded.
	 */
	private function saveRow(object $objectService, array $message): bool {
		$id = $this->extractId(payload: $message);
		try {
			$objectService->saveObject(object: $message, options: $this->saveOptions(id: $id));
		} catch (Throwable $e) {
			$this->logger->warning('DeliveryCostRecorder.saveRow: save failed', ['id' => $id, 'exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveRow()

	/**
	 * The save options that update the message with this id.
	 *
	 * @param string $id The message uuid, or an empty string.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(string $id): ObjectSaveOptions {
		$uuid = null;
		if ($id !== '') {
			$uuid = $id;
		}

		$target = new ObjectFindTarget(register: $this->getRegisterSlug(), schema: $this->messageSchema());
		return new ObjectSaveOptions(target: $target, uuid: $uuid);
	}//end saveOptions()

	/**
	 * The configured message schema slug.
	 *
	 * @return string The slug.
	 */
	private function messageSchema(): string {
		return $this->resolveSchemaSlug(key: 'message_schema', default: self::DEFAULT_SCHEMA_SLUG);
	}//end messageSchema()

	/**
	 * A webhook body as an array: JSON, or form-encoded as Twilio posts it.
	 *
	 * @param string $rawBody The body.
	 *
	 * @return array<string, mixed> The decoded body.
	 */
	private function decodeBody(string $rawBody): array {
		$trimmed = trim($rawBody);
		$parsed = [];
		if (str_starts_with($trimmed, '{') === false) {
			parse_str($trimmed, $parsed);
			return $parsed;
		}

		$decoded = json_decode($trimmed, true);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return [];
	}//end decodeBody()
}//end class
