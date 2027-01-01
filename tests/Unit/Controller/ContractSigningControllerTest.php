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

	/** @var CrmPrivilegeCheck&MockObject */
	private CrmPrivilegeCheck $privilege;

	protected function setUp(): void {
		$this->offer     = $this->createMock(ContractSigningOffer::class);
		$this->privilege = $this->createMock(CrmPrivilegeCheck::class);
	}

	private function controller(): ContractSigningController {
		return new ContractSigningController(
			request: $this->createMock(IRequest::class),
			offer: $this->offer,
			privilege: $this->privilege,
		);
	}

	public function testNoSessionUserIsRefused(): void {
		$this->privilege->method('actingUserId')->willReturn('');
		$this->offer->expects($this->never())->method('offerAs');

		$this->assertSame(401, $this->controller()->offerSignature(id: 'k1')->getStatus());
	}

	/**
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function outcomes(): array {
		return [
			'offered'   => ['offered', 200],
			'not found' => ['not-found', 404],
			'forbidden' => ['forbidden', 403],
			'signed'    => ['signed', 409],
			'no client' => ['no_client', 422],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('outcomes')]
	public function testTheOfferOutcomeIsTheStatus(string $outcome, int $status): void {
		$this->privilege->method('actingUserId')->willReturn('anna');
		$this->offer->expects($this->once())->method('offerAs')->with('anna', 'k1')->willReturn(['status' => $outcome]);

		$response = $this->controller()->offerSignature(id: 'k1');

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['status' => $outcome], $response->getData());
	}
}
