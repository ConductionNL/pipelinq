<?php

/**
 * Pushdown test for PosRoleService::countActiveStaffForRole().
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Pipelinq\Service\PosRoleService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins that the role filter reaches findAll(config:) and isActive stays in PHP.
 *
 * @spec openspec/specs/openregister-integration/spec.md#scenario-active-staff-for-role-count-pushes-the-role-filter-down
 */
class PosRoleCountPushdownTest extends TestCase {

	/**
	 * The posRole equality is sent server-side, only matching rows come back,
	 * and a row without isActive still counts as active.
	 *
	 * @return void
	 */
	public function testRoleFilterIsPushedDownAndMissingFlagCounts(): void {
		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default=''): string {
				return match ($key) {
					'register' => 'pipelinq',
					'posStaff_schema' => 'posStaff',
					default => $default,
				};
			}
		);

		// The fake honours ONLY the server-side filters it receives and records
		// every config, so the rows PHP sees are exactly what was requested.
		$fake = new class extends ObjectService {
			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $configs = [];

			/**
			 * @var array<int, array<string, mixed>>
			 */
			public array $returned = [];

			/**
			 * No-op constructor.
			 */
			public function __construct() {
			}//end __construct()

			/**
			 * @param array<string, mixed> $config        The find config.
			 * @param bool                 $_rbac         Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<int, array<string, mixed>>
			 *
			 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
			 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
			 */
			public function findAll(array $config=[], bool $_rbac=true, bool $_multitenancy=true): array {
				$this->configs[] = $config;
				$rows = [
					['id' => 's1', 'posRole' => 'role-1', 'isActive' => true],
					['id' => 's2', 'posRole' => 'role-1', 'isActive' => false],
					['id' => 's3', 'posRole' => 'role-1'],
					['id' => 's4', 'posRole' => 'role-2', 'isActive' => true],
				];
				$filters = ($config['filters'] ?? []);
				unset($filters['register'], $filters['schema']);
				foreach ($rows as $row) {
					foreach ($filters as $key => $value) {
						if (($row[$key] ?? null) !== $value) {
							continue 2;
						}
					}

					$this->returned[] = $row;
				}

				return $this->returned;
			}//end findAll()
		};

		$service = new PosRoleService(
			appConfig: $appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			objectService: $fake,
			l10n: \OCA\Pipelinq\Tests\Unit\Support\SourceL10n::for(test: $this),
			registerResolver: new RegisterResolverService(appConfig: $appConfig),
		);

		$count = $service->countActiveStaffForRole(roleId: 'role-1');

		self::assertCount(expectedCount: 1, haystack: $fake->configs);
		self::assertSame(expected: 'role-1', actual: $fake->configs[0]['filters']['posRole']);
		self::assertSame(expected: 'posStaff', actual: $fake->configs[0]['filters']['schema']);
		self::assertSame(expected: ['s1', 's2', 's3'], actual: array_column(array: $fake->returned, column_key: 'id'));
		// The isActive predicate stays in PHP: s1 active + s3 missing flag.
		self::assertSame(expected: 2, actual: $count);
	}//end testRoleFilterIsPushedDownAndMissingFlagCounts()
}//end class
