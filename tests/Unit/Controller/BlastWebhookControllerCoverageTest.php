<?php

/**
 * Coverage tests for BlastWebhookController: refusals and per-provider mappings.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\BackgroundJob\BlastSendJob;
use OCA\Pipelinq\Controller\BlastWebhookController;
use OCA\Pipelinq\Service\WebhookProcessorService;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Pipelinq\Controller\BlastWebhookController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\PostmarkEventShape::class)]
class BlastWebhookControllerCoverageTest extends TestCase {
	private const SECRET = 'shh';

	private IRequest $request;
	private IAppConfig $appConfig;
	private BlastSendJob $blastSendJob;
	private WebhookProcessorService $webhookProcessor;
	private LoggerInterface $logger;

	/** @var array<string, string> */
	private array $config = [];

	/** @var array<int, array{0: string, 1: array<string, mixed>}> */
	private array $enqueued = [];

	private string $signature = '';

	protected function setUp(): void {
		$this->request          = $this->createMock(IRequest::class);
		$this->appConfig        = $this->createMock(IAppConfig::class);
		$this->blastSendJob     = $this->createMock(BlastSendJob::class);
		$this->webhookProcessor = $this->createMock(WebhookProcessorService::class);
		$this->logger           = $this->createMock(LoggerInterface::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$this->request->method('getHeader')->willReturnCallback(fn (string $h): string => $this->signature);
	}

	private function controller(string $rawBody, ?string $provider = null): BlastWebhookController {
		if ($provider !== null) {
			$this->config['blast.webhook_secret.'.$provider] = self::SECRET;
			$this->signature = hash_hmac('sha256', $rawBody, self::SECRET);
		}
		return new class($this->request, $this->appConfig, $this->blastSendJob, $this->webhookProcessor, $this->logger, $rawBody) extends BlastWebhookController {
			public function __construct($r, $a, $b, $w, $l, private string $stubBody) {
				parent::__construct($r, $a, $b, $w, $l);
			}

			protected function readRawBody(): string {
				return $this->stubBody;
			}
		};
	}

	private function captureEnqueues(): void {
		$this->blastSendJob->method('enqueueWebhookEvent')->willReturnCallback(
			function (string $provider, array $event): void {
				$this->enqueued[] = [$provider, $event];
			}
		);
	}

	public function testTwilioRefusesBadSignature(): void {
		$this->signature = 'nope';
		$this->config['blast.webhook_secret.twilio'] = self::SECRET;
		$this->blastSendJob->expects($this->never())->method('enqueueWebhookEvent');
		$response = $this->controller('a=b')->twilio();
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
	}

	public function testSignatureRefusedWhenNoSecretConfigured(): void {
		$this->signature = 'anything';
		$this->blastSendJob->expects($this->never())->method('enqueueWebhookEvent');
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller('{}')->postmark()->getStatus());
	}

	public function testNonJsonPayloadIsBadRequest(): void {
		$response = $this->controller('not json', 'mailgun')->mailgun();
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Invalid payload'], $response->getData());
	}

	public function testTwilioFailedIsHardBounceAndUndeliveredSoft(): void {
		$this->captureEnqueues();
		$this->request->method('getParams')->willReturnOnConsecutiveCalls(
			['MessageStatus' => 'failed', 'MessageSid' => 'SM1', '_route' => 'x'],
			['MessageStatus' => 'undelivered', 'MessageSid' => 'SM2'],
		);
		$this->controller('a=b', 'twilio')->twilio();
		$this->controller('a=b', 'twilio')->twilio();
		$this->assertSame('bounce', $this->enqueued[0][1]['eventType']);
		$this->assertSame('hard', $this->enqueued[0][1]['bounceType']);
		$this->assertSame('SM1', $this->enqueued[0][1]['providerId']);
		$this->assertSame('bounce', $this->enqueued[1][1]['eventType']);
		$this->assertSame('soft', $this->enqueued[1][1]['bounceType']);
	}

	public function testMailgunScalarEventDataAndPermanentSeverity(): void {
		$this->captureEnqueues();
		$this->controller('{"event-data":"junk"}', 'mailgun')->mailgun();
		$this->controller('{"event-data":{"event":"failed","severity":"Permanent"}}', 'mailgun')->mailgun();
		$this->assertSame('mailgun', $this->enqueued[0][0]);
		$this->assertSame('soft', $this->enqueued[0][1]['bounceType']);
		$this->assertSame('hard', $this->enqueued[1][1]['bounceType']);
	}

	public function testMailjetHardBounce(): void {
		$this->captureEnqueues();
		$this->controller('[{"event":"bounce","hard_bounce":true},{"event":"blocked"},{"event":"bounce"}]', 'mailjet')->mailjet();
		$this->assertSame('hard', $this->enqueued[0][1]['bounceType']);
		$this->assertSame('hard', $this->enqueued[1][1]['bounceType']);
		$this->assertSame('soft', $this->enqueued[2][1]['bounceType']);
	}

	public function testPostmarkSuppressingSubscriptionChangeIsUnsubscribe(): void {
		$this->captureEnqueues();
		$this->controller('{"RecordType":"SubscriptionChange","SuppressSending":true}', 'postmark')->postmark();
		$this->controller('{"RecordType":"SubscriptionChange","SuppressSending":false}', 'postmark')->postmark();
		$this->assertSame('unsubscribe', $this->enqueued[0][1]['eventType']);
		$this->assertSame('subscriptionchange', $this->enqueued[1][1]['eventType']);
	}

	/**
	 * A Postmark event falls back to Recipient and the later dates, and only a hard or blocked bounce is hard.
	 *
	 * @return void
	 */
	public function testPostmarkFallsBackAndGradesItsBounces(): void {
		$this->captureEnqueues();
		$bodies = [
			'{"RecordType":"Bounce","Type":"Blocked","Recipient":"r@x.nl","ReceivedAt":"2026-01-02T00:00:00Z"}',
			'{"RecordType":"Bounce","Type":"SoftBounce","Email":"e@x.nl","Recipient":"r@x.nl","BouncedAt":"b","ReceivedAt":"r"}',
			'{"RecordType":"Bounce","Type":"HardBounce"}',
		];
		foreach ($bodies as $body) {
			$this->controller(rawBody: $body, provider: 'postmark')->postmark();
		}

		$seen = array_map(
			static fn (array $e): array => [$e[1]['bounceType'], $e[1]['email'], $e[1]['timestamp']],
			$this->enqueued
		);
		$this->assertSame(
			expected: [
				['hard', 'r@x.nl', '2026-01-02T00:00:00Z'],
				['soft', 'e@x.nl', 'b'],
				['hard', '', ''],
			],
			actual: $seen
		);
	}//end testPostmarkFallsBackAndGradesItsBounces()

	public function testEachProviderMapsItsEventNamesAndDatesToOurs(): void {
		$this->captureEnqueues();
		$this->controller('[{"event":"hard_bounce","time":1},{"event":"spam"},{"event":"unsubscribed"}]', 'brevo')->brevo();
		$this->controller('[{"event":"sent","time":86400},{"event":"unsub","time":"2026-01-02T03:04:05Z"}]', 'mailjet')->mailjet();
		$this->controller('{"event-data":{"event":"failed","timestamp":1500000000.5}}', 'mailgun')->mailgun();
		$this->controller('{"event-data":{"event":"complained"}}', 'mailgun')->mailgun();
		$this->controller('{"RecordType":"SpamComplaint"}', 'postmark')->postmark();
		$this->controller('{"RecordType":"Delivery"}', 'postmark')->postmark();

		$seen = array_map(static fn (array $e): array => [$e[0], $e[1]['eventType'], $e[1]['timestamp']], $this->enqueued);
		$this->assertSame(
			[
				['brevo', 'bounce', ''],
				['brevo', 'complaint', ''],
				['brevo', 'unsubscribe', ''],
				['mailjet', 'delivered', '1970-01-02T00:00:00Z'],
				['mailjet', 'unsubscribe', '2026-01-02T03:04:05Z'],
				['mailgun', 'bounce', '2017-07-14T02:40:00Z'],
				['mailgun', 'complaint', ''],
				['postmark', 'complaint', ''],
				['postmark', 'delivered', ''],
			],
			$seen
		);
	}

	public function testSesEnvelopeWithUndecodableMessageIsNormalisedAsIs(): void {
		$this->captureEnqueues();
		$response = $this->controller('{"Message":"not json","eventType":"Bounce"}', 'ses')->ses();
		$this->assertSame(['ok' => true, 'accepted' => 1], $response->getData());
		$this->assertSame('ses', $this->enqueued[0][0]);
	}

	public function testSendgridBatchSkipsEventsThatFailToEnqueue(): void {
		$this->webhookProcessor->method('normaliseSendGrid')->willReturnArgument(0);
		$calls = 0;
		$this->blastSendJob->method('enqueueWebhookEvent')->willReturnCallback(
			function () use (&$calls): void {
				$calls++;
				if ($calls === 1) {
					throw new RuntimeException('queue down');
				}
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('BlastWebhookController.enqueueSendGridBatch: enqueue failed', ['exception' => 'queue down']);
		$response = $this->controller('[{"event":"a"},{"event":"b"}]', 'sendgrid')->sendgrid();
		$this->assertSame(['ok' => true, 'accepted' => 1], $response->getData());
	}

	public function testReadRawBodyReadsPhpInput(): void {
		$controller = new BlastWebhookController($this->request, $this->appConfig, $this->blastSendJob, $this->webhookProcessor, $this->logger);
		$method = new \ReflectionMethod($controller, 'readRawBody');
		$this->assertSame('', $method->invoke($controller));
	}
}//end class
