<?php

/**
 * Unit tests for ActiveLoyaltyProgrammes: which rows it returns and when it
 * answers none.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/loyalty-program/spec.md#REQ-LOY-005
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\BackgroundJob;

use OCA\Pipelinq\BackgroundJob\ActiveLoyaltyProgrammes;
use OCA\Pipelinq\Tests\Unit\Service\Support\ConfigRegisterResolver;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\Pipelinq\BackgroundJob\ActiveLoyaltyProgrammes::class)]
class ActiveLoyaltyProgrammesTest extends TestCase {

	/**
	 * Build the subject with the given configuration values.
	 *
	 * @param string $register The configured register.
	 * @param string $schema   The configured programme schema.
	 * @param object $objects  What the container returns for the object service.
	 *
	 * @return ActiveLoyaltyProgrammes
	 */
	private function subject(string $register, string $schema, object $objects): ActiveLoyaltyProgrammes {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $key === 'register' ? $register : $schema
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ActiveLoyaltyProgrammes($config, $container, new ConfigRegisterResolver(appConfig: $config));
	}//end subject()

	/**
	 * Without a register or a schema nothing is looked up.
	 *
	 * @return void
	 */
	public function testNoRegisterOrSchemaGivesNoRowsAndNoLookup(): void {
		$objects = new class() {
			public int $calls = 0;

			public function findAll(array $config): array {
				$this->calls++;
				return [['id' => 'x']];
			}
		};

		$this->assertSame([], $this->subject('', 'schema', $objects)->rows());
		$this->assertSame([], $this->subject('register', '', $objects)->rows());
		$this->assertSame(0, $objects->calls);
	}//end testNoRegisterOrSchemaGivesNoRowsAndNoLookup()

	/**
	 * The lookup asks for the active programmes of the configured register and schema.
	 *
	 * @return void
	 */
	public function testRowsAreTheActiveProgrammesOfTheConfiguredRegister(): void {
		$objects = new class() {
			public array $seen = [];

			public function findAll(array $config): array {
				$this->seen = $config;
				return [['id' => 'a'], ['id' => 'b']];
			}
		};

		$rows = $this->subject('reg-1', 'sch-1', $objects)->rows();

		$this->assertSame([['id' => 'a'], ['id' => 'b']], $rows);
		$this->assertSame(
			['filters' => ['status' => 'active', 'register' => 'reg-1', 'schema' => 'sch-1'], 'limit' => 500],
			$objects->seen
		);
	}//end testRowsAreTheActiveProgrammesOfTheConfiguredRegister()

	/**
	 * A failing lookup answers no rows instead of throwing.
	 *
	 * @return void
	 */
	public function testAFailingLookupGivesNoRows(): void {
		$objects = new class() {
			public function findAll(array $config): array {
				throw new RuntimeException('down');
			}
		};

		$this->assertSame([], $this->subject('reg-1', 'sch-1', $objects)->rows());
	}//end testAFailingLookupGivesNoRows()

	/**
	 * An answer that is not a list gives no rows.
	 *
	 * @return void
	 */
	public function testANonArrayAnswerGivesNoRows(): void {
		$objects = new class() {
			public function findAll(array $config): ?object {
				return new \stdClass();
			}
		};

		$this->assertSame([], $this->subject('reg-1', 'sch-1', $objects)->rows());
	}//end testANonArrayAnswerGivesNoRows()
}//end class
