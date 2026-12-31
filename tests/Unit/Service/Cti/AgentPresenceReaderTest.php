<?php

/**
 * Unit tests for AgentPresenceReader: an agent only ever gets their own presence row.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/cti-screenpop-adapter/spec.md#requirement-click-to-dial-outbound-req-cti-003
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti;

use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Service\Cti\AgentPresenceReader;
use OCA\Pipelinq\Util\SerialisedPayload;
use OCA\Pipelinq\Util\SerialisedToArray;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\Cti\AgentPresenceReader::class)]
#[UsesClass(\OCA\Pipelinq\Service\ClientFields\ClientFieldValues::class)]
#[UsesClass(\OCA\Pipelinq\Service\Support\CastingSerialisedToArray::class)]
#[UsesClass(SerialisedToArray::class)]
#[UsesClass(SerialisedPayload::class)]
class AgentPresenceReaderTest extends TestCase {

	/**
	 * Build the reader.
	 *
	 * @param string      $register  The configured register.
	 * @param string      $schema    The configured presence schema.
	 * @param bool        $usable    Whether the service account is usable.
	 * @param bool        $installed Whether OpenRegister is installed.
	 * @param object|null $objects   The object service the container returns.
	 * @param bool        $expectLog Whether a warning is expected.
	 *
	 * @return AgentPresenceReader
	 */
	private function reader(
		string $register = 'reg',
		string $schema = 'sch',
		bool $usable = true,
		bool $installed = true,
		?object $objects = null,
		bool $expectLog = false
	): AgentPresenceReader {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $key === 'ctiAgentPresence_schema' ? $schema : $default
		);
		$resolver = $this->createMock(RegisterResolverServiceInterface::class);
		$resolver->method('resolve')->willReturn($register);
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('status')->willReturn(['usable' => $usable]);
		$account->method('runAs')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn($installed);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects ?? new \stdClass());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($expectLog ? $this->once() : $this->never())->method('warning');

		return new AgentPresenceReader($account, $logger, $config, $container, $apps, $resolver);
	}//end reader()

	/**
	 * An object service answering the given rows.
	 *
	 * @param array $rows The rows.
	 *
	 * @return object
	 */
	private function objects(array $rows): object {
		return new class($rows) {
			public array $seen = [];

			public function __construct(private array $rows) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->seen = $config;
				return $this->rows;
			}
		};
	}//end objects()

	/**
	 * Not set up, or an unusable service account, reads nothing.
	 *
	 * @return void
	 */
	public function testNotSetUpOrUnusableAccountGivesEmpty(): void {
		$this->assertSame([], $this->reader(register: '')->presenceOf('anna'));
		$this->assertSame([], $this->reader(schema: '')->presenceOf('anna'));
		$this->assertSame([], $this->reader(usable: false)->presenceOf('anna'));
	}//end testNotSetUpOrUnusableAccountGivesEmpty()

	/**
	 * The agent's own row is returned and the lookup is filtered on them.
	 *
	 * @return void
	 */
	public function testReturnsTheAgentsOwnRow(): void {
		$objects = $this->objects([['user_id' => 'anna', 'extension' => '101']]);

		$row = $this->reader(objects: $objects)->presenceOf('anna');

		$this->assertSame(['user_id' => 'anna', 'extension' => '101'], $row);
		$this->assertSame(
			['filters' => ['register' => 'reg', 'schema' => 'sch', 'user_id' => 'anna'], 'limit' => 1],
			$objects->seen
		);
	}//end testReturnsTheAgentsOwnRow()

	/**
	 * A store that ignored the filter must not hand over a colleague's row.
	 *
	 * @return void
	 */
	public function testAColleaguesRowIsNeverReturned(): void {
		$objects = $this->objects([['user_id' => 'bob', 'extension' => '102']]);

		$this->assertSame([], $this->reader(objects: $objects)->presenceOf('anna'));
	}//end testAColleaguesRowIsNeverReturned()

	/**
	 * Without OpenRegister the read fails softly and is logged.
	 *
	 * @return void
	 */
	public function testMissingOpenRegisterGivesEmptyAndLogs(): void {
		$this->assertSame([], $this->reader(installed: false, expectLog: true)->presenceOf('anna'));
	}//end testMissingOpenRegisterGivesEmptyAndLogs()

	/**
	 * A failing lookup gives an empty row and is logged.
	 *
	 * @return void
	 */
	public function testFailingLookupGivesEmptyAndLogs(): void {
		$objects = new class() {
			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				throw new RuntimeException('down');
			}
		};

		$this->assertSame([], $this->reader(objects: $objects, expectLog: true)->presenceOf('anna'));
	}//end testFailingLookupGivesEmptyAndLogs()
}//end class
