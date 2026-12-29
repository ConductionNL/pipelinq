<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The POS transaction and refund state machines are declared on their register schemas, not coded:
 * each transition names its states and the guard class that decides who may run it.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 * @spec openspec/specs/pos-lifecycle-guard-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * The register file declares the lifecycle of posTransaction and posRefund.
 */
class PosLifecycleDeclarationTest extends TestCase {

	/**
	 * The lifecycle annotation of one schema, as the install imports it.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, mixed> The lifecycle annotation.
	 */
	private function lifecycle(string $schema): array {
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register  = (new ConfigFileLoaderService(appManager: $appManager))->loadConfigurationFile();
		$lifecycle = ($register['components']['schemas'][$schema]['configuration']['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray(actual: $lifecycle, message: $schema . ' must declare x-openregister-lifecycle');

		return $lifecycle;
	}//end lifecycle()

	/**
	 * Each transition of a lifecycle as `from -> to`, by name.
	 *
	 * @param array<string, mixed> $lifecycle The lifecycle annotation.
	 *
	 * @return array<string, string> Transition name => `from,from>to`.
	 */
	private function shape(array $lifecycle): array {
		$shape = [];
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$shape[$name] = implode(separator: ',', array: $transition['from']) . '>' . $transition['to'];
		}

		return $shape;
	}//end shape()

	/**
	 * A posTransaction moves along the five declared transitions on its `status`, each behind a guard class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-lifecycle-guard-adoption/spec.md#scenario-postransaction-transitions-are-declarative
	 */
	public function testPosTransactionTransitionsAreDeclarative(): void {
		$lifecycle = $this->lifecycle(schema: 'posTransaction');

		$this->assertSame(expected: 'status', actual: $lifecycle['field']);
		$this->assertSame(
			expected: [
				'confirm' => 'draft,parked>confirmed',
				'settle'  => 'confirmed>settled',
				'park'    => 'draft>parked',
				'resume'  => 'parked>draft',
				'refund'  => 'confirmed,settled>refunded',
			],
			actual: $this->shape(lifecycle: $lifecycle)
		);
		$this->assertEveryTransitionNamesAnExistingGuard(lifecycle: $lifecycle);
	}//end testPosTransactionTransitionsAreDeclarative()

	/**
	 * A posRefund is completed or rejected from pending, each behind a guard class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pos-lifecycle-guard-adoption/spec.md#scenario-posrefund-transitions-are-declarative
	 */
	public function testPosRefundTransitionsAreDeclarative(): void {
		$lifecycle = $this->lifecycle(schema: 'posRefund');

		$this->assertSame(expected: 'status', actual: $lifecycle['field']);
		$this->assertSame(
			expected: ['complete' => 'pending>completed', 'reject' => 'pending>rejected'],
			actual: $this->shape(lifecycle: $lifecycle)
		);
		$this->assertEveryTransitionNamesAnExistingGuard(lifecycle: $lifecycle);
	}//end testPosRefundTransitionsAreDeclarative()

	/**
	 * Every transition's `requires` is a guard class that exists.
	 *
	 * @param array<string, mixed> $lifecycle The lifecycle annotation.
	 *
	 * @return void
	 */
	private function assertEveryTransitionNamesAnExistingGuard(array $lifecycle): void {
		foreach ($lifecycle['transitions'] as $name => $transition) {
			$guard = ($transition['requires'] ?? '');
			$this->assertNotSame(expected: '', actual: $guard, message: $name . ' must name a requires guard');
			$this->assertTrue(condition: class_exists($guard), message: $name . ' names a guard that does not exist: ' . $guard);
		}
	}//end assertEveryTransitionNamesAnExistingGuard()
}//end class
