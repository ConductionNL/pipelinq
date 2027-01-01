<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Portal;

use OCA\Pipelinq\Portal\PortalContractSigning;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The sign and refuse actions are offered only on a waiting contract, only to a client administrator.
 *
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
#[CoversClass(\OCA\Pipelinq\Portal\PortalContractSigning::class)]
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
	 * @param array<string, mixed> $action
	 */
	#[DataProvider('actions')]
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
		$this->assertStringContainsString('{clientName}', $card['textTemplate'], 'the line names the organisation the customer signs for');
		$this->assertSame(['action' => 'refuseContract', 'label' => 'Liever niet tekenen?', 'button' => 'Weiger met deze reden'], $card['secondary']);
	}

	public function testRefusingAsksAReason(): void {
		$action = PortalContractSigning::refuseAction();

		$this->assertSame('refuseContract', $action['id']);
		$this->assertSame(['refusalReason'], $action['requiredFields']);
		$this->assertSame('Weiger met deze reden', $action['submitLabel']);
	}

	public function testTheContractKeepsItsClientNameFromTheClient(): void {
		$files = glob(__DIR__ . '/../../../lib/Settings/register.d/*sales-contract-client-name.json');
		$this->assertCount(1, $files);
		$schema = json_decode((string)file_get_contents($files[0]), true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['salesContract'];

		$this->assertSame(['mode' => 'relatedObject', 'schema' => 'client', 'field' => 'clientRef'], $schema['configuration']['x-openregister-references']['client']);
		$this->assertSame(['prop' => '@ref.client.name'], $schema['configuration']['x-openregister-calculations']['clientName']['expression']);
		$this->assertTrue($schema['configuration']['x-openregister-calculations']['clientName']['materialise']);
		$this->assertTrue($schema['properties']['clientName']['readOnly']);
	}
}
