<?php

/**
 * IntegriqConsentClient: config and url failures, and plain-text evidence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\Consent\ConsentAsk;
use OCA\Pipelinq\Service\IntegriqConsentClient;
use OCA\Pipelinq\Tests\Unit\Support\FakeIntegriq;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Pipelinq\Service\IntegriqConsentClient::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentAsk::class)]
#[UsesClass(\OCA\Pipelinq\Service\Consent\ConsentQuestion::class)]
#[UsesClass(\OCA\Pipelinq\Support\FleetAppServices::class)]
class IntegriqConsentClientCoverageTest extends TestCase {

	/**
	 * A client over the fake integriq and this url generator.
	 *
	 * @param FakeIntegriq   $integriq The fake integriq.
	 * @param IAppConfig     $config   The app config.
	 * @param IURLGenerator  $urls     The url generator.
	 *
	 * @return IntegriqConsentClient
	 */
	private function client(FakeIntegriq $integriq, IAppConfig $config, IURLGenerator $urls): IntegriqConsentClient {
		return new IntegriqConsentClient(
			dispatcher: $integriq,
			appConfig: $config,
			urlGenerator: $urls,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end client()

	/**
	 * A config read that throws means no cutover.
	 *
	 * @return void
	 */
	public function testUnreadableConfigIsNoCutover(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willThrowException(new RuntimeException('db'));

		self::assertFalse($this->client(new FakeIntegriq(), $config, $this->createMock(IURLGenerator::class))->isCutover());
	}//end testUnreadableConfigIsNoCutover()

	/**
	 * A url generator that throws gives integriq an empty base url, and the decision still comes.
	 *
	 * @return void
	 */
	public function testUrlFailureGivesEmptyBaseUrl(): void {
		$integriq = new FakeIntegriq();
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willThrowException(new RuntimeException('no url'));

		$decision = $this->client($integriq, $this->createMock(IAppConfig::class), $urls)->decideOne(
			ask: new ConsentAsk(channel: 'email', category: 'service', requiresConsent: false),
			recipient: ['address' => 'a@example.nl']
		);

		self::assertTrue($decision['send']);
		self::assertSame('', $integriq->decisionEvents[0]->getBaseUrl());
	}//end testUrlFailureGivesEmptyBaseUrl()

	/**
	 * Evidence given as plain text is sent as `text`.
	 *
	 * @return void
	 */
	public function testPlainEvidenceIsWrapped(): void {
		$integriq = new FakeIntegriq();
		$this->client($integriq, $this->createMock(IAppConfig::class), $this->createMock(IURLGenerator::class))->record(
			['address' => 'a@example.nl', 'state' => 'opted-out', 'channel' => 'email', 'evidence' => 'unsubscribe link']
		);

		self::assertSame(['text' => 'unsubscribe link'], $integriq->changeEvents[0]->toRequest()['evidence']);
	}//end testPlainEvidenceIsWrapped()
}//end class
