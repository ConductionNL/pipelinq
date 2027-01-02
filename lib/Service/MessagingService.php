<?php

/**
 * Pipelinq MessagingService.
 *
 * Server-side orchestration for the agent send surface (REQ-OM-003/004): it
 * loads the target contact (per-object guard), routes a send to the SMS /
 * WhatsApp adapter with the outbound-audit send context, sanitises the adapter
 * outcome so no raw vendor error or credential ever leaves the app, computes
 * the composer preflight facts (available channels, session-window state, per
 * channel consent, approved templates) and runs the zero-cost provider
 * connectivity test through OpenRegister's MessageDispatchProvider leaf. All
 * consent / budget / template / failover gating stays inside the adapters —
 * this service never talks to a provider directly and never decides compliance.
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
 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCA\OpenRegister\Service\Integration\Providers\OutboundMessage;
use OCA\Pipelinq\Kernel\Contracts\ChannelProviderRepositoryInterface;
use OCA\Pipelinq\Kernel\Contracts\MessagingServiceInterface;
use OCA\Pipelinq\Service\Messaging\MessageContent;
use OCA\Pipelinq\Service\Messaging\MessageRoute;
use OCA\Pipelinq\Util\ConfiguredSchemaSlug;
use OCA\Pipelinq\Util\PayloadToArray;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Orchestrates the send / preflight / consent / provider-test surface.
 *
 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Wires the two adapters +
 *  consent + provider repository + OpenRegister into one send surface.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Cohesive send-surface
 *  orchestration kept in small single-purpose methods.
 */
class MessagingService implements MessagingServiceInterface {
	use PayloadToArray;
	use ConfiguredSchemaSlug;

	/**
	 * Messaging outcomes that are passed on as a status alone, by the status they become.
	 *
	 * @var array<string, string>
	 */
	private const PLAIN_OUTCOMES = [
		'consentMissing' => 'consent-missing',
		'budgetExceeded' => 'budget-exceeded',
		'sessionWindowExpired' => 'template-required',
		'noProviderAvailable' => 'no-provider',
	];

	/**
	 * FQCN of the OpenRegister dispatch leaf used for connectivity tests.
	 *
	 * @var string
	 */
	private const DISPATCH_LEAF_CLASS = 'OCA\\OpenRegister\\Service\\Integration\\Providers\\MessageDispatchProvider';

	/**
	 * Vendor send paths keyed by OpenConnector source slug (connectivity test).
	 *
	 * @var array<string, string>
	 */
	private const SOURCE_TEST_PATHS = [
		'messagebird-sms' => '/messages',
		'cmcom-sms' => '/v1.0/message',
		'twilio-sms' => '/2010-04-01/Accounts/test/Messages.json',
		'whatsapp-cloud-api' => '/messages',
		'whatsapp-bsp' => '/messages',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (OR services).
	 * @param IAppConfig $appConfig App config.
	 * @param ChannelProviderRepositoryInterface $providerRepo Provider read-side.
	 * @param SmsAdapter $smsAdapter SMS adapter.
	 * @param WhatsAppAdapter $whatsAppAdapter WhatsApp adapter.
	 * @param ConsentService $consentService Consent gate + records.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private ContainerInterface $container,
		private IAppConfig $appConfig,
		private ChannelProviderRepositoryInterface $providerRepo,
		private SmsAdapter $smsAdapter,
		private WhatsAppAdapter $whatsAppAdapter,
		private ConsentService $consentService,
		private LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Load a contact / client object by id (per-object accessibility guard).
	 *
	 * Returns null when OpenRegister is absent, the register is unconfigured,
	 * or the object does not exist — the caller treats null as "not accessible"
	 * and refuses before any adapter is invoked (no-admin-idor).
	 *
	 * @param string $contactId Contact or client UUID.
	 *
	 * @return array<string, mixed>|null The object, or null.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
	 */
	#[Override]
	public function loadContact(string $contactId): ?array {
		if ($contactId === '') {
			return null;
		}

		$register = $this->registerSlug();
		if ($register === '') {
			return null;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		$schemas = [
			$this->resolveSchemaSlug(key: 'contact_schema', default: 'contact'),
			$this->resolveSchemaSlug(key: 'client_schema', default: 'client'),
		];

		return $this->findInSchemas(objectService: $objectService, contactId: $contactId, target: ['register' => $register, 'schemas' => $schemas]);
	}//end loadContact()

	/**
	 * The first object with the id across the schemas, as an array, or null.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param string               $contactId     Contact or client UUID.
	 * @param array<string, mixed> $target        Keys: register, schemas (in lookup order).
	 *
	 * @return array<string, mixed>|null
	 */
	private function findInSchemas(object $objectService, string $contactId, array $target): array|null {
		foreach ($target['schemas'] as $schema) {
			try {
				$entity = $objectService->find(id: $contactId, options: new ObjectFindOptions(register: $target['register'], schema: $schema));
			} catch (Throwable $e) {
				$entity = null;
			}

			if ($entity !== null) {
				return $this->toArray(value: $entity);
			}
		}

		return null;
	}//end findInSchemas()

	/**
	 * The channels that currently have at least one active provider.
	 *
	 * @return array{sms: bool, whatsapp: bool} Channel availability.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-003-agent-send-surface-on-client-and-contact-detail
	 */
	public function availableChannels(): array {
		$sms = ($this->providerRepo->listActive(kind: 'sms') !== []);
		$cloud = $this->providerRepo->listActive(kind: 'whatsapp-cloud-api');
		$bsp = $this->providerRepo->listActive(kind: 'whatsapp-bsp');
		$whatsapp = ($cloud !== [] || $bsp !== []);

		return ['sms' => $sms, 'whatsapp' => $whatsapp];
	}//end availableChannels()

	/**
	 * Composer preflight facts for one contact.
	 *
	 * @param string $contactId Contact UUID (already access-guarded by the caller).
	 *
	 * @return array{
	 *     channels: array{sms: bool, whatsapp: bool},
	 *     whatsappSessionOpen: bool,
	 *     consent: array{sms: string, whatsapp: string},
	 *     templates: array<int, array<string, mixed>>
	 * } Preflight facts.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
	 */
	#[Override]
	public function preflight(string $contactId): array {
		return [
			'channels' => $this->availableChannels(),
			'whatsappSessionOpen' => $this->whatsAppAdapter->isWithinSessionWindow(contactId: $contactId),
			'consent' => [
				'sms' => $this->consentService->latestState(contactId: $contactId, channel: 'sms'),
				'whatsapp' => $this->consentService->latestState(contactId: $contactId, channel: 'whatsapp'),
			],
			'templates' => $this->approvedTemplates(),
		];
	}//end preflight()

	/**
	 * Send a message, delegating all gating to the adapters (REQ-OM-004).
	 *
	 * @param MessageRoute   $route   The contact, pinned vendor, linked client and reply target.
	 * @param MessageContent $content The channel, text and template.
	 * @param string         $actor   Acting user id (audit).
	 *
	 * @return array{status: string, messageId?: string, reason?: string} Sanitised outcome.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-004-server-side-send-endpoint
	 */
	#[Override]
	public function send(MessageRoute $route, MessageContent $content, string $actor): array {
		$context = $route->adapterContext(agent: $actor);

		if ($content->channel === 'sms') {
			$outcome = $this->smsAdapter->send(
				contact: $route->contact,
				body: $content->body,
				providerHint: $route->providerHint,
				context: $context
			);
			return $this->sanitiseOutcome(outcome: $outcome);
		}

		if ($content->channel === 'whatsapp') {
			$outcome = $this->whatsAppAdapter->send(
				contact: $route->contact,
				body: $content->body,
				templateId: $content->templateId,
				parameters: $content->parameters,
				context: $context
			);
			return $this->sanitiseOutcome(outcome: $outcome);
		}

		return ['status' => 'unsupported-channel'];
	}//end send()

	/**
	 * Load one channelMessage row through the register RBAC.
	 *
	 * @param string $messageId The message UUID.
	 *
	 * @return array<string, mixed>|null The row, or null when absent or not readable.
	 *
	 * @spec openspec/specs/messaging-saved-replies/spec.md#requirement-an-agent-sends-a-failed-message-again-req-msr-006
	 */
	#[Override]
	public function loadMessage(string $messageId): ?array {
		$objectService = $this->objectService();
		if ($messageId === '' || $objectService === null) {
			return null;
		}

		try {
			$entity = $objectService->find(
				id: $messageId,
				options: new ObjectFindOptions(register: $this->registerSlug(), schema: $this->messageSchema())
			);
		} catch (Throwable $e) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(value: $entity);
	}//end loadMessage()

	/**
	 * Why a message may not be sent again, or null when it may.
	 *
	 * @param array<string, mixed> $message The channelMessage row.
	 *
	 * @return string|null `inbound`, `not-failed`, `already-resent` or null.
	 *
	 * @spec openspec/specs/messaging-saved-replies/spec.md#requirement-an-agent-sends-a-failed-message-again-req-msr-006
	 */
	#[Override]
	public function resendRefusal(array $message): ?string {
		if (($message['direction'] ?? '') !== 'outbound') {
			return 'inbound';
		}

		if (in_array(($message['deliveryStatus'] ?? ''), ['failed', 'expired'], true) === false) {
			return 'not-failed';
		}

		$metadata = $message['metadata'] ?? [];
		if (is_array($metadata) === true && (string)($metadata['resentAs'] ?? '') !== '') {
			return 'already-resent';
		}

		return null;
	}//end resendRefusal()

	/**
	 * Send a failed message again through the normal send() and its checks.
	 *
	 * A template row repeats its template with the stored parameters; any
	 * other row repeats its text. On success the new row carries
	 * `metadata.resendOf` and the failed row `metadata.resentAs`; the failed
	 * row keeps its delivery status.
	 *
	 * @param array<string, mixed> $message The failed row (refusals already checked).
	 * @param array<string, mixed> $contact The contact, loaded through the RBAC.
	 * @param string $actor Acting user id.
	 *
	 * @return array{status: string, messageId?: string, reason?: string} Sanitised outcome.
	 *
	 * @spec openspec/specs/messaging-saved-replies/spec.md#requirement-an-agent-sends-a-failed-message-again-req-msr-006
	 */
	#[Override]
	public function resend(array $message, array $contact, string $actor): array {
		$channel = (string)($message['channel'] ?? '');

		$outcome = $this->send(
			route: new MessageRoute(contact: $contact),
			content: $this->resendContent(message: $message, channel: $channel),
			actor: $actor
		);

		$newId = (string)($outcome['messageId'] ?? '');
		if ($outcome['status'] === 'sent' && $newId !== '') {
			$this->linkResend(original: $message, newId: $newId);
		}

		return $outcome;
	}//end resend()

	/**
	 * The content to send a failed row again: its WhatsApp template, else its text.
	 *
	 * @param array<string, mixed> $message The failed row.
	 * @param string               $channel Its channel.
	 *
	 * @return MessageContent
	 */
	private function resendContent(array $message, string $channel): MessageContent {
		$templateId = $this->resendTemplateId(message: $message, channel: $channel);
		$body = '';
		$parameters = [];
		$template = null;
		if ($templateId === '') {
			$body = (string)($message['body'] ?? '');
		}

		if ($templateId !== '') {
			$parameters = array_values(array_map('strval', (array)($message['templateParameters'] ?? [])));
			$template = $templateId;
		}

		return new MessageContent(channel: $channel, body: $body, templateId: $template, parameters: $parameters);
	}//end resendContent()

	/**
	 * The template a failed row is sent again with: its own on WhatsApp, '' otherwise.
	 *
	 * @param array<string, mixed> $message The failed row.
	 * @param string               $channel Its channel.
	 *
	 * @return string
	 */
	private function resendTemplateId(array $message, string $channel): string {
		$templateId = (string)($message['templateId'] ?? '');
		if ($channel !== 'whatsapp' || $templateId === '') {
			$templateId = '';
		}

		return $templateId;
	}//end resendTemplateId()

	/**
	 * Link a failed row and the row that sent it again, both ways.
	 *
	 * @param array<string, mixed> $original The failed row.
	 * @param string $newId The new row's id.
	 *
	 * @return void
	 */
	private function linkResend(array $original, string $newId): void {
		$originalId = (string)($original['id'] ?? ($original['uuid'] ?? ''));
		$this->mergeMetadata(row: $original, rowId: $originalId, fields: ['resentAs' => $newId]);

		$new = $this->loadMessage(messageId: $newId);
		if ($new !== null) {
			$this->mergeMetadata(row: $new, rowId: $newId, fields: ['resendOf' => $originalId]);
		}
	}//end linkResend()

	/**
	 * Save a message row with fields added to its metadata.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string $rowId Its id.
	 * @param array<string, string> $fields Metadata fields to add.
	 *
	 * @return void
	 */
	private function mergeMetadata(array $row, string $rowId, array $fields): void {
		$objectService = $this->objectService();
		if ($objectService === null || $rowId === '') {
			return;
		}

		$row['metadata'] = $this->mergedMetadata(row: $row, fields: $fields);
		try {
			$this->saveMessageRow(objectService: $objectService, row: $row, rowId: $rowId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'MessagingService.resend: could not link the resent message',
				['messageId' => $rowId, 'exception' => $e->getMessage()]
			);
		}
	}//end mergeMetadata()

	/**
	 * Save a message row under its id in the message schema.
	 *
	 * @param object               $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $row           The row.
	 * @param string               $rowId         Its id.
	 *
	 * @return void
	 */
	private function saveMessageRow(object $objectService, array $row, string $rowId): void {
		$objectService->saveObject(
			object: $row,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->registerSlug(), schema: $this->messageSchema()),
				uuid: $rowId
			)
		);
	}//end saveMessageRow()

	/**
	 * The row's metadata with the fields laid over it; a non-array metadata counts as empty.
	 *
	 * @param array<string, mixed> $row    The message row.
	 * @param array<string, mixed> $fields The fields to set.
	 *
	 * @return array<string, mixed> The merged metadata.
	 */
	private function mergedMetadata(array $row, array $fields): array {
		$metadata = $row['metadata'] ?? [];
		if (is_array($metadata) === false) {
			$metadata = [];
		}

		return array_merge($metadata, $fields);
	}//end mergedMetadata()

	/**
	 * The channelMessage schema slug.
	 *
	 * @return string Slug.
	 */
	private function messageSchema(): string {
		return $this->resolveSchemaSlug(key: 'message_schema', default: 'channelMessage');
	}//end messageSchema()

	/**
	 * Run the zero-cost connectivity test for a provider through the OR leaf.
	 *
	 * For a mock-flagged source the leaf short-circuits and returns the canned
	 * vendor-shaped body (reachable + mock badge). A degraded leaf result
	 * surfaces the cause without any Throwable reaching the caller.
	 *
	 * @param array<string, mixed> $provider The channelProvider row.
	 *
	 * @return array{reachable: bool, mock?: bool, cause?: string} Test result.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-002-zero-cost-provider-connectivity-test
	 */
	#[Override]
	public function runProviderTest(array $provider): array {
		$source = (string)($provider['sourceId'] ?? '');
		if ($source === '') {
			return ['reachable' => false, 'cause' => 'no-source-configured'];
		}

		$leaf = $this->dispatchLeaf();
		if ($leaf === null) {
			return ['reachable' => false, 'cause' => 'leaf-unavailable'];
		}

		return $this->testDispatch(leaf: $leaf, source: $source);
	}//end runProviderTest()

	/**
	 * The OR dispatch leaf, or null when OpenRegister does not provide it.
	 *
	 * @return MessageDispatchProvider|null
	 */
	private function dispatchLeaf(): MessageDispatchProvider|null {
		if (class_exists(self::DISPATCH_LEAF_CLASS) === false) {
			return null;
		}

		try {
			$leaf = $this->container->get(self::DISPATCH_LEAF_CLASS);
		} catch (Throwable $e) {
			return null;
		}

		// Narrow with instanceof against the stubbed contract rather than method_exists:
		// the same runtime guard for a soft dependency (false, not a fatal, when
		// OpenRegister is absent) but one phpstan can narrow from, so the dispatch
		// call below is genuinely type-checked instead of resolving to stdClass.
		if (($leaf instanceof MessageDispatchProvider) === false) {
			return null;
		}

		return $leaf;
	}//end dispatchLeaf()

	/**
	 * Send the zero-cost test request through the leaf and read the answer.
	 *
	 * @param MessageDispatchProvider $leaf   The OR dispatch leaf.
	 * @param string                  $source The provider's source id.
	 *
	 * @return array{reachable: bool, mock?: bool, cause?: string} Test result.
	 */
	private function testDispatch(MessageDispatchProvider $leaf, string $source): array {
		$path = (self::SOURCE_TEST_PATHS[$source] ?? '/messages');
		$body = ['validate' => true, 'recipients' => ['+31600000000'], 'body' => 'pipelinq connectivity test'];

		try {
			$result = $leaf->dispatch(source: $source, message: new OutboundMessage(path: $path, body: $body));
		} catch (Throwable $e) {
			$this->logger->warning('MessagingService.runProviderTest: dispatch threw', ['source' => $source, 'error' => $e->getMessage()]);
			return ['reachable' => false, 'cause' => 'dispatch-error'];
		}

		return $this->providerTestResult(result: $result);
	}//end testDispatch()

	/**
	 * Read a test dispatch's answer: unreachable with its cause, or reachable (and whether it is a mock).
	 *
	 * @param array<string, mixed> $result The leaf's dispatch result.
	 *
	 * @return array{reachable: bool, mock?: bool, cause?: string} Test result.
	 */
	private function providerTestResult(array $result): array {
		if (($result['unavailable'] ?? false) === true) {
			return ['reachable' => false, 'cause' => (string)($result['cause'] ?? 'unknown')];
		}

		$response = $result['response'] ?? [];
		return ['reachable' => true, 'mock' => $this->looksLikeMock(response: $response)];
	}//end providerTestResult()

	/**
	 * The inbound webhook URLs to paste into the provider console.
	 *
	 * @param string $providerId Provider UUID.
	 * @param string $kind Provider kind (`sms` / `whatsapp-*`).
	 *
	 * @return array<string, string> Channel → relative webhook path.
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#requirement-req-om-001-messaging-provider-administration
	 */
	public function webhookUrls(string $providerId, string $kind): array {
		$urls = [];
		if ($kind === 'sms') {
			$urls['sms'] = '/apps/pipelinq/api/messaging-webhooks/sms/' . $providerId;
			return $urls;
		}

		$urls['whatsapp'] = '/apps/pipelinq/api/messaging-webhooks/whatsapp/' . $providerId;
		return $urls;
	}//end webhookUrls()

	/**
	 * Whether a leaf response body looks like a mock-mode canned response.
	 *
	 * @param mixed $response The leaf response payload.
	 *
	 * @return bool True when it carries a MOCK-flagged id.
	 */
	private function looksLikeMock(mixed $response): bool {
		$encoded = json_encode($response);
		if (is_string($encoded) === false) {
			return false;
		}

		return (stripos($encoded, 'mock') !== false);
	}//end looksLikeMock()

	/**
	 * The approved messageTemplate rows (for the composer template picker).
	 *
	 * @return array<int, array<string, mixed>> Approved templates.
	 */
	private function approvedTemplates(): array {
		return array_values(array_map(
			function (mixed $row): array {
				$arr = $this->toArray(value: $row);
				return [
					'id' => (string)($arr['uuid'] ?? ($arr['id'] ?? '')),
					'externalId' => (string)($arr['externalId'] ?? ''),
					'language' => (string)($arr['language'] ?? ''),
					'body' => (string)($arr['body'] ?? ''),
				];
			},
			[...$this->approvedTemplateRows()]
		));
	}//end approvedTemplates()

	/**
	 * The approved messageTemplate rows as the store returns them, none when the store is not there.
	 *
	 * @return iterable<int|string, mixed> The rows.
	 */
	private function approvedTemplateRows(): iterable {
		$objectService = $this->objectService();
		$register = $this->registerSlug();
		if ($objectService === null || $register === '') {
			return [];
		}

		try {
			return ($objectService->findAll(config: ['filters' => $this->approvedTemplateFilters(register: $register)]) ?? []);
		} catch (Throwable $e) {
			return [];
		}
	}//end approvedTemplateRows()

	/**
	 * The filters that select the approved templates of a register.
	 *
	 * @param string $register The register slug.
	 *
	 * @return array<string, string> The filters.
	 */
	private function approvedTemplateFilters(string $register): array {
		return [
			'status' => 'approved',
			'register' => $register,
			'schema' => $this->resolveSchemaSlug(key: 'messageTemplate_schema', default: 'messageTemplate'),
		];
	}//end approvedTemplateFilters()

	/**
	 * Map a raw adapter outcome onto a client-safe envelope (no vendor text).
	 *
	 * @param array<string, mixed> $outcome Raw adapter outcome.
	 *
	 * @return array{status: string, messageId?: string, reason?: string} Sanitised.
	 */
	private function sanitiseOutcome(array $outcome): array {
		$status = (string)($outcome['status'] ?? '');

		if ($status === 'sent') {
			return ['status' => 'sent', 'messageId' => (string)($outcome['messageId'] ?? '')];
		}

		if (isset(self::PLAIN_OUTCOMES[$status]) === true) {
			return ['status' => self::PLAIN_OUTCOMES[$status]];
		}

		if (in_array($status, ['templateNotFound', 'templateNotApproved', 'templateParameterMismatch'], true) === true) {
			return ['status' => 'template-invalid', 'reason' => $status];
		}

		return ['status' => 'failed'];
	}//end sanitiseOutcome()

	/**
	 * Resolve the OpenRegister ObjectService lazily.
	 *
	 * @return object|null Service or null.
	 */
	private function objectService(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (Throwable $e) {
			return null;
		}
	}//end objectService()

	/**
	 * The pipelinq register slug (app-config overridable).
	 *
	 * Fails closed on a blanked override. Passing the built-in slug as
	 * getValueString()'s default only covers an ABSENT key: a key that is
	 * present but set to an empty string returns '' verbatim, and none of the
	 * callers here check for that. An empty register is not the same as "no
	 * register" to OpenRegister — ObjectService skips setRegister() for an
	 * empty value, so the query silently inherits whatever register context an
	 * earlier call in the same request left on the shared service instance.
	 * Normalising '' back to the built-in slug, exactly as the sibling
	 * resolveSchemaSlug() already does, keeps every call scoped.
	 *
	 * @return string Slug; never empty.
	 */
	private function registerSlug(): string {
		return $this->resolveSchemaSlug(key: 'register', default: 'pipelinq');
	}//end registerSlug()
}//end class
