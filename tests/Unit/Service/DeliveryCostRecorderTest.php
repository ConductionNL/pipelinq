<?php

/**
 * Unit tests for DeliveryCostRecorder.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Pipelinq\Service\BudgetService;
use OCA\Pipelinq\Service\CostCaptureService;
use OCA\Pipelinq\Service\CostEstimationService;
use OCA\Pipelinq\Service\DeliveryCostRecorder;
use OCA\Pipelinq\Service\DeliveryWebhook;
use OCA\Pipelinq\Service\MessageRoute;
use OCA\Pipelinq\Service\MessagingExchangeRateService;
use OCA\Pipelinq\Service\NotificationService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A delivery webhook records its message's cost once and adds it to the budget.
 *
 * @spec openspec/specs/whatsapp-sms-channel-adapter/spec.md
 */
class DeliveryCostRecorderTest extends TestCase {
	/** @var MessagingExchangeRateService&MockObject */
	private MessagingExchangeRateService $exchangeRate;

	/** @var CostEstimationService&MockObject */
	private CostEstimationService $estimator;

	/** @var NotificationService&MockObject */
	private NotificationService $notifications;

	private object $objectService;

	private DeliveryCostRecorder $recorder;

	/**
	 * Build the recorder over an in-memory register holding one message and one budget.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->exchangeRate = $this->createMock(MessagingExchangeRateService::class);
		$this->estimator = $this->createMock(CostEstimationService::class);
		$this->notifications = $this->createMock(NotificationService::class);

		$this->objectService = new class {
			/** @var array<string, array<string, mixed>> */
			public array $store = [];

			/**
			 * Save a row under its uuid.
			 *
			 * @param array<string, mixed> $object  The row.
			 * @param ObjectSaveOptions    $options Save options.
			 *
			 * @return array<string, mixed> The saved row.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$uuid = (string)($options->uuid ?? ($object['uuid'] ?? ('row-' . count($this->store))));
				$object['uuid'] = $uuid;
				$this->store[$uuid] = $object;
				return $object;
			}

			/**
			 * Rows matching every filter except the register and schema.
			 *
			 * @param array<string, mixed> $config Config with a `filters` map.
			 * @param bool                 $_rbac  Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$filters = $config['filters'];
				unset($filters['register'], $filters['schema']);
				$out = [];
				foreach ($this->store as $row) {
					foreach ($filters as $key => $value) {
						if (($row[$key] ?? null) !== $value) {
							continue 2;
						}
					}

					$out[] = $row;
				}

				return $out;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($key === 'tenant_id' ? 'tenant-1' : $default)
		);
		$logger = $this->createMock(LoggerInterface::class);
		$resolver = new RegisterResolverService($appConfig);

		$this->objectService->saveObject(['uuid' => 'msg-1', 'externalMessageId' => 'SM1', 'direction' => 'outbound', 'providerId' => 'prov-1']);
		$this->objectService->saveObject([
			'uuid' => 'bud-1',
			'tenantId' => 'tenant-1',
			'providerId' => 'prov-1',
			'period' => 'monthly',
			'maxCostEur' => 10.0,
			'alertThresholdPct' => 0.5,
			'currentPeriodMessages' => 3,
			'currentPeriodCostEur' => 1.0,
		]);

		$this->recorder = new DeliveryCostRecorder(
			$container,
			$appConfig,
			new CostCaptureService($this->exchangeRate, $this->estimator),
			new BudgetService($container, $appConfig, $this->notifications, $logger, $resolver),
			$logger,
			$resolver,
		);
	}//end setUp()

	/**
	 * A verified webhook on provider prov-1.
	 *
	 * @param string $body    The body.
	 * @param string $vendor  Vendor key.
	 * @param string $channel Channel.
	 *
	 * @return DeliveryWebhook The webhook.
	 */
	private function webhook(string $body, string $vendor, string $channel): DeliveryWebhook {
		return new DeliveryWebhook($body, 'prov-1', new MessageRoute($vendor, $channel));
	}//end webhook()

	/**
	 * A Twilio delivery with a price sets the converted cost on the message and adds it to the budget.
	 *
	 * @return void
	 */
	public function testTwilioPriceIsConvertedSavedAndBudgeted(): void {
		$this->exchangeRate->expects($this->once())->method('toEur')->with(0.5, 'USD')->willReturn(0.45);

		$result = $this->recorder->recordFromWebhook($this->webhook('MessageSid=SM1&MessageStatus=delivered&Price=-0.5&PriceUnit=USD', 'twilio', 'sms'));

		$this->assertSame(['costRecorded' => true], $result);
		$message = $this->objectService->store['msg-1'];
		$this->assertSame(0.45, $message['costEur']);
		$this->assertSame('webhook', $message['metadata']['costSource']);
		$this->assertFalse($message['metadata']['costEstimated']);
		$budget = $this->objectService->store['bud-1'];
		$this->assertEqualsWithDelta(1.45, $budget['currentPeriodCostEur'], 0.000001);
		$this->assertSame(3, $budget['currentPeriodMessages']);
	}//end testTwilioPriceIsConvertedSavedAndBudgeted()

	/**
	 * A Meta delivery has no price, so the cost is estimated from the price table and marked so.
	 *
	 * @return void
	 */
	public function testMetaDeliveryIsEstimatedFromThePriceTable(): void {
		$this->objectService->saveObject(['uuid' => 'msg-2', 'externalMessageId' => 'wamid.9', 'direction' => 'outbound', 'providerId' => 'prov-1']);
		$this->estimator->expects($this->once())->method('estimate')->with('meta', 'whatsapp', 'marketing', 'NL')->willReturn(0.05);
		$body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.9', 'status' => 'delivered', 'pricing' => ['category' => 'marketing']]]]]]]]]);

		$result = $this->recorder->recordFromWebhook($this->webhook((string)$body, 'meta', 'whatsapp'));

		$this->assertSame(['costRecorded' => true], $result);
		$message = $this->objectService->store['msg-2'];
		$this->assertSame(0.05, $message['costEur']);
		$this->assertTrue($message['metadata']['costEstimated']);
		$this->assertEqualsWithDelta(1.05, $this->objectService->store['bud-1']['currentPeriodCostEur'], 0.000001);
	}//end testMetaDeliveryIsEstimatedFromThePriceTable()

	/**
	 * Without a rate the source amount stays on the message, marked pending, and the budget does not grow.
	 *
	 * @return void
	 */
	public function testAMissingRateKeepsTheCostPendingAndTheBudgetUntouched(): void {
		$this->exchangeRate->method('toEur')->willReturn(null);

		$result = $this->recorder->recordFromWebhook($this->webhook('MessageSid=SM1&MessageStatus=delivered&Price=-0.5&PriceUnit=USD', 'twilio', 'sms'));

		$this->assertSame(['costRecorded' => true], $result);
		$metadata = $this->objectService->store['msg-1']['metadata'];
		$this->assertTrue($metadata['costCurrencyPending']);
		$this->assertSame(0.5, $metadata['costSourceAmount']);
		$this->assertSame('USD', $metadata['costCurrency']);
		$this->assertSame(1.0, $this->objectService->store['bud-1']['currentPeriodCostEur']);
	}//end testAMissingRateKeepsTheCostPendingAndTheBudgetUntouched()

	/**
	 * A second delivery event for the same message adds nothing.
	 *
	 * @return void
	 */
	public function testAMessageIsCountedOnce(): void {
		$this->exchangeRate->method('toEur')->willReturn(0.45);
		$body = 'MessageSid=SM1&MessageStatus=delivered&Price=-0.5&PriceUnit=USD';

		$this->recorder->recordFromWebhook($this->webhook($body, 'twilio', 'sms'));
		$second = $this->recorder->recordFromWebhook($this->webhook($body, 'twilio', 'sms'));

		$this->assertSame(['costRecorded' => false], $second);
		$this->assertEqualsWithDelta(1.45, $this->objectService->store['bud-1']['currentPeriodCostEur'], 0.000001);
	}//end testAMessageIsCountedOnce()

	/**
	 * The budget soft-alert fires when the captured cost crosses the threshold.
	 *
	 * @return void
	 */
	public function testTheBudgetAlertFiresWhenTheCostCrossesTheThreshold(): void {
		$this->exchangeRate->method('toEur')->willReturn(4.5);
		$this->notifications->expects($this->once())->method('sendNotification');

		$this->recorder->recordFromWebhook($this->webhook('MessageSid=SM1&MessageStatus=delivered&Price=-5&PriceUnit=USD', 'twilio', 'sms'));
	}//end testTheBudgetAlertFiresWhenTheCostCrossesTheThreshold()

	/**
	 * A body that is not a delivery is left to the inbound handling.
	 *
	 * @return void
	 */
	public function testABodyThatIsNotADeliveryIsNotRecorded(): void {
		$this->assertNull($this->recorder->recordFromWebhook($this->webhook('From=%2B31612345678&Body=hello&MessageSid=SM2', 'twilio', 'sms')));
		$this->assertNull($this->recorder->recordFromWebhook($this->webhook('MessageSid=SM1&MessageStatus=sent', 'twilio', 'sms')));
		$this->assertNull($this->recorder->recordFromWebhook($this->webhook('', 'twilio', 'sms')));
		$this->assertArrayNotHasKey('costEur', $this->objectService->store['msg-1']);
	}//end testABodyThatIsNotADeliveryIsNotRecorded()

	/**
	 * A delivery for a message the register does not hold records nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownMessageRecordsNothing(): void {
		$result = $this->recorder->recordFromWebhook($this->webhook('MessageSid=SM404&MessageStatus=delivered&Price=-0.5&PriceUnit=USD', 'twilio', 'sms'));

		$this->assertSame(['costRecorded' => false], $result);
		$this->assertSame(1.0, $this->objectService->store['bud-1']['currentPeriodCostEur']);
	}//end testAnUnknownMessageRecordsNothing()

	/**
	 * A delivery on another provider does not cost a message sent through this one.
	 *
	 * @return void
	 */
	public function testADeliveryOnAnotherProviderRecordsNothing(): void {
		$webhook = new DeliveryWebhook(
			rawBody: 'MessageSid=SM1&MessageStatus=delivered&Price=-0.5&PriceUnit=USD',
			providerId: 'prov-2',
			route: new MessageRoute(vendor: 'twilio', channel: 'sms')
		);
		$result  = $this->recorder->recordFromWebhook(webhook: $webhook);

		$this->assertSame(expected: ['costRecorded' => false], actual: $result);
		$this->assertArrayNotHasKey(key: 'costEur', array: $this->objectService->store['msg-1']);
		$this->assertSame(expected: 1.0, actual: $this->objectService->store['bud-1']['currentPeriodCostEur']);
	}//end testADeliveryOnAnotherProviderRecordsNothing()
}//end class
