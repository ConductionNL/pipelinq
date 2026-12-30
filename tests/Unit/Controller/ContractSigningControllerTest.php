<?php

/**
 * ContractSigningController: an employee offers a contract they may act on; a stranger learns nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\ContractSigningController;
use OCA\Pipelinq\Lifecycle\CrmPrivilegeCheck;
use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCA\Pipelinq\Service\Portal\ContractSigningOffer;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
#[CoversClass(\OCA\Pipelinq\Controller\ContractSigningController::class)]
class ContractSigningControllerTest extends TestCase {

	/** @var ContractSigningOffer&MockObject */
	private ContractSigningOffer $offer;

	/** @var SemanticHandover&MockObject */
	private SemanticHandover $handover;

	/** @var CrmPrivilegeCheck&MockObject */
	private CrmPrivilegeCheck $privilege;

	protected function setUp(): void {
		$this->offer     = $this->createMock(ContractSigningOffer::class);
		$this->handover  = $this->createMock(SemanticHandover::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
	}

	private function controller(): ContractSigningController {
		return new ContractSigningController(
			request: $this->createMock(IRequest::class),
			offer: $this->offer,
			handover: $this->handover,
			privilege: $this->privilege,
		);
	}

	public function testNoSessionUserIsRefused(): void {
		$this->privilege->method('actingUserId')->willReturn('');
		$this->offer->expects($this->never())->method('offer');

		$this->assertSame(401, $this->controller()->offerSignature(id: 'k1')->getStatus());
	}

	public function testAnUnknownContractIsNotFound(): void {
		$this->privilege->method('actingUserId')->willReturn('anna');
		$this->handover->method('loadContract')->with('k1')->willReturn(null);

		$this->assertSame(404, $this->controller()->offerSignature(id: 'k1')->getStatus());
	}

	public function testAStrangerIsForbiddenBeforeAnyStateIsRevealed(): void {
		$this->privilege->method('actingUserId')->willReturn('mallory');
		$this->handover->method('loadContract')->willReturn(['clientRef' => 'c1', 'signatureStatus' => 'signed']);
		$this->handover->method('mayActOnContract')->with('mallory', $this->anything())->willReturn(false);
		$this->offer->expects($this->never())->method('offer');

		$this->assertSame(403, $this->controller()->offerSignature(id: 'k1')->getStatus());
	}

	/**
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function outcomes(): array {
		return [
			'offered'   => ['offered', 200],
			'signed'    => ['signed', 409],
			'no client' => ['no_client', 422],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('outcomes')]
	public function testTheOfferOutcomeIsTheStatus(string $outcome, int $status): void {
		$contract = ['clientRef' => 'c1'];
		$this->privilege->method('actingUserId')->willReturn('anna');
		$this->handover->method('loadContract')->willReturn($contract);
		$this->handover->method('mayActOnContract')->willReturn(true);
		$this->offer->expects($this->once())->method('offer')->with('k1', $contract)->willReturn(['status' => $outcome]);

		$response = $this->controller()->offerSignature(id: 'k1');

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['status' => $outcome], $response->getData());
	}
}
