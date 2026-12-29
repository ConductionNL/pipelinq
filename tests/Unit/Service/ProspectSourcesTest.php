<?php

/**
 * ProspectSources tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Exception;
use OCA\Pipelinq\Service\IcpConfigService;
use OCA\Pipelinq\Service\KvkApiClient;
use OCA\Pipelinq\Service\OpenCorporatesApiClient;
use OCA\Pipelinq\Service\ProspectSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Where prospects come from: the KVK first, OpenCorporates for what the KVK did not give.
 */
#[CoversClass(\OCA\Pipelinq\Service\ProspectSources::class)]
class ProspectSourcesTest extends TestCase {

	/**
	 * Sources over the given clients, with OpenCorporates switched on or off.
	 *
	 * @param KvkApiClient            $kvk     The KVK client.
	 * @param OpenCorporatesApiClient $oc      The OpenCorporates client.
	 * @param bool                    $ocOn    Whether the settings enable OpenCorporates.
	 * @param LoggerInterface|null    $logger  The logger, a mock when null.
	 *
	 * @return ProspectSources
	 */
	private function sources(KvkApiClient $kvk, OpenCorporatesApiClient $oc, bool $ocOn, ?LoggerInterface $logger=null): ProspectSources {
		$config = $this->createMock(originalClassName: IcpConfigService::class);
		$config->method('getKvkApiKey')->willReturn('key-1');
		$config->method('getSettings')->willReturn(['openCorporatesEnabled' => $ocOn]);

		return new ProspectSources(
			icpConfig: $config,
			kvkClient: $kvk,
			ocClient: $oc,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}//end sources()

	/**
	 * The KVK result wins for a KVK number both sources return, and OpenCorporates adds the rest.
	 *
	 * @return void
	 */
	public function testTheKvkResultWinsAndOpenCorporatesAddsTheRest(): void {
		$kvk = $this->createMock(originalClassName: KvkApiClient::class);
		$kvk->expects($this->once())->method('search')->with('key-1', ['sector' => 'bouw'])
			->willReturn([['kvkNumber' => '1', 'tradeName' => 'Kvk One']]);
		$oc = $this->createMock(originalClassName: OpenCorporatesApiClient::class);
		$oc->method('search')->willReturn(
			[
				['kvkNumber' => '1', 'tradeName' => 'Oc One'],
				['kvkNumber' => '2', 'tradeName' => 'Oc Two'],
			]
		);

		$result = $this->sources(kvk: $kvk, oc: $oc, ocOn: true)->fetch(criteria: ['sector' => 'bouw']);

		$this->assertSame(
			expected: [['kvkNumber' => '1', 'tradeName' => 'Kvk One'], ['kvkNumber' => '2', 'tradeName' => 'Oc Two']],
			actual: $result
		);
	}//end testTheKvkResultWinsAndOpenCorporatesAddsTheRest()

	/**
	 * With OpenCorporates switched off it is never asked.
	 *
	 * @return void
	 */
	public function testOpenCorporatesIsNotAskedWhenSwitchedOff(): void {
		$kvk = $this->createMock(originalClassName: KvkApiClient::class);
		$kvk->method('search')->willReturn([['kvkNumber' => '1']]);
		$oc = $this->createMock(originalClassName: OpenCorporatesApiClient::class);
		$oc->expects($this->never())->method('search');

		$result = $this->sources(kvk: $kvk, oc: $oc, ocOn: false)->fetch(criteria: []);

		$this->assertSame(expected: [['kvkNumber' => '1']], actual: $result);
	}//end testOpenCorporatesIsNotAskedWhenSwitchedOff()

	/**
	 * A failing KVK is logged as an error and OpenCorporates still answers.
	 *
	 * @return void
	 */
	public function testAFailingKvkIsLoggedAndOpenCorporatesStillAnswers(): void {
		$kvk = $this->createMock(originalClassName: KvkApiClient::class);
		$kvk->method('search')->willThrowException(new Exception('boom'));
		$oc = $this->createMock(originalClassName: OpenCorporatesApiClient::class);
		$oc->method('search')->willReturn([['kvkNumber' => '2']]);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('KVK API search failed', ['error' => 'boom']);

		$result = $this->sources(kvk: $kvk, oc: $oc, ocOn: true, logger: $logger)->fetch(criteria: []);

		$this->assertSame(expected: [['kvkNumber' => '2']], actual: $result);
	}//end testAFailingKvkIsLoggedAndOpenCorporatesStillAnswers()

	/**
	 * A failing OpenCorporates is logged as a warning and the KVK result stands.
	 *
	 * @return void
	 */
	public function testAFailingOpenCorporatesIsLoggedAndTheKvkResultStands(): void {
		$kvk = $this->createMock(originalClassName: KvkApiClient::class);
		$kvk->method('search')->willReturn([['kvkNumber' => '1']]);
		$oc = $this->createMock(originalClassName: OpenCorporatesApiClient::class);
		$oc->method('search')->willThrowException(new Exception('down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('OpenCorporates search failed', ['error' => 'down']);

		$result = $this->sources(kvk: $kvk, oc: $oc, ocOn: true, logger: $logger)->fetch(criteria: []);

		$this->assertSame(expected: [['kvkNumber' => '1']], actual: $result);
	}//end testAFailingOpenCorporatesIsLoggedAndTheKvkResultStands()
}//end class
