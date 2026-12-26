<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalContractSigning;
use PHPUnit\Framework\TestCase;

/**
 * The sign and refuse actions are offered only on a waiting contract, only to a client administrator.
 *
 * @covers \OCA\Pipelinq\Portal\PortalContractSigning
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
class PortalContractSigningTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function actions(): array {
		return [
			'sign' => [PortalContractSigning::signAction(), 'sign'],
			'refuse' => [PortalContractSigning::refuseAction(), 'refuse'],
		];
	}

	/**
	 * @dataProvider actions
	 * @param array<string, mixed> $action
	 */
	public function testBothActionsAskTheAdministratorRoleOnAWaitingOwnContract(array $action, string $endpoint): void {
		$this->assertSame('administrator', $action['clientRole']);
		$this->assertSame('clientId', $action['scopeClaim']);
		$this->assertSame('contract', $action['rowField']);
		$this->assertSame(['field' => 'signatureStatus', 'in' => ['awaiting']], $action['rowWhen']);
		$this->assertSame('/index.php/apps/pipelinq/api/portal/contracts/' . $endpoint, $action['endpoint']);
		$this->assertArrayNotHasKey('attachTo', $action, 'offered through the collection\'s rowActions');
		$this->assertContains($action['id'], PortalContractSigning::rowActionIds());
		$this->assertContains('contract', $action['fields']);
	}

	public function testSigningAsksTheConfirmationAndTheName(): void {
		$action = PortalContractSigning::signAction();

		$this->assertSame('signContract', $action['id']);
		$this->assertSame(['confirmed', 'signedName'], $action['requiredFields']);
		$this->assertSame('Ik heb dit document gelezen en ik onderteken het', $action['fieldConfigs']['confirmed']['label']);
		$this->assertSame('tick', $action['fieldConfigs']['confirmed']['widget']);
		$this->assertSame('Onderteken', $action['submitLabel']);
	}

	public function testTheOndertekenenCardOpensTheSignForm(): void {
		$card = PortalContractSigning::detailAction();

		$this->assertSame('signContract', $card['action']);
		$this->assertSame('Ondertekenen', $card['label']);
		$this->assertSame('Onderteken', $card['buttonTemplate']);
		$this->assertStringNotContainsString('{', $card['textTemplate'], 'portaliq drops a card line with places');
		$this->assertSame(['action' => 'refuseContract', 'label' => 'Liever niet tekenen?', 'button' => 'Weiger met deze reden'], $card['secondary']);
	}

	public function testRefusingAsksAReason(): void {
		$action = PortalContractSigning::refuseAction();

		$this->assertSame('refuseContract', $action['id']);
		$this->assertSame(['refusalReason'], $action['requiredFields']);
		$this->assertSame('Weiger met deze reden', $action['submitLabel']);
	}
}
