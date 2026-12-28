<?php

/**
 * Unit tests for PortalLinkSigner.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalLinkSigner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

/**
 * The booking portal's manage-link tokens: signed, opened, expired, forged.
 *
 * @covers \OCA\Pipelinq\Service\Portal\PortalLinkSigner
 */
class PortalLinkSignerTest extends TestCase {

	/**
	 * The current time the signer sees.
	 *
	 * @var int
	 */
	private int $now = 1700000000;

	/**
	 * The app config values, shared so a minted key is read back.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * A signer over an in-memory app config and a fixed clock.
	 *
	 * @param ISecureRandom|null $random The CSPRNG.
	 *
	 * @return PortalLinkSigner The signer.
	 */
	private function signer(?ISecureRandom $random = null): PortalLinkSigner {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		if ($random === null) {
			$random = $this->createMock(ISecureRandom::class);
			$random->method('generate')->willReturn(str_repeat('K', 64));
		}

		return new PortalLinkSigner(appConfig: $appConfig, time: $time, secureRandom: $random);
	}//end signer()

	/**
	 * A signed link opens to its payload, valid for 30 days.
	 *
	 * @return void
	 */
	public function testSignedLinkOpensToItsPayload(): void {
		$signer = $this->signer();
		$token  = $signer->sign(bookingId: 'b-1', action: 'cancel', customerId: 'c-9');

		$payload = $signer->open(token: $token);

		$this->assertIsArray($payload);
		$this->assertSame('b-1', $payload['bookingId']);
		$this->assertSame('cancel', $payload['action']);
		$this->assertSame('c-9', $payload['customerId']);
		$this->assertSame(1700000000 + (30 * 24 * 3600), $payload['expiresAt']);
	}//end testSignedLinkOpensToItsPayload()

	/**
	 * The signing key is minted once and reused.
	 *
	 * @return void
	 */
	public function testSigningKeyIsMintedOnce(): void {
		$random = $this->createMock(ISecureRandom::class);
		$random->expects($this->once())->method('generate')->willReturn(str_repeat('Z', 64));
		$signer = $this->signer(random: $random);

		$signer->sign(bookingId: 'b-1', action: 'reschedule');
		$signer->sign(bookingId: 'b-2', action: 'cancel');

		$this->assertSame(str_repeat('Z', 64), $this->config['appointment_portal_signing_key']);
	}//end testSigningKeyIsMintedOnce()

	/**
	 * A link past its expiry opens as expired.
	 *
	 * @return void
	 */
	public function testExpiredLink(): void {
		$signer    = $this->signer();
		$token     = $signer->sign(bookingId: 'b-1', action: 'cancel');
		$this->now = (1700000000 + (31 * 24 * 3600));

		$this->assertSame('expired', $signer->open(token: $token));
	}//end testExpiredLink()

	/**
	 * A malformed or forged token opens as invalid.
	 *
	 * @return void
	 */
	public function testForgedOrMalformedLinkIsInvalid(): void {
		$signer = $this->signer();
		$token  = $signer->sign(bookingId: 'b-1', action: 'cancel');
		[$body] = explode('.', $token);

		$this->assertSame('invalid', $signer->open(token: 'no-dot'));
		$this->assertSame('invalid', $signer->open(token: $body . '.forged'));

		$this->config['appointment_portal_signing_key'] = 'another-key';
		$this->assertSame('invalid', $signer->open(token: $token));
	}//end testForgedOrMalformedLinkIsInvalid()
}//end class
