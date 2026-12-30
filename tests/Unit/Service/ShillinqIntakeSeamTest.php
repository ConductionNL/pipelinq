<?php

/**
 * Pipelinq ShillinqIntakeSeamTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use Exception;
use OCA\Pipelinq\Service\ShillinqIntakeSeam;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The seam answers with shillinq's services, or with nothing and `default` when they are absent.
 *
 *
 * @spec openspec/specs/time-approval-workflow/spec.md
 */
#[CoversClass(\OCA\Pipelinq\Service\ShillinqIntakeSeam::class)]
class ShillinqIntakeSeamTest extends TestCase {

	/**
	 * A container that answers with the given services by FQCN, and throws for the rest.
	 *
	 * @param array<string, mixed> $services The services by FQCN.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $services): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): mixed {
				if (array_key_exists($id, $services) === false) {
					throw new Exception('not found: ' . $id);
				}

				return $services[$id];
			}
		);
		return $container;
	}//end container()

	/**
	 * An installed intake service with an ingest method is returned.
	 *
	 * @return void
	 */
	public function testTheIntakeServiceIsReturnedWhenItCanIngest(): void {
		$intake = new class() {

			/**
			 * Ingest a batch.
			 *
			 * @return array<string, mixed>
			 */
			public function ingest(): array {
				return [];
			}//end ingest()
		};

		$seam = new ShillinqIntakeSeam(container: $this->container(services: ['OCA\\Shillinq\\Service\\TimeIntakeService' => $intake]));

		self::assertSame(expected: $intake, actual: $seam->intakeService());
	}//end testTheIntakeServiceIsReturnedWhenItCanIngest()

	/**
	 * A missing service, or one without ingest, resolves to null.
	 *
	 * @return void
	 */
	public function testTheIntakeServiceIsNullWhenAbsentOrWithoutIngest(): void {
		self::assertNull(actual: (new ShillinqIntakeSeam(container: $this->container(services: [])))->intakeService());
		$withoutIngest = $this->container(services: ['OCA\\Shillinq\\Service\\TimeIntakeService' => new \stdClass()]);
		self::assertNull(actual: (new ShillinqIntakeSeam(container: $withoutIngest))->intakeService());
	}//end testTheIntakeServiceIsNullWhenAbsentOrWithoutIngest()

	/**
	 * The active administration id comes from shillinq's context service.
	 *
	 * @return void
	 */
	public function testTheAdministrationIdComesFromTheContextService(): void {
		$context = new class() {

			/**
			 * The context.
			 *
			 * @return array<string, string>
			 */
			public function buildContext(): array {
				return ['activeAdministrationId' => 'adm-7'];
			}//end buildContext()
		};

		$seam = new ShillinqIntakeSeam(container: $this->container(services: ['OCA\\Shillinq\\Service\\AdministrationContextService' => $context]));

		self::assertSame(expected: 'adm-7', actual: $seam->administrationId());
	}//end testTheAdministrationIdComesFromTheContextService()

	/**
	 * Without shillinq's context service, or with an empty id, the id is `default`.
	 *
	 * @return void
	 */
	public function testTheAdministrationIdFallsBackToDefault(): void {
		$empty = new class() {

			/**
			 * The context.
			 *
			 * @return array<string, string>
			 */
			public function buildContext(): array {
				return ['activeAdministrationId' => ''];
			}//end buildContext()
		};

		self::assertSame(expected: 'default', actual: (new ShillinqIntakeSeam(container: $this->container(services: [])))->administrationId());
		$emptyContext = $this->container(services: ['OCA\\Shillinq\\Service\\AdministrationContextService' => $empty]);
		self::assertSame(expected: 'default', actual: (new ShillinqIntakeSeam(container: $emptyContext))->administrationId());
	}//end testTheAdministrationIdFallsBackToDefault()
}//end class
