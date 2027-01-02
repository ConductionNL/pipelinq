<?php

/**
 * Tail coverage for SeedPartyKinds: the name, an unconfigured registry and
 * failing writes of kinds and of the client acceptance.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Repair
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

namespace OCA\Pipelinq\Tests\Unit\Repair;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\PartyKindRegistryServiceInterface;
use OCA\Pipelinq\Repair\SeedPartyKinds;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tail tests for SeedPartyKinds.
 */
#[CoversClass(\OCA\Pipelinq\Repair\SeedPartyKinds::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class SeedPartyKindsTail2Test extends TestCase {
	/**
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * @var PartyKindRegistryServiceInterface&MockObject
	 */
	private PartyKindRegistryServiceInterface $registry;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the step.
	 *
	 * @param array<string, string> $config App-config values.
	 *
	 * @return SeedPartyKinds
	 */
	private function step(array $config): SeedPartyKinds {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->registry = $this->createMock(PartyKindRegistryServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new SeedPartyKinds($appConfig, $this->objectService, $this->registry, $this->logger);
	}

	/**
	 * The step names itself.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame('Seed the party kinds the fleet already uses', $this->step(config: [])->getName());
	}

	/**
	 * Without a party kind schema nothing is read or written.
	 *
	 * @return void
	 */
	public function testUnconfiguredRegistrySkipsTheSeed(): void {
		$step = $this->step(config: ['register' => 'reg-1']);
		$this->registry->expects($this->never())->method('vocabulary');
		$this->objectService->expects($this->never())->method('saveObject');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Party kind registry not configured — skipping the seed.');

		$step->run($output);
	}

	/**
	 * A kind that cannot be written is logged and not counted as seeded.
	 *
	 * @return void
	 */
	public function testAFailedKindWriteIsLoggedAndNotCounted(): void {
		$step = $this->step(config: ['register' => 'reg-1', 'partyKind_schema' => 'sch-kind']);
		$existing = ['aanvrager', 'gemachtigde', 'belanghebbende', 'melder', 'contactpersoon', 'burger'];
		$this->registry->method('vocabulary')->willReturn(array_fill_keys($existing, []));
		$this->objectService->expects($this->once())->method('saveObject')->willThrowException(new RuntimeException('refused'));
		$this->logger->expects($this->once())->method('error')->with(
			'SeedPartyKinds: could not seed a party kind',
			['code' => 'bedrijf', 'exception' => 'refused']
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Party kinds: 0 seeded, 6 already declared.');

		$step->run($output);
	}

	/**
	 * A client acceptance that cannot be written is logged, not announced.
	 *
	 * @return void
	 */
	public function testAFailedAcceptanceWriteIsLogged(): void {
		$step = $this->step(config: ['register' => 'reg-1', 'partyKind_schema' => 'sch-kind', 'partyKindAcceptance_schema' => 'sch-acc']);
		$all = ['aanvrager', 'gemachtigde', 'belanghebbende', 'melder', 'contactpersoon', 'burger', 'bedrijf'];
		$this->registry->method('vocabulary')->willReturn(array_fill_keys($all, []));
		$this->registry->expects($this->atLeastOnce())->method('acceptanceFor')->with(SeedPartyKinds::CLIENT_KIND_RECORD_TYPE)->willReturn(null);
		$this->objectService->expects($this->once())->method('saveObject')->willThrowException(new RuntimeException('no schema'));
		$this->logger->expects($this->once())->method('error')->with(
			'SeedPartyKinds: could not declare the kinds a client is offered',
			['exception' => 'no schema']
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('Party kinds: 0 seeded, 7 already declared.');

		$step->run($output);
	}
}
