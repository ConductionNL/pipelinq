<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The ticket schema's lifecycle, as the import composes it, follows the
 * request-management Allowed Status Transitions table for a request.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-request-status-lifecycle-mvp
 */
#[CoversNothing]
class TicketLifecycleMatchesSpecTest extends TestCase {
	/**
	 * The ticket lifecycle transitions as the import composes them.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function transitions(): array {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$configuration = (new ConfigFileLoaderService(appManager: $apps))->loadConfigurationFile();

		return $configuration['components']['schemas']['ticket']['configuration']['x-openregister-lifecycle']['transitions'];
	}

	/**
	 * Whether some transition takes a ticket from one status to another.
	 */
	private function allows(string $from, string $to): bool {
		foreach ($this->transitions() as $transition) {
			if (($transition['to'] ?? null) === $to && in_array($from, ($transition['from'] ?? []), true) === true) {
				return true;
			}
		}

		return false;
	}

	public function testANewRequestMayBeCompleted(): void {
		$this->assertTrue($this->allows(from: 'new', to: 'completed'));
	}

	public function testANewRequestDoesNotConvertToACase(): void {
		$this->assertFalse($this->allows(from: 'new', to: 'converted'));
	}

	public function testTheTableTransitionsOfARequestInProgressStay(): void {
		foreach (['completed', 'rejected', 'converted'] as $to) {
			$this->assertTrue($this->allows(from: 'in_progress', to: $to), "in_progress -> {$to}");
		}

		foreach (['in_progress', 'rejected'] as $to) {
			$this->assertTrue($this->allows(from: 'new', to: $to), "new -> {$to}");
		}
	}

	public function testEveryMoveTheRequestScreensOfferIsAllowed(): void {
		// src/services/requestStatus.js STATUS_TRANSITIONS: the status select and the board offer these.
		$offered = [
			'new'               => ['in_progress', 'awaiting_customer', 'rejected', 'completed'],
			'in_progress'       => ['awaiting_customer', 'completed', 'rejected', 'converted'],
			'awaiting_customer' => ['in_progress', 'completed', 'rejected'],
		];
		foreach ($offered as $from => $targets) {
			foreach ($targets as $to) {
				$this->assertTrue($this->allows(from: $from, to: $to), "{$from} -> {$to}");
			}
		}
	}

	public function testTerminalStatusesLeadNowhere(): void {
		foreach ($this->transitions() as $name => $transition) {
			foreach (['completed', 'rejected', 'converted'] as $terminal) {
				$this->assertNotContains($terminal, ($transition['from'] ?? []), "{$name} leaves {$terminal}");
			}
		}
	}

	public function testCompletedAndRejectedAreTerminal(): void {
		foreach (['completed', 'rejected'] as $terminal) {
			foreach (['new', 'in_progress', 'awaiting_customer', 'completed', 'rejected', 'converted'] as $to) {
				$this->assertFalse($this->allows(from: $terminal, to: $to), "{$terminal} -> {$to}");
			}
		}
	}
}
