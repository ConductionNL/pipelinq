<?php

/**
 * ContractSigningOffer: a contract offered for signing waits for the client, and each named signer who has a portal account is bound to it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Handover\SemanticHandover;
use OCA\Pipelinq\Service\Portal\ContractSigningOffer;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalSubjectDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\ContractSigningOffer::class)]
class ContractSigningOfferTest extends TestCase {

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $contracts;

	/** @var PortalSubjectDirectory&MockObject */
	private PortalSubjectDirectory $subjects;

	/** @var SemanticHandover&MockObject */
	private SemanticHandover $handover;

	protected function setUp(): void {
		$this->contracts = $this->createMock(MainRegisterReader::class);
		$this->subjects  = $this->createMock(PortalSubjectDirectory::class);
		$this->handover  = $this->createMock(SemanticHandover::class);
	}

	private function offer(): ContractSigningOffer {
		return new ContractSigningOffer(contracts: $this->contracts, subjects: $this->subjects, handover: $this->handover);
	}

	public function testTheSignerWithAnAccountCarriesItsSubjectAndTheContractAwaits(): void {
		$this->subjects->method('subjectOf')->willReturnCallback(
			static fn (string $clientRef, string $name): string => ($clientRef === 'c1' && $name === 'Jan de Vries') ? 'subject-jan' : ''
		);
		$saved = null;
		$this->contracts->expects($this->once())->method('save')->willReturnCallback(
			function (string $schema, array $data, ?string $id) use (&$saved): array {
				$this->assertSame('salesContract', $schema);
				$this->assertSame('k1', $id);
				$saved = $data;
				return $data;
			}
		);

		$result = $this->offer()->offer(id: 'k1', contract: [
			'clientRef' => 'c1',
			'refusedAt' => '2026-12-01T00:00:00+00:00',
			'refusalReason' => 'too dear',
			'signers' => [
				['name' => 'Jan de Vries', 'state' => 'waiting'],
				['name' => 'No Account', 'state' => 'waiting'],
			],
		]);

		$this->assertSame(['status' => 'offered', 'id' => 'k1', 'bound' => 1], $result);
		$this->assertSame('awaiting', $saved['signatureStatus']);
		$this->assertSame('subject-jan', $saved['signers'][0]['subjectRef']);
		$this->assertArrayNotHasKey('subjectRef', $saved['signers'][1]);
		$this->assertArrayNotHasKey('refusedAt', $saved);
		$this->assertArrayNotHasKey('refusalReason', $saved);
	}

	public function testASignerAlreadyBoundOrAlreadySignedIsLeftAlone(): void {
		$this->subjects->expects($this->never())->method('subjectOf');
		$saved = null;
		$this->contracts->method('save')->willReturnCallback(
			function (string $schema, array $data) use (&$saved): array {
				$saved = $data;
				return $data;
			}
		);

		$result = $this->offer()->offer(id: 'k1', contract: [
			'clientRef' => 'c1',
			'signers' => [
				['name' => 'Bound', 'state' => 'waiting', 'subjectRef' => 'subject-x'],
				['name' => 'Done', 'state' => 'signed', 'signedAt' => '2026-12-20T09:00:00+00:00'],
			],
		]);

		$this->assertSame(0, $result['bound']);
		$this->assertSame('subject-x', $saved['signers'][0]['subjectRef']);
		$this->assertArrayNotHasKey('subjectRef', $saved['signers'][1]);
	}

	public function testASignedContractIsNotOfferedAgain(): void {
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(
			['status' => 'signed'],
			$this->offer()->offer(id: 'k1', contract: ['clientRef' => 'c1', 'signatureStatus' => 'signed'])
		);
	}

	public function testAContractWithoutAClientIsNotOffered(): void {
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'no_client'], $this->offer()->offer(id: 'k1', contract: ['signers' => []]));
	}

	public function testAContractWithoutSignersIsStillOffered(): void {
		$this->contracts->expects($this->once())->method('save')->willReturnArgument(1);

		$this->assertSame(['status' => 'offered', 'id' => 'k1', 'bound' => 0], $this->offer()->offer(id: 'k1', contract: ['clientRef' => 'c1']));
	}

	public function testAnUnknownContractIsNotFound(): void {
		$this->handover->method('loadContract')->willReturnMap([['k1', null]]);
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'not-found'], $this->offer()->offerAs(uid: 'anna', id: 'k1'));
	}

	public function testAStrangerIsForbiddenBeforeAnyStateIsRevealed(): void {
		$this->handover->method('loadContract')->willReturn(['clientRef' => 'c1', 'signatureStatus' => 'signed']);
		$this->handover->method('mayActOnContract')->willReturnMap([['mallory', $this->anything(), false]]);
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'forbidden'], $this->offer()->offerAs(uid: 'mallory', id: 'k1'));
	}

	public function testAnEmployeeWhoMayActOffersTheContract(): void {
		$this->handover->method('loadContract')->willReturn(['clientRef' => 'c1']);
		$this->handover->method('mayActOnContract')->willReturnMap([['anna', $this->anything(), true]]);
		$this->contracts->expects($this->once())->method('save')->willReturnArgument(1);

		$this->assertSame(['status' => 'offered', 'id' => 'k1', 'bound' => 0], $this->offer()->offerAs(uid: 'anna', id: 'k1'));
	}
}
