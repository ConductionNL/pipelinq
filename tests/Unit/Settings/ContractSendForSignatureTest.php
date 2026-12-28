<?php

/**
 * The send-for-signature action on a contract, as the register ships it.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/portal-contract-signing/tasks.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;

/**
 * An employee sends a contract for signature from the contract page: the action
 * sets signatureStatus to awaiting, and is offered only to a contract that has
 * no signature status yet. The schema is read through the loader OpenRegister's
 * import uses, so the fragments are merged.
 *
 * @covers \OCA\Pipelinq\Service\ConfigFileLoaderService
 * @uses \OCA\Pipelinq\Service\ConfigFragmentValue
 */
class ContractSendForSignatureTest extends TestCase {

	/**
	 * The declared action.
	 *
	 * @var array<string, mixed>
	 */
	private array $action;

	/**
	 * Load the merged register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$schema   = ($register['components']['schemas']['salesContract'] ?? []);
		$actions  = ($schema['configuration']['x-openregister-action'] ?? $schema['x-openregister-action'] ?? []);
		$this->assertArrayHasKey('send-for-signature', $actions);
		$this->action = $actions['send-for-signature'];
	}//end setUp()

	/**
	 * The action writes awaiting into signatureStatus of the contract it runs on.
	 *
	 * @return void
	 */
	public function testTheActionSetsTheSignatureStatusToAwaiting(): void {
		$step = $this->action['steps'][0];

		$this->assertSame('openregister.object-write', $step['type']);
		$this->assertSame('update', $step['config']['operation']);
		$this->assertSame('salesContract', $step['config']['schema']);
		$this->assertSame(['signatureStatus' => 'awaiting'], $step['config']['fields']);
		$this->assertSame('uuid', $step['config']['match'][0]['property']);
		$this->assertContains('header', $this->action['surfaces']);
	}//end testTheActionSetsTheSignatureStatusToAwaiting()

	/**
	 * Only a contract without a signature status is offered the action: a
	 * waiting, signed or refused one is not.
	 *
	 * @return void
	 */
	public function testOnlyAContractWithoutASignatureStatusIsOffered(): void {
		$when = $this->action['when'];
		$this->assertSame(['!' => [['var' => 'object.signatureStatus']]], $when);

		foreach (['awaiting', 'signed', 'refused'] as $status) {
			$this->assertTrue($this->truthy($status), $status . ' hides the action');
		}

		$this->assertFalse($this->truthy(null), 'a contract without status is offered it');
		$this->assertNotEmpty($this->action['whenMessage']['en']);
	}//end testOnlyAContractWithoutASignatureStatusIsOffered()

	/**
	 * The `!` rule of the action over a signature status: true hides the action.
	 *
	 * @param string|null $status The signature status of the contract.
	 *
	 * @return boolean Whether the status is set.
	 */
	private function truthy(?string $status): bool {
		return ($status !== null && $status !== '');
	}//end truthy()
}//end class
