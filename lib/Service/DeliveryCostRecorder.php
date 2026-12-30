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
	 * @param string $rawBody    The webhook body (JSON or form-encoded).
	 * @param string $providerId channelProvider UUID the webhook arrived on.
	 * @param string $vendor     Vendor key of the provider (twilio, meta, ...).
	 * @param string $channel    `whatsapp` or `sms`.
	 *
	 * @return array{costRecorded: bool}|null Null when the body is not a delivery event.
	 *
	 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
	 */
	public function recordFromWebhook(string $rawBody, string $providerId, string $vendor, string $channel): array|null {
		$event = $this->deliveryEvent(rawBody: $rawBody);
		if ($event === null) {
			return null;
		}

		return ['costRecorded' => $this->recordEvent(event: $event, providerId: $providerId, route: new MessageRoute(vendor: $vendor, channel: $channel))];
	}//end recordFromWebhook()

	/**
	 * Capture, save and budget the cost of one delivery event.
	 *
	 * @param array{id: string, payload: array<string, mixed>} $event      The delivery event.
	 * @param string                                           $providerId Provider UUID.
	 * @param MessageRoute                                     $route      The vendor and channel.
	 *
	 * @return bool True when a cost was recorded now.
	 */
	private function recordEvent(array $event, string $providerId, MessageRoute $route): bool {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return false;
		}

		$message = $this->findMessage(objectService: $objectService, externalMessageId: $event['id']);
		if ($message === null || $this->hasCost(message: $message) === true) {
			return false;
		}

		$captured = $this->costCapture->capture(
			payload: $event['payload'],
			message: new DeliveredMessage(route: $route, tariff: new MessageTariff(category: $this->category(payload: $event['payload']))),
		);
		$message['costEur'] = $captured['costEur'];
		$message['metadata'] = array_merge((array)($message['metadata'] ?? []), $captured['metadata']);
		if ($this->saveMessage(objectService: $objectService, message: $message) === false) {
			return false;
		}

		$this->budgetService->recordCost(
			tenantId: $this->getTenantId(),
			providerId: $providerId,
			costEur: $captured['costEur'],
		);

		return true;
	}//end recordEvent()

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
			return $this->event(id: (string)($status['id'] ?? ''), state: (string)($status['status'] ?? ''), payload: $status);
		}

		$id = (string)($decoded['MessageSid'] ?? ($decoded['SmsSid'] ?? ($decoded['externalMessageId'] ?? '')));
		$state = (string)($decoded['MessageStatus'] ?? ($decoded['SmsStatus'] ?? ($decoded['status'] ?? '')));
		if (isset($decoded['Body']) === true || isset($decoded['body']) === true) {
			return null;
		}

		return $this->event(id: $id, state: $state, payload: $decoded);
	}//end deliveryEvent()

	/**
	 * A delivery event when the message is named and reported as delivered.
	 *
	 * @param string               $id      The provider's message id.
	 * @param string               $state   The reported delivery state.
	 * @param array<string, mixed> $payload The event payload to read the cost from.
	 *
	 * @return array{id: string, payload: array<string, mixed>}|null The event.
	 */
	private function event(string $id, string $state, array $payload): array|null {
		if ($id === '' || in_array(strtolower($state), self::DELIVERED_STATUSES, true) === false) {
			return null;
		}

		return ['id' => $id, 'payload' => $payload];
	}//end event()

	/**
	 * The template category a Meta status reports, or the default.
	 *
	 * @param array<string, mixed> $payload The event payload.
	 *
	 * @return string The category.
	 */
	private function category(array $payload): string {
		$category = (string)($payload['pricing']['category'] ?? '');
		if ($category !== '') {
			return $category;
		}

		return (new MessageTariff())->category;
	}//end category()

	/**
	 * Whether the message already carries a captured cost.
	 *
	 * @param array<string, mixed> $message The message row.
	 *
	 * @return bool True when its cost was captured earlier.
	 */
	private function hasCost(array $message): bool {
		$metadata = (array)($message['metadata'] ?? []);
		return isset($metadata['costSource']) === true;
	}//end hasCost()

	/**
	 * The outbound message the provider id names.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $externalMessageId The provider's message id.
	 *
	 * @return array<string, mixed>|null The message row, or null when none matches.
	 */
	private function findMessage(object $objectService, string $externalMessageId): array|null {
		try {
			$rows = $objectService->findAll(
				config: ['filters' => [
					'externalMessageId' => $externalMessageId,
					'direction' => 'outbound',
					'register' => $this->getRegisterSlug(),
					'schema' => $this->messageSchema(),
				]],
				_rbac: false,
				_multitenancy: false,
			);
		} catch (Throwable $e) {
			$this->logger->warning('DeliveryCostRecorder.findMessage: findAll failed', ['exception' => $e->getMessage()]);
			return null;
		}

		foreach ($rows as $row) {
			return $this->toArray(value: $row);
		}

		return null;
	}//end findMessage()

	/**
	 * Save the message with its captured cost.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $message       The message row.
	 *
	 * @return bool True when the save succeeded.
	 */
	private function saveMessage(object $objectService, array $message): bool {
		$id = $this->extractId(payload: $message);
		$uuid = null;
		if ($id !== '') {
			$uuid = $id;
		}

		try {
			$objectService->saveObject(
				object: $message,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $this->getRegisterSlug(), schema: $this->messageSchema()),
					uuid: $uuid,
				),
			);
		} catch (Throwable $e) {
			$this->logger->warning('DeliveryCostRecorder.saveMessage: save failed', ['id' => $id, 'exception' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end saveMessage()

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
		if ($trimmed === '') {
			return [];
		}

		if ($trimmed[0] === '{' || $trimmed[0] === '[') {
			$decoded = json_decode($trimmed, true);
			if (is_array($decoded) === true) {
				return $decoded;
			}

			return [];
		}

		$parsed = [];
		parse_str($trimmed, $parsed);
		return $parsed;
	}//end decodeBody()
}//end class
