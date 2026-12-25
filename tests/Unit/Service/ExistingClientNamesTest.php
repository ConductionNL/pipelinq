<?php

/**
 * Tests for the exclusion of existing clients from prospect results.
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
 * @spec openspec/specs/prospect-discovery/spec.md#requirement-existing-client-exclusion
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ExistingClientNames;
use OCA\Pipelinq\Service\SettingsService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Which prospects are dropped because the company is already a client.
 */
class ExistingClientNamesTest extends TestCase {
	/**
	 * Build the class over a stubbed OpenRegister object service.
	 *
	 * @param array<int, mixed> $clients   What findAll returns.
	 * @param bool              $installed Whether OpenRegister is installed.
	 * @param bool              $failing   Whether the lookup throws.
	 *
	 * @return ExistingClientNames
	 */
	private function build(array $clients, bool $installed=true, bool $failing=false): ExistingClientNames {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnMap(
			[
				['register', 'pipelinq'],
				['client_schema', 'client'],
			]
		);

		$objects = new class($clients, $failing) {
			/**
			 * Constructor.
			 *
			 * @param array<int, mixed> $clients The stored clients.
			 * @param bool              $failing Whether findAll throws.
			 */
			public function __construct(private array $clients, private bool $failing) {
			}//end __construct()

			/**
			 * The stored clients.
			 *
			 * @param array $config The query.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config): array {
				if ($this->failing === true) {
					throw new \RuntimeException(message: 'OpenRegister is down');
				}

				return $this->clients;
			}//end findAll()
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$apps = [];
		if ($installed === true) {
			$apps = ['openregister'];
		}

		$appManager->method('getInstalledApps')->willReturn($apps);

		return new ExistingClientNames(
			settings: $settings,
			container: $container,
			appManager: $appManager,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end build()

	/**
	 * With no clients every prospect is kept.
	 *
	 * @return void
	 */
	public function testWithoutClientsEveryProspectIsKept(): void {
		$prospects = [['tradeName' => 'Acme'], ['tradeName' => 'Beta']];

		$this->assertSame(expected: $prospects, actual: $this->build(clients: [])->exclude(prospects: $prospects));
	}//end testWithoutClientsEveryProspectIsKept()

	/**
	 * A prospect named like a client is dropped, whatever the case or the spaces around it.
	 *
	 * @return void
	 */
	public function testAProspectNamedLikeAClientIsDroppedIgnoringCase(): void {
		$clients   = [['name' => ' ACME '], ['tradeName' => 'Gamma']];
		$prospects = [['tradeName' => 'acme'], ['tradeName' => 'Beta'], ['tradeName' => 'GAMMA '], ['tradeName' => '']];

		$kept = $this->build(clients: $clients)->exclude(prospects: $prospects);

		$this->assertSame(expected: ['Beta', ''], actual: array_column(array: $kept, column_key: 'tradeName'));
	}//end testAProspectNamedLikeAClientIsDroppedIgnoringCase()

	/**
	 * Without OpenRegister nothing is excluded.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingIsExcluded(): void {
		$prospects = [['tradeName' => 'Acme']];

		$this->assertSame(
			expected: $prospects,
			actual: $this->build(clients: [['name' => 'Acme']], installed: false)->exclude(prospects: $prospects)
		);
	}//end testWithoutOpenRegisterNothingIsExcluded()

	/**
	 * A failing client lookup excludes nothing and does not break discovery.
	 *
	 * @return void
	 */
	public function testAFailingLookupExcludesNothing(): void {
		$prospects = [['tradeName' => 'Acme']];

		$this->assertSame(
			expected: $prospects,
			actual: $this->build(clients: [], failing: true)->exclude(prospects: $prospects)
		);
	}//end testAFailingLookupExcludesNothing()
}//end class
