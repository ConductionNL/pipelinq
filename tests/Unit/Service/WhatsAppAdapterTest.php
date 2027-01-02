<?php

/**
 * Unit tests for WhatsAppAdapter.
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
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\BudgetService;
use OCA\Pipelinq\Service\ChannelProviderRepository;
use OCA\Pipelinq\Service\ConsentService;
use OCA\Pipelinq\Service\Consent\ConsentSubject;
use OCA\Pipelinq\Service\ContactmomentService;
use OCA\Pipelinq\Service\DeliveryCostRecorder;
use OCA\Pipelinq\Service\DeliveryWebhook;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\PhoneNormaliser;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Tests\Unit\Support\FakeMessagingAccount;
use OCA\Pipelinq\Service\WhatsAppAdapter;
use OCA\Pipelinq\Service\Provider\PermanentSmsProviderException;
use OCA\Pipelinq\Service\WhatsAppProviderClient;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for WhatsAppAdapter — template lookup + parameter
 * validation, session-window enforcement, inbound signature
 * verification, placeholder contact creation.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
class WhatsAppAdapterTest extends TestCase {

	/**
	 * The ticket intake, when a test registers one.
	 *
	 * @var \OCA\Pipelinq\Service\InboundTicketService|null
	 */
	private ?\OCA\Pipelinq\Service\InboundTicketService $intake = null;

	/**
	 * How many more times the container hands out the ObjectService; null is unlimited.
	 *
	 * @var int|null
	 */
	private ?int $objectServiceLookupsLeft = null;
	private ContainerInterface $container;
	private IAppConfig $appConfig;
	private ChannelProviderRepository $providerRepo;
	private WhatsAppProviderClient $providerClient;
	private ConsentService $consentService;
	private BudgetService $budgetService;
	private NotificationService $notificationService;
	private LoggerInterface $logger;
	private ContactmomentService $contactmoments;
	private FakeMessagingAccount $messaging;
	private object $objectService;
	private WhatsAppAdapter $adapter;

	/**
	 * setUp.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->providerRepo = $this->createMock(ChannelProviderRepository::class);
		$this->providerClient = $this->createMock(WhatsAppProviderClient::class);
		$this->consentService = $this->createMock(ConsentService::class);
		$this->budgetService = $this->createMock(BudgetService::class);
		$this->notificationService = $this->createMock(NotificationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->contactmoments = $this->createMock(ContactmomentService::class);
		$this->messaging = (new FakeMessagingAccount($this))->usable();

		$this->objectService = new class {
			/** @var array<string, array<string, mixed>> */
			public array $store = [];

			/** @var array<int, array<string, mixed>> */
			public array $inboundMessages = [];

			/**
			 * Every call with the access flags it was made with.
			 *
			 * @var array<int, array{call: string, _rbac: bool, _multitenancy: bool}>
			 */
			public array $access = [];

			/**
			 * The messaging account world, to stamp each call with the acting user.
			 *
			 * @var FakeMessagingAccount|null
			 */
			public ?FakeMessagingAccount $world = null;

			/**
			 * Contacts by phone number, for the contact lookup.
			 *
			 * @var array<string, string>
			 */
			public array $contacts = [];

			/**
			 * When set, a call it answers true for throws: (call, id or filters or object).
			 *
			 * @var \Closure|null
			 */
			public ?\Closure $failWhen = null;

			/**
			 * The open conversations the conversation lookup answers.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $openConversations = [];

			/**
			 * Throw when failWhen says so.
			 *
			 * @param string $call The call.
			 * @param mixed  $arg  Its argument.
			 *
			 * @return void
			 */
			private function maybeFail(string $call, mixed $arg): void {
				if ($this->failWhen !== null && ($this->failWhen)($call, $arg) === true) {
					throw new \RuntimeException($call . ' failed');
				}
			}

			/**
			 * Mock saveObject.
			 *
			 * @param array $object Payload.
			 * @param mixed $register Register.
			 * @param mixed $schema Schema.
			 * @param string|null $uuid Id.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->access[] = ['call' => 'saveObject', '_rbac' => $_rbac, '_multitenancy' => $_multitenancy, 'as' => $this->world?->actingUid()];
				$this->maybeFail('saveObject', $object);
				if ($uuid === null || $uuid === '') {
					$uuid = (string)($object['uuid'] ?? '');
				}
				if ($uuid === '') {
					$uuid = ('row-' . count($this->store));
				}
				$object['uuid'] = $uuid;
				$this->store[$uuid] = $object;
				return $object;
			}

			/**
			 * Mock find.
			 *
			 * @param string $id Id.
			 * @param mixed $register Register.
			 * @param mixed $schema Schema.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$this->access[] = ['call' => 'find', '_rbac' => $_rbac, '_multitenancy' => $_multitenancy, 'as' => $this->world?->actingUid()];
				$this->maybeFail('find', $id);
				return ($this->store[$id] ?? null);
			}

			/**
			 * Mock findAll. For 'inbound' filter return the seeded
			 * inbound messages.
			 *
			 * Mirrors OR's real ObjectService::findAll(array $config): the
			 * data-property filters travel inside $config['filters'].
			 *
			 * @param array<string, mixed> $config Config with a `filters` map.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->access[] = ['call' => 'findAll', '_rbac' => $_rbac, '_multitenancy' => $_multitenancy, 'as' => $this->world?->actingUid()];
				$filters = $config['filters'] ?? [];
				$this->maybeFail('findAll', $filters);
				if (($filters['status'] ?? '') === 'open') {
					return $this->openConversations;
				}
				// The contact schema stores the number under `phone`.
				$phone = (string)($filters['phone'] ?? '');
				if ($phone !== '' && isset($this->contacts[$phone]) === true) {
					return [['uuid' => $this->contacts[$phone], 'phone' => $phone]];
				}
				if (($filters['direction'] ?? '') === 'inbound') {
					return $this->inboundMessages;
				}
				return [];
			}
		};

		$this->objectService->world = $this->messaging;

		$this->container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService' && $this->objectServiceLookupsLeft !== null) {
					if ($this->objectServiceLookupsLeft <= 0) {
						throw new \RuntimeException('OpenRegister is gone');
					}

					$this->objectServiceLookupsLeft--;
				}
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $this->objectService;
				}
				if ($id === 'OCA\\Pipelinq\\Service\\ContactmomentService') {
					return $this->contactmoments;
				}
				if ($id === 'OCA\\Pipelinq\\Service\\MessagingServiceAccount') {
					return $this->messaging->account;
				}
				if ($id === 'OCA\\Pipelinq\\Service\\InboundTicketService' && $this->intake !== null) {
					return $this->intake;
				}
				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$this->appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default) {
				return match ($key) {
					'register' => 'pipelinq',
					'tenant_id' => 'tenant-1',
					'whatsapp.default_language' => 'nl',
					default => $default,
				};
			}
		);

		$this->adapter = new WhatsAppAdapter($this->container,
			$this->appConfig,
			$this->providerRepo,
			$this->providerClient,
			$this->consentService,
			$this->budgetService,
			$this->notificationService,
			$this->logger,
			new PhoneNormaliser($this->appConfig, $this->logger),
			new RegisterResolverService($this->appConfig),);
	}//end setUp()

	/**
	 * parseTemplatePlaceholders counts the distinct {{N}} positions.
	 *
	 * @return void
	 */
	public function testParseTemplatePlaceholders(): void {
		$this->assertSame(0, $this->adapter->parseTemplatePlaceholders('plain text'));
		$this->assertSame(3, $this->adapter->parseTemplatePlaceholders('Beste {{1}}, op {{2}} om {{3}}'));
		// Duplicate placeholders count once.
		$this->assertSame(2, $this->adapter->parseTemplatePlaceholders('{{1}} {{2}} {{1}}'));
	}//end testParseTemplatePlaceholders()

	/**
	 * Template with mismatched parameter count returns
	 * templateParameterMismatch.
	 *
	 * @return void
	 */
	public function testSendTemplateWithMismatchedParameters(): void {
		$template = [
			'uuid' => 'tpl-1',
			'providerId' => 'prov-1',
			'status' => 'approved',
			'externalId' => 'afspraak_bevestiging_nl',
			'language' => 'nl',
			'body' => 'Beste {{1}}, op {{2}} om {{3}}',
		];
		$this->objectService->saveObject($template);

		// Template sends are business-initiated: they now require an
		// opted-in record (canSendBusinessInitiated), gated before the
		// parameter-count check reached below.
		$this->consentService->method('canSend')->willReturn(true);
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([
			['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta'],
		]);

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'',
			'tpl-1',
			['Jan', 'vrijdag'],
		);

		$this->assertSame('templateParameterMismatch', $result['status']);
		$this->assertSame(3, $result['expected']);
		$this->assertSame(2, $result['given']);
	}//end testSendTemplateWithMismatchedParameters()

	/**
	 * Template with `status: pending` is refused.
	 *
	 * @return void
	 */
	public function testSendRefusesPendingTemplate(): void {
		$template = [
			'uuid' => 'tpl-2',
			'providerId' => 'prov-1',
			'status' => 'pending',
			'externalId' => 'pending_tpl',
			'language' => 'nl',
			'body' => 'hi {{1}}',
		];
		$this->objectService->saveObject($template);

		$this->consentService->method('canSend')->willReturn(true);
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);
		$this->providerClient->expects($this->never())->method('sendTemplate');
		$this->providerClient->expects($this->never())->method('sendFreeForm');

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'',
			'tpl-2',
			['Jan'],
		);

		$this->assertSame('templateNotApproved', $result['status']);

		// A rejected template is refused the same way.
		$template['uuid'] = 'tpl-3';
		$template['status'] = 'rejected';
		$this->objectService->saveObject($template);

		$rejected = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'',
			'tpl-3',
			['Jan'],
		);

		$this->assertSame('templateNotApproved', $rejected['status']);
	}//end testSendRefusesPendingTemplate()

	/**
	 * A template send to a contact without an opted-in record is refused
	 * before any provider is tried, even when a reply would be allowed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/outbound-messaging/spec.md#scenario-send-api-refuses-a-business-initiated-whatsapp-without-opt-in
	 */
	public function testATemplateSendWithoutOptInIsRefusedBeforeAnyProvider(): void {
		$this->objectService->saveObject(
			[
				'uuid' => 'tpl-4',
				'providerId' => 'prov-1',
				'status' => 'approved',
				'externalId' => 'welcome',
				'language' => 'nl',
				'body' => 'hi {{1}}',
			]
		);

		$this->consentService->method('canSend')->willReturn(true);
		$this->consentService->expects($this->once())
			->method('canSendBusinessInitiated')
			->with('contact-1', 'whatsapp', '+31611111111')
			->willReturn(false);
		$this->providerClient->expects($this->never())->method('sendTemplate');
		$this->providerClient->expects($this->never())->method('sendFreeForm');

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'',
			'tpl-4',
			['Jan'],
		);

		$this->assertSame(['status' => 'consentMissing'], $result);
	}//end testATemplateSendWithoutOptInIsRefusedBeforeAnyProvider()

	/**
	 * An unknown template is refused before any provider is tried.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateIsNotFound(): void {
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);
		$this->providerClient->expects($this->never())->method('sendTemplate');
		$this->providerRepo->expects($this->never())->method('listActive');

		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], '', 'tpl-missing', []);

		$this->assertSame(['status' => 'templateNotFound'], $result);
	}//end testAnUnknownTemplateIsNotFound()

	/**
	 * A template without a language of its own is sent in the default
	 * language (nl when none is configured), under its external id.
	 *
	 * @return void
	 */
	public function testATemplateWithoutALanguageIsSentInTheDefaultLanguage(): void {
		$this->objectService->saveObject(['uuid' => 'tpl-2', 'status' => 'approved', 'externalId' => 'reminder', 'body' => 'Tot morgen, {{1}}']);
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);
		$this->budgetService->method('canSend')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta']]);
		$sent = [];
		$this->providerClient->method('sendTemplate')->willReturnCallback(
			static function (array $channelProvider, array $send) use (&$sent): array {
				$sent = [$send['phoneNumber'], $send['templateName'], $send['language'], $send['parameters']];
				return ['externalMessageId' => 'wamid.2', 'vendor' => 'meta'];
			}
		);

		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], '', 'tpl-2', ['Jan']);

		$this->assertSame('sent', $result['status']);
		$this->assertSame(['+31611111111', 'reminder', 'nl', ['Jan']], $sent);
	}//end testATemplateWithoutALanguageIsSentInTheDefaultLanguage()

	/**
	 * Free-form send within the 24h session window succeeds.
	 *
	 * @return void
	 */
	public function testSendFreeFormWithinSessionWindow(): void {
		$this->objectService->inboundMessages = [
			[
				'uuid' => 'msg-1',
				'channel' => 'whatsapp',
				'direction' => 'inbound',
				'sentAt' => gmdate('Y-m-d\TH:i:s\Z', (time() - 3600)),
			],
		];

		$this->consentService->method('canSend')->willReturn(true);
		$this->budgetService->method('canSend')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([
			['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta'],
		]);

		$this->providerClient->method('sendFreeForm')
			->willReturn(['externalMessageId' => 'wamid.1', 'vendor' => 'meta']);

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'Hi there',
		);

		$this->assertSame('sent', $result['status']);
		$this->assertSame('wamid.1', $result['externalMessageId']);
	}//end testSendFreeFormWithinSessionWindow()

	/**
	 * The outbound contact moment names the client and agent the caller sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/omnichannel-registratie/spec.md#requirement-outbound-messages-registered-as-contactmomenten
	 */
	public function testTheOutboundContactMomentKeepsTheCallersClientAndAgent(): void {
		$this->objectService->inboundMessages = [
			[
				'uuid' => 'msg-1',
				'channel' => 'whatsapp',
				'direction' => 'inbound',
				'sentAt' => gmdate('Y-m-d\TH:i:s\Z', (time() - 3600)),
			],
		];
		$this->consentService->method('canSend')->willReturn(true);
		$this->budgetService->method('canSend')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([
			['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta'],
		]);
		$this->providerClient->method('sendFreeForm')
			->willReturn(['externalMessageId' => 'wamid.1', 'vendor' => 'meta']);

		$recorded = [];
		$this->contactmoments->expects($this->once())
			->method('recordOutboundMessage')
			->willReturnCallback(
				static function (string $channel, string $subject, string $summary, array $channelMetadata, string $clientId = '', string $agent = '') use (&$recorded): ?string {
					$recorded = ['clientId' => $clientId, 'agent' => $agent];
					return null;
				}
			);

		$result = $this->adapter->send(
			contact: ['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			body: 'Hi there',
			context: ['clientId' => 'cl-1', 'agent' => 'ann'],
		);

		$this->assertSame('sent', $result['status']);
		$this->assertSame(['cl-1', 'ann'], [($recorded['clientId'] ?? null), ($recorded['agent'] ?? null)]);
	}//end testTheOutboundContactMomentKeepsTheCallersClientAndAgent()

	/**
	 * Free-form send outside the 24h session window is refused.
	 *
	 * @return void
	 */
	public function testSendFreeFormOutsideSessionWindow(): void {
		$this->objectService->inboundMessages = [
			[
				'uuid' => 'msg-1',
				'channel' => 'whatsapp',
				'direction' => 'inbound',
				'sentAt' => gmdate('Y-m-d\TH:i:s\Z', (time() - 90000)),
			],
		];

		$this->consentService->method('canSend')->willReturn(true);

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'Hi there',
		);

		$this->assertSame('sessionWindowExpired', $result['status']);
	}//end testSendFreeFormOutsideSessionWindow()

	/**
	 * Free-form send with no prior inbound (no session) is refused.
	 *
	 * @return void
	 */
	public function testSendFreeFormNoSessionRefused(): void {
		$this->consentService->method('canSend')->willReturn(true);

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'Hi',
		);

		$this->assertSame('sessionWindowExpired', $result['status']);
	}//end testSendFreeFormNoSessionRefused()

	/**
	 * Inbound webhook with an invalid signature is rejected.
	 *
	 * @return void
	 */
	public function testInboundWebhookInvalidSignature(): void {
		$this->providerRepo->method('findByIdForWebhook')->willReturn(['uuid' => 'prov-1', 'webhookSecret' => 'secret']);
		$this->providerClient->method('verifySignature')->willReturn(false);

		$result = $this->adapter->handleInboundWebhook('{}', 'sha256=bad', 'prov-1');

		$this->assertSame('invalidSignature', $result['status']);
	}//end testInboundWebhookInvalidSignature()

	/**
	 * The inbound webhook refuses an unknown provider, logs and refuses a bad
	 * signature, and refuses a payload without a sender; nothing is written.
	 *
	 * @return void
	 */
	public function testTheInboundWebhookRefusals(): void {
		$rows = [null, ['uuid' => 'prov-1'], ['uuid' => 'prov-1']];
		$this->providerRepo->method('findByIdForWebhook')->willReturnCallback(static function () use (&$rows): ?array {
			return array_shift($rows);
		});
		$verdicts = [false, true];
		$this->providerClient->method('verifySignature')->willReturnCallback(static function () use (&$verdicts): bool {
			return array_shift($verdicts);
		});
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(static function (string $message, array $context = []) use (&$warnings): void {
			$warnings[] = [$message, $context];
		});

		$this->assertSame(['status' => 'providerUnknown'], $this->adapter->handleInboundWebhook('{}', 's', 'prov-0'));
		$this->assertSame(['status' => 'invalidSignature'], $this->adapter->handleInboundWebhook('{}', 'bad', 'prov-1'));
		$this->assertSame(['status' => 'invalidPayload'], $this->adapter->handleInboundWebhook('{}', 'sha256=ok', 'prov-1'));
		$this->assertSame([['WhatsAppAdapter.handleInboundWebhook: invalid signature', ['providerId' => 'prov-1']]], $warnings);
		$this->assertSame([], $this->objectService->store);
	}//end testTheInboundWebhookRefusals()

	/**
	 * A Meta `messages` callback from the given number with the given text.
	 *
	 * @param string $from Sender as Meta sends it (international, no '+').
	 * @param string $text Message text.
	 *
	 * @return string Raw body.
	 */
	private function metaMessage(string $from, string $text): string {
		return (string)json_encode([
			'entry' => [
				[
					'changes' => [
						[
							'value' => [
								'messages' => [
									['from' => $from, 'text' => ['body' => $text]],
								],
							],
						],
					],
				],
			],
		]);
	}//end metaMessage()

	/**
	 * Stub a signed callback for provider prov-1, found by the webhook lookup.
	 *
	 * @return void
	 */
	private function stubSignedProvider(): void {
		$this->providerRepo->method('findByIdForWebhook')->willReturn(['uuid' => 'prov-1', 'webhookSecret' => 'secret']);
		$this->providerClient->method('verifySignature')->willReturn(true);
	}//end stubSignedProvider()

	/**
	 * The webhook is a PublicPage with no user. Under OpenRegister's RBAC the
	 * provider lookup found nothing, so every real Meta callback, STOP
	 * included, answered providerUnknown. The provider lookup and every read
	 * and write after the signature check run as the system, as the SMS
	 * webhook does since pipelinq#2169.
	 *
	 * @return void
	 */
	public function testInboundWebhookWritesAsTheMessagingServiceAccount(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->providerRepo->expects($this->once())
			->method('findByIdForWebhook')
			->with('prov-1')
			->willReturn(['uuid' => 'prov-1', 'webhookSecret' => 'secret']);
		$this->providerRepo->expects($this->never())->method('findById');
		$this->providerClient->method('verifySignature')->willReturn(true);
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertNotSame([], $this->objectService->access);
		$writes = 0;
		foreach ($this->objectService->access as $access) {
			if ($access['call'] !== 'saveObject') {
				// A lookup is a read and may skip RBAC.
				continue;
			}

			$writes++;
			$this->assertTrue($access['_rbac'], 'a webhook write skipped RBAC');
			$this->assertTrue($access['_multitenancy'], 'a webhook write skipped multitenancy');
			$this->assertSame(FakeMessagingAccount::UID, $access['as'], 'a webhook write ran as somebody else');
		}

		$this->assertGreaterThan(0, $writes);
		$this->assertNull($this->messaging->actingUid(), 'the caller was not restored');
	}//end testInboundWebhookWritesAsTheMessagingServiceAccount()

	/**
	 * A STOP from a known contact is recorded on that contact for the WhatsApp
	 * channel. Meta sends the sender without '+', the lookup asks the schema's
	 * `phone` field for the E.164 form, and optOutRecorded reports the
	 * outcome.
	 *
	 * @return void
	 */
	public function testAStopFromAKnownContactIsRecordedOnTheContact(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->expects($this->once())
			->method('recordOptOut')
			->with($this->callback(fn (ConsentSubject $subject): bool => ($this->equalTo('c-gert'))->evaluate($subject->contactId, '', true) && ($this->equalTo('whatsapp'))->evaluate($subject->channel, '', true) && ($this->equalTo('+31611119999'))->evaluate($subject->address, '', true)), $this->callback(fn (array $grounds): bool => ($this->equalTo('keyword-stop'))->evaluate(($grounds['source']), '', true) && ($this->stringContains('STOP'))->evaluate(($grounds['evidence']), '', true) && ($this->anything())->evaluate(($grounds['legalBasis'] ?? 'consent'), '', true)))
			->willReturn(['store' => 'integriq']);
		$this->contactmoments->expects($this->never())->method('recordInboundFromUnknownNumber');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'STOP'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertTrue($result['optOutRecorded']);
		$this->assertFalse($result['unknownSender']);
	}//end testAStopFromAKnownContactIsRecordedOnTheContact()

	/**
	 * optOutRecorded reports what happened, not that a STOP arrived.
	 *
	 * @return void
	 */
	public function testAStopThatIsNotRecordedIsNotReportedAsRecorded(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->method('recordOptOut')->willReturn(null);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'STOP'), 'sha256=ok', 'prov-1');

		$this->assertFalse($result['optOutRecorded']);
	}//end testAStopThatIsNotRecordedIsNotReportedAsRecorded()

	/**
	 * The opt-out acknowledgement goes to the number that sent the STOP.
	 *
	 * @return void
	 */
	public function testTheOptOutAcknowledgementGoesToTheSender(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->method('recordOptOut')->willReturn(['store' => 'integriq']);
		$this->providerClient->expects($this->once())
			->method('sendFreeForm')
			->with($this->anything(), $this->equalTo('+31611119999'), $this->anything());

		$this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'STOP'), 'sha256=ok', 'prov-1');
	}//end testTheOptOutAcknowledgementGoesToTheSender()

	/**
	 * A STOP from a number that matches no contact is recorded in integriq on
	 * the number itself (E.164, WhatsApp channel), so it is never messaged
	 * again. No contact is created for it.
	 *
	 * @return void
	 */
	public function testAStopFromAnUnknownNumberIsRecordedOnTheNumber(): void {
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->expects($this->once())
			->method('recordOptOut')
			->with($this->callback(fn (ConsentSubject $subject): bool => ($this->equalTo(''))->evaluate($subject->contactId, '', true) && ($this->equalTo('whatsapp'))->evaluate($subject->channel, '', true) && ($this->equalTo('+31699990000'))->evaluate($subject->address, '', true)), $this->callback(fn (array $grounds): bool => ($this->equalTo('keyword-stop'))->evaluate(($grounds['source']), '', true) && ($this->anything())->evaluate(($grounds['evidence']), '', true) && ($this->anything())->evaluate(($grounds['legalBasis'] ?? 'consent'), '', true)))
			->willReturn(['store' => 'integriq']);
		$this->contactmoments->expects($this->never())->method('recordInboundFromUnknownNumber');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31699990000', 'STOP'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertTrue($result['optOutRecorded']);
		$this->assertTrue($result['unknownSender']);
		$this->assertArrayNotHasKey('placeholderCreated', $result);
		foreach ($this->objectService->store as $row) {
			$this->assertArrayNotHasKey('placeholder', $row, 'a placeholder contact was created');
		}
	}//end testAStopFromAnUnknownNumberIsRecordedOnTheNumber()

	/**
	 * Any other message from an unknown number is logged as a new contact
	 * moment for a person to pick up; no contact is created.
	 *
	 * @return void
	 */
	public function testAnotherMessageFromAnUnknownNumberIsLoggedForAPerson(): void {
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$this->consentService->expects($this->never())->method('recordOptOut');
		$this->contactmoments->expects($this->once())
			->method('recordInboundFromUnknownNumber')
			->with(
				$this->equalTo('whatsapp'),
				$this->equalTo('+31699990000'),
				$this->equalTo('Hallo, wie is dit?'),
				$this->isString(),
			)
			->willReturn('cm-1');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31699990000', 'Hallo, wie is dit?'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertTrue($result['unknownSender']);
		$this->assertSame('cm-1', $result['contactMomentId']);
		foreach ($this->objectService->store as $row) {
			$this->assertArrayNotHasKey('placeholder', $row, 'a placeholder contact was created');
		}
	}//end testAnotherMessageFromAnUnknownNumberIsLoggedForAPerson()

	/**
	 * A message from a known contact is not logged as an unknown sender.
	 *
	 * @return void
	 */
	public function testAMessageFromAKnownContactIsNotLoggedAsUnknown(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$this->contactmoments->expects($this->never())->method('recordInboundFromUnknownNumber');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$this->assertFalse($result['unknownSender']);
	}//end testAMessageFromAKnownContactIsNotLoggedAsUnknown()

	/**
	 * An opt-in keyword from a known contact records the opt-in, with the
	 * body as evidence and the sender as the address.
	 *
	 * @return void
	 */
	public function testAnOptInFromAKnownContactIsRecorded(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(true);
		$this->consentService->expects($this->never())->method('recordOptOut');
		$this->consentService->expects($this->once())
			->method('recordOptIn')
			->with($this->callback(fn (ConsentSubject $subject): bool => ($this->equalTo('c-gert'))->evaluate($subject->contactId, '', true) && ($this->equalTo('whatsapp'))->evaluate($subject->channel, '', true) && ($this->equalTo('+31611119999'))->evaluate($subject->address, '', true)), $this->callback(fn (array $grounds): bool => ($this->equalTo('chat-reply'))->evaluate(($grounds['source']), '', true) && ($this->equalTo('Inbound WhatsApp body "START" matched opt-in keyword'))->evaluate(($grounds['evidence']), '', true) && ($this->equalTo('consent'))->evaluate(($grounds['legalBasis'] ?? 'consent'), '', true)));

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'START'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertFalse($result['unknownSender']);
		$this->assertFalse($result['optOutRecorded']);
		$this->assertArrayNotHasKey('contactMomentId', $result);
	}//end testAnOptInFromAKnownContactIsRecorded()

	/**
	 * An opt-in keyword from an unknown number records no opt-in: it is
	 * logged for a person like any other message from that number.
	 *
	 * @return void
	 */
	public function testAnOptInFromAnUnknownNumberIsOnlyLogged(): void {
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(true);
		$this->consentService->expects($this->never())->method('recordOptIn');
		$this->contactmoments->expects($this->once())
			->method('recordInboundFromUnknownNumber')
			->willReturn('cm-7');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31600000001', 'START'), 'sha256=ok', 'prov-1');

		$this->assertTrue($result['unknownSender']);
		$this->assertSame('cm-7', $result['contactMomentId']);
	}//end testAnOptInFromAnUnknownNumberIsOnlyLogged()

	/**
	 * Seed the contact's inbound WhatsApp messages.
	 *
	 * @param array<string, array{0: string, 1: int}> $messages Message id => [body, seconds ago].
	 *
	 * @return void
	 */
	private function seedInbound(array $messages): void {
		$this->objectService->inboundMessages = [];
		foreach ($messages as $id => [$body, $ago]) {
			$this->objectService->inboundMessages[] = [
				'uuid' => $id,
				'contactId' => 'contact-1',
				'channel' => 'whatsapp',
				'direction' => 'inbound',
				'body' => $body,
				'sentAt' => gmdate('Y-m-d\TH:i:s\Z', (time() - $ago)),
			];
		}

		$this->consentService->method('isOptOutKeyword')->willReturnCallback(
			static fn (string $body): bool => strtoupper(trim($body)) === 'STOP'
		);
	}//end seedInbound()

	/**
	 * The free-form send answers which inbound message, as integriq is asked.
	 *
	 * @return string|null The inReplyTo handed to ConsentService::canSend().
	 */
	private function replyTargetOfAFreeFormSend(): ?string {
		$asked = 'not asked';
		$this->consentService->method('canSend')->willReturnCallback(
			static function (string $contactId, string $channel, string $address = '', ?string $inReplyTo = null) use (&$asked): bool {
				$asked = $inReplyTo;
				return false;
			}
		);

		$this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], 'Herinnering');

		return $asked;
	}//end replyTargetOfAFreeFormSend()

	/**
	 * A free-form send after the contact answered STOP is no reply. Integriq
	 * lets a reply through an opt-out, and the STOP itself opened the session,
	 * so live the next WhatsApp after a STOP was sent as an "answer" to it.
	 *
	 * @return void
	 */
	public function testASendAfterAStopIsNoReplyToIt(): void {
		$this->seedInbound(['m-stop' => ['STOP', 60]]);

		$this->assertNull($this->replyTargetOfAFreeFormSend());
	}//end testASendAfterAStopIsNoReplyToIt()

	/**
	 * A question the contact asked before answering STOP is not answerable
	 * as a reply either: the STOP is their latest word.
	 *
	 * @return void
	 */
	public function testAMessageBeforeTheStopIsNoReplyTarget(): void {
		$this->seedInbound(['m-question' => ['Hoe laat is de afspraak?', 600], 'm-stop' => ['STOP', 60]]);

		$this->assertNull($this->replyTargetOfAFreeFormSend());
	}//end testAMessageBeforeTheStopIsNoReplyTarget()

	/**
	 * A message the contact sends after their STOP is a reply target again.
	 *
	 * @return void
	 */
	public function testAMessageAfterTheStopIsAReplyTarget(): void {
		$this->seedInbound(['m-stop' => ['STOP', 600], 'm-later' => ['Ik heb toch een vraag', 60]]);

		$this->assertSame('m-later', $this->replyTargetOfAFreeFormSend());
	}//end testAMessageAfterTheStopIsAReplyTarget()

	/**
	 * Without a usable messaging service account the webhook answers
	 * serviceUnavailable (503, so the provider retries) and writes nothing:
	 * no message, no conversation, no opt-out, no contact moment.
	 *
	 * @return void
	 */
	public function testWithoutAServiceAccountNothingIsWritten(): void {
		$this->messaging->config = [];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->expects($this->never())->method('recordOptOut');
		$this->contactmoments->expects($this->never())->method('recordInboundFromUnknownNumber');

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'STOP'), 'sha256=ok', 'prov-1');

		$this->assertSame('serviceUnavailable', $result['status']);
		foreach ($this->objectService->access as $access) {
			$this->assertNotSame('saveObject', $access['call'], 'something was written without the service account');
		}
	}//end testWithoutAServiceAccountNothingIsWritten()
	/**
	 * A failed template send keeps its parameters on the failed row, so Send
	 * again can repeat the same template with the same values.
	 *
	 * @return void
	 * @spec openspec/specs/messaging-saved-replies/spec.md#requirement-an-agent-sends-a-failed-message-again-req-msr-006
	 */
	public function testAFailedTemplateSendStoresItsParameters(): void {
		$this->objectService->saveObject([
			'uuid' => 'tpl-9',
			'providerId' => 'prov-1',
			'status' => 'approved',
			'externalId' => 'afspraak_nl',
			'language' => 'nl',
			'body' => 'Beste {{1}}, tot {{2}}',
		]);
		$this->consentService->method('canSend')->willReturn(true);
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);
		$this->budgetService->method('canSend')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([
			['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta'],
		]);
		$this->providerClient->method('sendTemplate')
			->willThrowException(new PermanentSmsProviderException('rejected'));

		$result = $this->adapter->send(
			['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'],
			'',
			'tpl-9',
			['Jan', 'vrijdag'],
		);

		$this->assertSame('failed', $result['status']);
		$failed = array_values(array_filter(
			$this->objectService->store,
			static fn (array $row): bool => ($row['deliveryStatus'] ?? '') === 'failed'
		));
		$this->assertCount(1, $failed);
		$this->assertSame(['Jan', 'vrijdag'], $failed[0]['templateParameters']);
	}//end testAFailedTemplateSendStoresItsParameters()
	/**
	 * Send one inbound message from a known contact.
	 *
	 * @param string $body The text.
	 *
	 * @return array<string, mixed> The webhook outcome.
	 */
	private function inboundFromKnownContact(string $body): array {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();

		return $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', $body), 'sha256=ok', 'prov-1');
	}//end inboundFromKnownContact()

	/**
	 * A known contact's message goes to the ticket intake on its conversation's thread.
	 *
	 * @return void
	 */
	public function testAKnownContactsMessageReachesTheTicketIntake(): void {
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$sent = [];
		$this->intake = $this->createMock(\OCA\Pipelinq\Service\InboundTicketService::class);
		$this->intake->expects($this->once())->method('tryReceive')->willReturnCallback(
			static function (array $message) use (&$sent): string {
				$sent = $message;
				return 'ticket-7';
			}
		);

		$result = $this->inboundFromKnownContact(body: 'Is my permit ready?');

		$this->assertSame('received', $result['status']);
		$this->assertSame('ticket-7', $result['ticket']);
		$this->assertNotSame('', $result['conversationId']);
		$this->assertSame(
			[
				'channel' => 'whatsapp',
				'threadKey' => 'conversation:' . $result['conversationId'],
				'contact' => 'c-gert',
				'text' => 'Is my permit ready?',
				'fromAddress' => '+31611119999',
			],
			$sent
		);
	}//end testAKnownContactsMessageReachesTheTicketIntake()

	/**
	 * A STOP or an opt-in keyword opens no ticket.
	 *
	 * @return void
	 */
	public function testKeywordsOpenNoTicket(): void {
		$this->consentService->method('isOptOutKeyword')->willReturnCallback(static fn (string $body): bool => $body === 'STOP');
		$this->consentService->method('isOptInKeyword')->willReturnCallback(static fn (string $body): bool => $body === 'START');
		$this->consentService->method('recordOptOut')->willReturn(['store' => 'integriq']);
		$this->intake = $this->createMock(\OCA\Pipelinq\Service\InboundTicketService::class);
		$this->intake->expects($this->never())->method('tryReceive');

		$this->assertArrayNotHasKey('ticket', $this->inboundFromKnownContact(body: 'STOP'));
		$this->assertArrayNotHasKey('ticket', $this->inboundFromKnownContact(body: 'START'));
	}//end testKeywordsOpenNoTicket()

	/**
	 * A failed intake still answers received, so the provider does not deliver the message again.
	 *
	 * @return void
	 */
	public function testAFailedIntakeStillAnswersReceived(): void {
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$this->intake = $this->createMock(\OCA\Pipelinq\Service\InboundTicketService::class);
		$this->intake->method('tryReceive')->willReturn('');

		$result = $this->inboundFromKnownContact(body: 'hallo');

		$this->assertSame('received', $result['status']);
		$this->assertSame('', $result['ticket']);
	}//end testAFailedIntakeStillAnswersReceived()

	/**
	 * A contact without a phone number is not sent to.
	 *
	 * @return void
	 */
	public function testASendWithoutAPhoneNumberFails(): void {
		$this->consentService->expects($this->never())->method('canSend');

		$this->assertSame(
			['status' => 'failed', 'error' => 'no recipient phone number'],
			$this->adapter->send(['uuid' => 'contact-1'], 'Hi')
		);
	}//end testASendWithoutAPhoneNumberFails()

	/**
	 * An explicit inReplyTo is the reply target only while it is answerable.
	 *
	 * @return void
	 */
	public function testAnExplicitReplyTargetMustBeInTheWindow(): void {
		$this->seedInbound(['m-1' => ['Vraag', 600], 'm-2' => ['Nog een', 60]]);
		$asked = [];
		$this->consentService->method('canSend')->willReturnCallback(
			static function (string $contactId, string $channel, string $address = '', ?string $inReplyTo = null) use (&$asked): bool {
				$asked[] = $inReplyTo;
				return false;
			}
		);

		$this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], 'A', context: ['inReplyTo' => 'm-1']);
		$this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], 'B', context: ['inReplyTo' => 'm-elsewhere']);

		$this->assertSame(['m-1', null], $asked);
	}//end testAnExplicitReplyTargetMustBeInTheWindow()

	/**
	 * Without OpenRegister there is no reply target and no session window.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterThereIsNoSession(): void {
		$this->objectServiceLookupsLeft = 0;
		$asked = 'not asked';
		$this->consentService->method('canSend')->willReturnCallback(
			static function (string $contactId, string $channel, string $address = '', ?string $inReplyTo = null) use (&$asked): bool {
				$asked = $inReplyTo;
				return true;
			}
		);

		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], 'Hi');

		$this->assertNull($asked);
		$this->assertSame('sessionWindowExpired', $result['status']);
		$this->assertFalse($this->adapter->isWithinSessionWindow('contact-1'));
		$this->assertFalse($this->adapter->isWithinSessionWindow(''));
	}//end testWithoutOpenRegisterThereIsNoSession()

	/**
	 * A failing inbound lookup means no reply target and a closed window, logged.
	 *
	 * @return void
	 */
	public function testAFailingInboundLookupClosesTheWindow(): void {
		$this->seedInbound(['m-1' => ['Vraag', 60]]);
		$this->objectService->failWhen = static fn (string $call, mixed $arg): bool => $call === 'findAll';
		$this->logger->expects($this->atLeastOnce())->method('warning')
			->with($this->logicalOr('WhatsAppAdapter.isWithinSessionWindow: findAll failed', $this->anything()));

		$this->assertNull($this->replyTargetOfAFreeFormSend());
		$this->assertFalse($this->adapter->isWithinSessionWindow('contact-1'));
	}//end testAFailingInboundLookupClosesTheWindow()

	/**
	 * No inbound rows, or only rows without a readable time, keep the window closed.
	 *
	 * @return void
	 */
	public function testTheWindowNeedsAReadableInboundTime(): void {
		$this->assertFalse($this->adapter->isWithinSessionWindow('contact-1'));

		$this->objectService->inboundMessages = [['uuid' => 'm-1', 'direction' => 'inbound', 'sentAt' => 'not a time']];
		$this->assertFalse($this->adapter->isWithinSessionWindow('contact-1'));

		$this->objectService->inboundMessages[] = ['uuid' => 'm-2', 'direction' => 'inbound', 'sentAt' => gmdate('Y-m-d\TH:i:s\Z', (time() - 60))];
		$this->assertTrue($this->adapter->isWithinSessionWindow('contact-1'));
	}//end testTheWindowNeedsAReadableInboundTime()

	/**
	 * A failing opt-out acknowledgement is logged and the STOP is still received.
	 *
	 * @return void
	 */
	public function testAFailingOptOutAcknowledgementIsOnlyLogged(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(true);
		$this->consentService->method('recordOptOut')->willReturn(['store' => 'integriq']);
		$this->providerClient->method('sendFreeForm')->willThrowException(new \RuntimeException('meta down'));
		$this->logger->expects($this->once())->method('info')
			->with('WhatsAppAdapter.sendOptOutAcknowledgement: best-effort failed', ['exception' => 'meta down']);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'STOP'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
	}//end testAFailingOptOutAcknowledgementIsOnlyLogged()

	/**
	 * An inbound message joins the open conversation and stamps its window.
	 *
	 * @return void
	 */
	public function testAnInboundMessageJoinsTheOpenConversation(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->objectService->openConversations = [['uuid' => 'conv-1']];
		$this->objectService->store['conv-1'] = ['uuid' => 'conv-1', 'status' => 'open'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);

		$this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$conversation = $this->objectService->store['conv-1'];
		$this->assertSame('open', $conversation['status']);
		$this->assertArrayHasKey('lastInboundAt', $conversation);
		$this->assertGreaterThan(time() + 86000, strtotime($conversation['windowExpiresAt']));
		$message = array_values(array_filter($this->objectService->store, static fn (array $row): bool => ($row['direction'] ?? '') === 'inbound'));
		$this->assertSame('conv-1', $message[0]['conversationId']);
	}//end testAnInboundMessageJoinsTheOpenConversation()

	/**
	 * An open conversation that cannot be read, or not found, is not stamped.
	 *
	 * @return void
	 */
	public function testAnUnreadableConversationIsNotStamped(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->objectService->openConversations = [['uuid' => 'conv-gone']];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');
		$this->assertSame('received', $result['status']);
		$this->assertArrayNotHasKey('conv-gone', $this->objectService->store);

		$this->objectService->failWhen = static fn (string $call, mixed $arg): bool => $call === 'find' && $arg === 'conv-gone';
		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'nog eens'), 'sha256=ok', 'prov-1');
		$this->assertSame('received', $result['status']);
		$this->assertArrayNotHasKey('conv-gone', $this->objectService->store);
	}//end testAnUnreadableConversationIsNotStamped()

	/**
	 * A failing conversation lookup opens a new one; a failing stamp is logged.
	 *
	 * @return void
	 */
	public function testAFailingConversationLookupOpensANewOne(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->objectService->failWhen = static fn (string $call, mixed $arg): bool => ($call === 'findAll' && ($arg['status'] ?? '') === 'open')
			|| ($call === 'saveObject' && isset($arg['lastInboundAt']) === true);
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$opened = array_values(array_filter($this->objectService->store, static fn (array $row): bool => ($row['status'] ?? '') === 'open'));
		$this->assertCount(1, $opened);
		$this->assertSame('c-gert', $opened[0]['contactId']);
		$this->assertContains('WhatsAppAdapter.touchConversationWindow: save failed', $warnings);
		$this->assertContains('WhatsAppAdapter.findOrOpenConversation: findAll failed', $warnings);
	}//end testAFailingConversationLookupOpensANewOne()

	/**
	 * A conversation that cannot be opened leaves the message without one.
	 *
	 * @return void
	 */
	public function testAConversationThatCannotBeOpenedIsLeftOut(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->objectService->failWhen = static fn (string $call, mixed $arg): bool => $call === 'saveObject' && ($arg['status'] ?? '') === 'open';
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$this->assertContains('WhatsAppAdapter.findOrOpenConversation: open failed', $warnings);
		$message = array_values(array_filter($this->objectService->store, static fn (array $row): bool => ($row['direction'] ?? '') === 'inbound'));
		$this->assertSame('', $message[0]['conversationId']);
	}//end testAConversationThatCannotBeOpenedIsLeftOut()

	/**
	 * A template that cannot be read is not found.
	 *
	 * @return void
	 */
	public function testATemplateThatCannotBeReadIsNotFound(): void {
		$this->objectService->failWhen = static fn (string $call, mixed $arg): bool => $call === 'find' && $arg === 'tpl-broken';
		$this->consentService->method('canSend')->willReturn(true);
		$this->consentService->method('canSendBusinessInitiated')->willReturn(true);

		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], '', 'tpl-broken', []);

		$this->assertSame('templateNotFound', $result['status']);

		$this->objectServiceLookupsLeft = 0;
		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], '', 'tpl-1', []);
		$this->assertSame('templateNotFound', $result['status']);
	}//end testATemplateThatCannotBeReadIsNotFound()

	/**
	 * Losing OpenRegister before the window stamp still answers received.
	 *
	 * @return void
	 */
	public function testLosingOpenRegisterBeforeTheWindowStampStillAnswersReceived(): void {
		$this->objectService->contacts = ['+31611119999' => 'c-gert'];
		$this->stubSignedProvider();
		$this->consentService->method('isOptOutKeyword')->willReturn(false);
		$this->consentService->method('isOptInKeyword')->willReturn(false);
		$this->objectServiceLookupsLeft = 3;

		$result = $this->adapter->handleInboundWebhook($this->metaMessage('31611119999', 'hallo'), 'sha256=ok', 'prov-1');

		$this->assertSame('received', $result['status']);
		$opened = array_values(array_filter($this->objectService->store, static fn (array $row): bool => ($row['status'] ?? '') === 'open'));
		$this->assertArrayNotHasKey('lastInboundAt', $opened[0]);
	}//end testLosingOpenRegisterBeforeTheWindowStampStillAnswersReceived()

	/**
	 * Without OpenRegister mid-send the sent message has no conversation.
	 *
	 * @return void
	 */
	public function testASendWhoseConversationLookupLosesOpenRegisterStillSends(): void {
		$this->seedInbound(['m-1' => ['Vraag', 60]]);
		$this->consentService->method('canSend')->willReturn(true);
		$this->budgetService->method('canSend')->willReturn(true);
		$this->providerRepo->method('listActive')->willReturn([['uuid' => 'prov-1', 'kind' => 'whatsapp-cloud-api', 'vendor' => 'meta']]);
		$this->providerClient->method('sendFreeForm')->willReturn(['externalMessageId' => 'wamid.9', 'vendor' => 'meta']);
		$this->objectServiceLookupsLeft = 2;

		$result = $this->adapter->send(['uuid' => 'contact-1', 'phoneNumber' => '+31611111111'], 'Antwoord');

		$this->assertSame('sent', $result['status']);
		$this->assertSame('wamid.9', $result['externalMessageId']);
	}//end testASendWhoseConversationLookupLosesOpenRegisterStillSends()

	/**
	 * A delivery webhook is handed to the cost recorder and answered as received, without ingesting a message.
	 *
	 * @return void
	 */
	public function testADeliveryWebhookRecordsItsCostInsteadOfIngesting(): void {
		$this->providerRepo->method('findByIdForWebhook')->willReturn(['uuid' => 'prov-1', 'vendor' => 'meta']);
		$this->providerClient->method('verifySignature')->willReturn(true);
		$recorder = $this->createMock(DeliveryCostRecorder::class);
		$body = (string)json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.9', 'status' => 'delivered']]]]]]]]);
		$recorder->expects($this->once())->method('recordFromWebhook')
			->with($this->callback(static fn (DeliveryWebhook $webhook): bool => $webhook->rawBody === $body
				&& $webhook->providerId === 'prov-1'
				&& $webhook->route->vendor === 'meta'
				&& $webhook->route->channel === 'whatsapp'))->willReturn(['costRecorded' => true]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($recorder) {
				if ($id === DeliveryCostRecorder::class) {
					return $recorder;
				}

				return $this->container->get($id);
			}
		);
		$adapter = new WhatsAppAdapter($container,
			$this->appConfig,
			$this->providerRepo,
			$this->providerClient,
			$this->consentService,
			$this->budgetService,
			$this->notificationService,
			$this->logger,
			new PhoneNormaliser($this->appConfig, $this->logger),
			new RegisterResolverService($this->appConfig),);

		$this->assertSame(['status' => 'received', 'costRecorded' => true], $adapter->handleInboundWebhook($body, 'sha256=ok', 'prov-1'));
	}//end testADeliveryWebhookRecordsItsCostInsteadOfIngesting()
}
