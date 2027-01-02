<?php

/**
 * Unit tests for BrpMutationWebhookListener.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Listener
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\Pipelinq\Listener\BrpMutationWebhookListener;
use DateTimeImmutable;
use OCA\Pipelinq\Service\BrpCacheService;
use OCA\Pipelinq\Service\BrpDeathRecorder;
use OCA\Pipelinq\Service\BsnAuditService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Verifies the HMAC + payload + cache-invalidation flow of the webhook listener.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-004-03
 */
class BrpMutationWebhookListenerTest extends TestCase {
	/**
	 * Listener under test.
	 *
	 * @var BrpMutationWebhookListener
	 */
	private BrpMutationWebhookListener $listener;

	/**
	 * Mock app config.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * Mock cache service.
	 *
	 * @var BrpCacheService
	 */
	private BrpCacheService $cache;

	/**
	 * Mock audit service.
	 *
	 * @var BsnAuditService
	 */
	private BsnAuditService $audit;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->cache = $this->createMock(BrpCacheService::class);
		$this->audit = $this->createMock(BsnAuditService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->listener = new BrpMutationWebhookListener($this->appConfig,
			$this->cache,
			$this->audit,
			$this->logger,
		);
	}//end setUp()

	/**
	 * Missing secret = forbidden, no cache call.
	 *
	 * @return void
	 */
	public function testMissingSecretReturnsForbidden(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->cache->expects(self::never())->method('invalidate');

		$out = $this->listener->handle('{}', 'whatever');
		self::assertSame(BrpMutationWebhookListener::RESULT_FORBIDDEN, $out['result']);
	}//end testMissingSecretReturnsForbidden()

	/**
	 * Wrong signature = forbidden.
	 *
	 * @return void
	 */
	public function testWrongSignatureReturnsForbidden(): void {
		$this->appConfig
			->method('getValueString')
			->willReturnCallback(static function (string $app, string $key, string $default = '') {
				return $key === 'brp.webhook_secret' ? 'my-test-secret' : $default;
			});

		$this->cache->expects(self::never())->method('invalidate');

		$body = '{"burgerservicenummer":"123456782"}';
		$out = $this->listener->handle($body, 'deadbeef');
		self::assertSame(BrpMutationWebhookListener::RESULT_FORBIDDEN, $out['result']);
	}//end testWrongSignatureReturnsForbidden()

	/**
	 * Correct HMAC + valid BSN = ok + cache invalidated + audit written.
	 *
	 * @return void
	 */
	public function testCorrectSignatureInvalidatesCacheAndAudits(): void {
		$secret = 'unit-test-secret';
		$body = '{"burgerservicenummer":"123456782"}';
		$sig = hash_hmac('sha256', $body, $secret);

		$this->appConfig
			->method('getValueString')
			->willReturnCallback(static function (string $app, string $key, string $default = '') use ($secret) {
				return $key === 'brp.webhook_secret' ? $secret : $default;
			});

		$this->cache->expects(self::once())->method('invalidate')->with('123456782')->willReturn(2);
		$this->audit->expects(self::once())->method('recordLookup');

		$out = $this->listener->handle($body, $sig);
		self::assertSame(BrpMutationWebhookListener::RESULT_OK, $out['result']);
		self::assertSame(2, $out['invalidated']);
	}//end testCorrectSignatureInvalidatesCacheAndAudits()

	/**
	 * Valid signature but missing BSN = bad-request.
	 *
	 * @return void
	 */
	public function testMissingBsnReturnsBadRequest(): void {
		$secret = 's3cret';
		$body = '{"foo":"bar"}';
		$sig = hash_hmac('sha256', $body, $secret);

		$this->appConfig
			->method('getValueString')
			->willReturnCallback(static function (string $app, string $key, string $default = '') use ($secret) {
				return $key === 'brp.webhook_secret' ? $secret : $default;
			});

		$this->cache->expects(self::never())->method('invalidate');
		$out = $this->listener->handle($body, $sig);
		self::assertSame(BrpMutationWebhookListener::RESULT_BAD_REQUEST, $out['result']);
	}//end testMissingBsnReturnsBadRequest()
	/**
	 * A listener with a death recorder and the given secret configured.
	 *
	 * @param string           $secret   The webhook secret.
	 * @param BrpDeathRecorder $recorder The death recorder.
	 *
	 * @return BrpMutationWebhookListener
	 */
	private function listenerWithRecorder(string $secret, BrpDeathRecorder $recorder): BrpMutationWebhookListener {
		$this->appConfig
			->method('getValueString')
			->willReturnCallback(static function (string $app, string $key, string $default = '') use ($secret) {
				return $key === 'brp.webhook_secret' ? $secret : $default;
			});

		return new BrpMutationWebhookListener($this->appConfig, $this->cache, $this->audit, $this->logger, $recorder);
	}//end listenerWithRecorder()

	/**
	 * A reported death is recorded for the BSN with its date (REQ-BSN-008-03).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testReportedDeathIsRecordedWithItsDate(): void {
		$recorder = $this->createMock(BrpDeathRecorder::class);
		$recorder->expects(self::once())
			->method('record')
			->with('123456782', self::callback(static fn (DateTimeImmutable $d): bool => $d->format('Y-m-d') === '2026-12-01'))
			->willReturn(1);
		$listener = $this->listenerWithRecorder(secret: 'death-secret', recorder: $recorder);

		$body = '{"burgerservicenummer":"123456782","overlijden":{"datum":{"datum":"2026-12-01"}}}';
		$out = $listener->handle($body, hash_hmac('sha256', $body, 'death-secret'));
		self::assertSame(BrpMutationWebhookListener::RESULT_OK, $out['result']);
	}//end testReportedDeathIsRecordedWithItsDate()

	/**
	 * The flat datumOverlijden field is read as well.
	 *
	 * @return void
	 */
	public function testFlatDeathDateIsRead(): void {
		$recorder = $this->createMock(BrpDeathRecorder::class);
		$recorder->expects(self::once())
			->method('record')
			->with('123456782', self::callback(static fn (DateTimeImmutable $d): bool => $d->format('Y-m-d') === '2025-02-28'));
		$listener = $this->listenerWithRecorder(secret: 'flat-secret', recorder: $recorder);

		$body = '{"bsn":"123456782","datumOverlijden":"2025-02-28"}';
		$listener->handle($body, hash_hmac('sha256', $body, 'flat-secret'));
	}//end testFlatDeathDateIsRead()

	/**
	 * A mutation without a death, or with a date that does not exist, records nothing.
	 *
	 * @return void
	 */
	public function testNoOrInvalidDeathDateRecordsNothing(): void {
		$recorder = $this->createMock(BrpDeathRecorder::class);
		$recorder->expects(self::never())->method('record');
		$listener = $this->listenerWithRecorder(secret: 'none-secret', recorder: $recorder);

		foreach (['{"bsn":"123456782"}', '{"bsn":"123456782","datumOverlijden":"2025-02-30"}', '{"bsn":"123456782","datumOverlijden":"gisteren"}'] as $body) {
			$out = $listener->handle($body, hash_hmac('sha256', $body, 'none-secret'));
			self::assertSame(BrpMutationWebhookListener::RESULT_OK, $out['result']);
		}
	}//end testNoOrInvalidDeathDateRecordsNothing()

	/**
	 * A bad signature records no death.
	 *
	 * @return void
	 */
	public function testBadSignatureRecordsNoDeath(): void {
		$recorder = $this->createMock(BrpDeathRecorder::class);
		$recorder->expects(self::never())->method('record');
		$listener = $this->listenerWithRecorder(secret: 'sig-secret', recorder: $recorder);

		$out = $listener->handle('{"bsn":"123456782","datumOverlijden":"2026-12-01"}', 'deadbeef');
		self::assertSame(BrpMutationWebhookListener::RESULT_FORBIDDEN, $out['result']);
	}//end testBadSignatureRecordsNoDeath()
}//end class
