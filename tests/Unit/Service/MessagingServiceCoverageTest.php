<?php

/**
 * Coverage tests for MessagingService: resend linking, provider test, templates.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCA\Pipelinq\Service\ChannelProviderRepository;
use OCA\Pipelinq\Service\ConsentService;
use OCA\Pipelinq\Service\MessagingService;
use OCA\Pipelinq\Service\SmsAdapter;
use OCA\Pipelinq\Service\WhatsAppAdapter;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * MessagingService paths not reached by the existing tests.
 *
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[CoversClass(\OCA\Pipelinq\Service\MessagingService::class)]
#[UsesClass(\OCA\Pipelinq\Service\Messaging\MessageRoute::class)]
#[UsesClass(\OCA\Pipelinq\Service\Messaging\MessageContent::class)]
#[UsesTrait(\OCA\Pipelinq\Util\PayloadToArray::class)]
#[UsesTrait(\OCA\Pipelinq\Util\EntityPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\SerialisedPayload::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ConfiguredSchemaSlug::class)]
class MessagingServiceCoverageTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * SMS adapter mock.
	 *
	 * @var SmsAdapter&\PHPUnit\Framework\MockObject\MockObject
	 */
	private SmsAdapter $sms;

	/**
	 * Build the service.
	 *
	 * @param array<string, mixed> $services Container id => service (Throwable = throw; absent = throw).
	 *
	 * @return MessagingService
	 */
	private function service(array $services = []): MessagingService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services) {
				$found = ($services[$id] ?? new RuntimeException('missing ' . $id));
				if ($found instanceof \Throwable) {
					throw $found;
				}

				return $found;
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		$this->sms = $this->createMock(SmsAdapter::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new MessagingService(
			container: $container,
			appConfig: $appConfig,
			providerRepo: $this->createMock(ChannelProviderRepository::class),
			smsAdapter: $this->sms,
			whatsAppAdapter: $this->createMock(WhatsAppAdapter::class),
			consentService: $this->createMock(ConsentService::class),
			logger: $this->logger,
		);
	}//end service()

	/**
	 * A recording ObjectService double.
	 *
	 * @param array<string, mixed> $rows        Id => row ('throw' => throws).
	 * @param bool                 $saveThrows  saveObject throws.
	 * @param mixed                $findAll     findAll answer (Throwable = throw).
	 *
	 * @return object
	 */
	private function objectService(array $rows = [], bool $saveThrows = false, mixed $findAll = []): object {
		return new class($rows, $saveThrows, $findAll) {
			/** @var array<int, array<string, mixed>> */
			public array $saves = [];

			/** @var array<int, array<string, mixed>> */
			public array $finds = [];

			/** @var array<int, array<string, mixed>> */
			public array $queries = [];

			/**
			 * @param array<string, mixed> $rows       Rows.
			 * @param bool                 $saveThrows Throw on save.
			 * @param mixed                $findAll    findAll answer.
			 */
			public function __construct(private array $rows, private bool $saveThrows, private mixed $findAll) {
			}

			/**
			 * @param string|int $id      Id.
			 * @param mixed      $options Options.
			 *
			 * @return mixed
			 */
			public function find(string|int $id, mixed $options = null): mixed {
				$this->finds[] = ['id' => $id, 'schema' => $options->schema];
				$row = ($this->rows[$options->schema . '/' . $id] ?? ($this->rows[(string)$id] ?? null));
				if ($row === 'throw') {
					throw new RuntimeException('find failed');
				}

				return $row;
			}

			/**
			 * @param array<string, mixed> $object  Row.
			 * @param mixed                $options Options.
			 *
			 * @return void
			 */
			public function saveObject(array $object, mixed $options = null): void {
				if ($this->saveThrows === true) {
					throw new RuntimeException('save failed');
				}

				$this->saves[] = ['object' => $object, 'uuid' => $options->uuid, 'schema' => $options->target->schema];
			}

			/**
			 * @param array<string, mixed> $config Config.
			 *
			 * @return mixed
			 */
			public function findAll(array $config = []): mixed {
				$this->queries[] = $config;
				if ($this->findAll instanceof \Throwable) {
					throw $this->findAll;
				}

				return $this->findAll;
			}
		};
	}//end objectService()

	/**
	 * loadContact falls through a failing contact lookup to the client schema.
	 *
	 * @return void
	 */
	public function testLoadContactFallsBackToClientSchema(): void {
		$or = $this->objectService(rows: ['contact/c1' => 'throw', 'client/c1' => ['id' => 'c1', 'name' => 'Acme']]);
		$service = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or]);

		$this->assertSame(['id' => 'c1', 'name' => 'Acme'], $service->loadContact(contactId: 'c1'));
		$this->assertSame(['contact', 'client'], array_column($or->finds, 'schema'));
		$this->assertNull($service->loadContact(contactId: 'missing'));
		$this->assertNull($service->loadContact(contactId: ''));
	}//end testLoadContactFallsBackToClientSchema()

	/**
	 * loadMessage: found, failing lookup, missing, and no ObjectService.
	 *
	 * @return void
	 */
	public function testLoadMessage(): void {
		$or = $this->objectService(rows: ['channelMessage/m1' => ['id' => 'm1'], 'channelMessage/bad' => 'throw']);
		$service = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or]);

		$this->assertSame(['id' => 'm1'], $service->loadMessage(messageId: 'm1'));
		$this->assertNull($service->loadMessage(messageId: 'bad'));
		$this->assertNull($service->loadMessage(messageId: 'none'));
		$this->assertNull($service->loadMessage(messageId: ''));
		$this->assertNull($this->service()->loadMessage(messageId: 'm1'));
	}//end testLoadMessage()

	/**
	 * A sent resend links both rows; a non-array metadata on the original is replaced.
	 *
	 * @return void
	 */
	public function testResendLinksBothRows(): void {
		$or = $this->objectService(rows: ['channelMessage/new-1' => ['id' => 'new-1', 'metadata' => ['x' => 'y']]]);
		$service = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or]);
		$this->sms->method('send')->willReturn(['status' => 'sent', 'messageId' => 'new-1']);

		$outcome = $service->resend(
			message: ['uuid' => 'old-1', 'channel' => 'sms', 'body' => 'hoi', 'metadata' => 'junk'],
			contact: ['uuid' => 'c1'],
			actor: 'agent'
		);

		$this->assertSame(['status' => 'sent', 'messageId' => 'new-1'], $outcome);
		$this->assertCount(2, $or->saves);
		$this->assertSame('old-1', $or->saves[0]['uuid']);
		$this->assertSame(['resentAs' => 'new-1'], $or->saves[0]['object']['metadata']);
		$this->assertSame('channelMessage', $or->saves[0]['schema']);
		$this->assertSame('new-1', $or->saves[1]['uuid']);
		$this->assertSame(['x' => 'y', 'resendOf' => 'old-1'], $or->saves[1]['object']['metadata']);
	}//end testResendLinksBothRows()

	/**
	 * A failing save is logged; an original without id is not saved; an unloadable new row is not linked.
	 *
	 * @return void
	 */
	public function testResendLinkDegrades(): void {
		$or = $this->objectService(saveThrows: true);
		$service = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or]);
		$this->sms->method('send')->willReturn(['status' => 'sent', 'messageId' => 'new-1']);
		$this->logger->expects($this->once())->method('warning')
			->with('MessagingService.resend: could not link the resent message', ['messageId' => 'old-1', 'exception' => 'save failed']);

		$service->resend(message: ['id' => 'old-1', 'channel' => 'sms'], contact: [], actor: 'a');

		$or = $this->objectService();
		$service = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or]);
		$this->sms->method('send')->willReturn(['status' => 'sent', 'messageId' => 'new-1']);
		$service->resend(message: ['channel' => 'sms'], contact: [], actor: 'a');
		$this->assertSame([], $or->saves);
	}//end testResendLinkDegrades()

	/**
	 * The remaining sanitised outcomes.
	 *
	 * @return void
	 */
	public function testSanitiseOutcomes(): void {
		$service = $this->service();
		$this->sms->method('send')->willReturnOnConsecutiveCalls(
			['status' => 'consentMissing'],
			['status' => 'budgetExceeded'],
			['status' => 'noProviderAvailable'],
		);
		foreach (['consent-missing', 'budget-exceeded', 'no-provider'] as $expected) {
			$this->assertSame(['status' => $expected], $service->resend(message: ['channel' => 'sms'], contact: [], actor: 'a'));
		}

		$this->assertSame(['status' => 'unsupported-channel'], $service->resend(message: ['channel' => 'fax'], contact: [], actor: 'a'));
	}//end testSanitiseOutcomes()

	/**
	 * runProviderTest through the dispatch leaf: reachable, mock, unavailable, throwing, unknown source path.
	 *
	 * @return void
	 */
	public function testRunProviderTestThroughLeaf(): void {
		$leaf = new MessageDispatchProvider();
		$service = $this->service(services: [MessageDispatchProvider::class => $leaf]);

		$leaf->nextResult = ['status' => 'sent', 'response' => ['id' => 'abc']];
		$this->assertSame(['reachable' => true, 'mock' => false], $service->runProviderTest(provider: ['sourceId' => 'cmcom-sms']));
		$this->assertSame('/v1.0/message', $leaf->calls[0]['path']);
		$this->assertTrue($leaf->calls[0]['body']['validate']);

		$leaf->nextResult = ['response' => ['id' => 'MOCK-123']];
		$this->assertSame(['reachable' => true, 'mock' => true], $service->runProviderTest(provider: ['sourceId' => 'custom']));
		$this->assertSame('/messages', $leaf->calls[1]['path']);

		// A response json_encode cannot encode is not a mock.
		$leaf->nextResult = ['response' => ["\xB1\x31"]];
		$this->assertSame(['reachable' => true, 'mock' => false], $service->runProviderTest(provider: ['sourceId' => 'custom']));

		$leaf->nextResult = ['unavailable' => true, 'cause' => 'upstream-down'];
		$this->assertSame(['reachable' => false, 'cause' => 'upstream-down'], $service->runProviderTest(provider: ['sourceId' => 'x']));

		$leaf->nextResult = ['unavailable' => true];
		$this->assertSame(['reachable' => false, 'cause' => 'unknown'], $service->runProviderTest(provider: ['sourceId' => 'x']));
	}//end testRunProviderTestThroughLeaf()

	/**
	 * A throwing dispatch is logged; a missing or wrong-typed leaf is "leaf-unavailable".
	 *
	 * @return void
	 */
	public function testRunProviderTestDegrades(): void {
		$leaf = $this->createMock(MessageDispatchProvider::class);
		$leaf->method('dispatch')->willThrowException(new RuntimeException('boom'));
		$service = $this->service(services: [MessageDispatchProvider::class => $leaf]);
		$this->logger->expects($this->once())->method('warning')
			->with('MessagingService.runProviderTest: dispatch threw', ['source' => 'x', 'error' => 'boom']);
		$this->assertSame(['reachable' => false, 'cause' => 'dispatch-error'], $service->runProviderTest(provider: ['sourceId' => 'x']));

		$unavailable = ['reachable' => false, 'cause' => 'leaf-unavailable'];
		$this->assertSame($unavailable, $this->service()->runProviderTest(provider: ['sourceId' => 'x']));
		$this->assertSame(
			$unavailable,
			$this->service(services: [MessageDispatchProvider::class => new \stdClass()])->runProviderTest(provider: ['sourceId' => 'x'])
		);
	}//end testRunProviderTestDegrades()

	/**
	 * Webhook URLs per provider kind.
	 *
	 * @return void
	 */
	public function testWebhookUrls(): void {
		$service = $this->service();
		$this->assertSame(['sms' => '/apps/pipelinq/api/messaging-webhooks/sms/p1'], $service->webhookUrls(providerId: 'p1', kind: 'sms'));
		$this->assertSame(
			['whatsapp' => '/apps/pipelinq/api/messaging-webhooks/whatsapp/p2'],
			$service->webhookUrls(providerId: 'p2', kind: 'whatsapp-cloud-api')
		);
	}//end testWebhookUrls()

	/**
	 * preflight lists approved templates; a failing findAll or no ObjectService gives none.
	 *
	 * @return void
	 */
	public function testPreflightTemplates(): void {
		$or = $this->objectService(findAll: [
			['uuid' => 't1', 'externalId' => 'ext', 'language' => 'nl', 'body' => 'Hoi {{1}}'],
			['id' => 't2'],
		]);
		$templates = $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or])->preflight(contactId: 'c1')['templates'];
		$this->assertSame(
			[
				['id' => 't1', 'externalId' => 'ext', 'language' => 'nl', 'body' => 'Hoi {{1}}'],
				['id' => 't2', 'externalId' => '', 'language' => '', 'body' => ''],
			],
			$templates
		);

		$or = $this->objectService(findAll: new RuntimeException('down'));
		$this->assertSame([], $this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or])->preflight(contactId: 'c1')['templates']);
		$this->assertSame([], $this->service()->preflight(contactId: 'c1')['templates']);
	}//end testPreflightTemplates()

	/**
	 * preflight asks the store for the approved templates of the pipelinq register only.
	 *
	 * @return void
	 */
	public function testPreflightAsksForApprovedTemplatesOfTheRegister(): void {
		$or = $this->objectService(findAll: []);
		$this->service(services: ['OCA\\OpenRegister\\Service\\ObjectService' => $or])->preflight(contactId: 'c1');

		$this->assertCount(1, $or->queries);
		$this->assertSame(
			['status' => 'approved', 'register' => 'pipelinq', 'schema' => 'messageTemplate'],
			$or->queries[0]['filters']
		);
	}//end testPreflightAsksForApprovedTemplatesOfTheRegister()
}//end class
