<?php

/**
 * Unit tests for ManageLinkSigner.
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
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ManageLinkSigner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

/**
 * The manage links carry their booking and action, expire after 30 days and refuse a forged token.
 */
class ManageLinkSignerTest extends TestCase {

	/**
	 * The clock the signer reads.
	 *
	 * @var int
	 */
	private int $now = 1700000000;

	/**
	 * The signing key the config holds.
	 *
	 * @var string
	 */
	private string $storedKey = '';

	/**
	 * A signer over a fake config, clock and random source.
	 *
	 * @return ManageLinkSigner
	 */
	private function signer(): ManageLinkSigner {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn () => $this->storedKey);
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->storedKey = $value;
			return true;
		});
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);
		$random = $this->createMock(originalClassName: ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('K', 64));

		return new ManageLinkSigner(appConfig: $appConfig, time: $time, secureRandom: $random);
	}

	/**
	 * A signed link opens to its payload and the key is minted once.
	 *
	 * @return void
	 */
	public function testASignedLinkOpensToItsPayloadAndTheKeyIsMintedOnce(): void {
		$signer = $this->signer();
		$token = $signer->signLink(bookingId: 'b-1', action: 'cancel', customerId: 'c-9');

		$payload = $signer->openSignedLink(token: $token);

		$this->assertIsArray(actual: $payload);
		$this->assertSame(expected: 'b-1', actual: $payload['bookingId']);
		$this->assertSame(expected: 'cancel', actual: $payload['action']);
		$this->assertSame(expected: 'c-9', actual: $payload['customerId']);
		$this->assertSame(expected: str_repeat('K', 64), actual: $this->storedKey);
	}

	/**
	 * A link older than 30 days is expired.
	 *
	 * @return void
	 */
	public function testALinkExpiresAfterThirtyDays(): void {
		$signer = $this->signer();
		$token = $signer->signLink(bookingId: 'b-1', action: 'reschedule');

		$this->now += (30 * 24 * 3600) + 1;

		$this->assertSame(expected: 'expired', actual: $signer->openSignedLink(token: $token));
	}

	/**
	 * A forged or malformed token is invalid.
	 *
	 * @return void
	 */
	public function testATamperedOrMalformedTokenIsInvalid(): void {
		$signer = $this->signer();
		$token = $signer->signLink(bookingId: 'b-1', action: 'cancel');
		[$body, $signature] = explode('.', $token);

		$this->assertSame(expected: 'invalid', actual: $signer->openSignedLink(token: $body . '.' . strrev($signature)));
		$this->assertSame(expected: 'invalid', actual: $signer->openSignedLink(token: 'no-dot-here'));
	}
}
