<?php

/**
 * PortalContractSignature: a client signs or refuses only their own contract that waits for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use DateTime;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Portal\PortalContractSigning;
use OCA\Pipelinq\Service\Portal\PortalContractAnswer;
use OCA\Pipelinq\Service\Portal\PortalContractSignature;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalContractSignature::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalContractAnswer::class)]
class PortalContractSignatureTest extends TestCase {

	private const NOW = '2026-12-26T22:40:00+00:00';

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $contracts;

	/** @var ILockingProvider&MockObject */
	private ILockingProvider $locking;

	protected function setUp(): void {
		$this->contracts = $this->createMock(MainRegisterReader::class);
		$this->locking   = $this->createMock(ILockingProvider::class);
	}

	private function service(): PortalContractSignature {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(self::NOW));

		return new PortalContractSignature(contracts: $this->contracts, time: $time, locking: $this->locking);
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array<string, mixed>
	 */
	private function contract(array $overrides = []): array {
		return array_merge(
			[
				'id' => 'k1',
				'clientRef' => 'c1',
				'signatureStatus' => 'awaiting',
				'signers' => [
					['name' => 'Ruben van der Linde', 'state' => 'signed', 'signedAt' => '2026-12-20T09:00:00+00:00'],
					['name' => 'Jan de Vries', 'state' => 'waiting'],
				],
			],
			$overrides
		);
	}

	public function testSigningMarksTheWaitingSignerAndRecordsNameAndDate(): void {
		$this->contracts->method('find')->willReturnMap([['salesContract', 'k1', $this->contract()]]);
		$saved = null;
		$this->contracts->expects($this->once())->method('save')
			->willReturnCallback(function (string $schema, array $data, ?string $id) use (&$saved): array {
				$this->assertSame('salesContract', $schema);
				$this->assertSame('k1', $id);
				$saved = $data;
				return $data;
			});

		$result = $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: '  jan de vries ', confirmed: true));

		$this->assertSame(['status' => 'signed', 'id' => 'k1', 'signedAt' => self::NOW], $result);
		$this->assertSame('signed', $saved['signatureStatus']);
		$this->assertSame('jan de vries', $saved['signedName']);
		$this->assertSame(self::NOW, $saved['signedAt']);
		$this->assertSame(PortalContractSigning::CONFIRMATION, $saved['signedStatement']);
		$this->assertCount(2, $saved['signers']);
		$this->assertSame(['name' => 'Jan de Vries', 'state' => 'signed', 'signedAt' => self::NOW], $saved['signers'][1]);
		$this->assertSame('2026-12-20T09:00:00+00:00', $saved['signers'][0]['signedAt'], 'an earlier signature is kept');
	}

	public function testAnotherAdministratorCannotSignAsTheNamedSigner(): void {
		$signers = [['name' => 'Jan de Vries', 'state' => 'waiting', 'subjectRef' => 'subject-a']];
		$this->contracts->method('find')->willReturn($this->contract(['signers' => $signers]));
		$this->contracts->expects($this->never())->method('save');

		$result = $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true, subjectRef: 'subject-b'));

		$this->assertSame(['status' => 'not_signer'], $result);
	}

	public function testTheNamedSignerSignsAndKeepsTheirSubject(): void {
		$signers = [['name' => 'Jan de Vries', 'state' => 'waiting', 'subjectRef' => 'subject-a']];
		$this->contracts->method('find')->willReturn($this->contract(['signers' => $signers]));
		$saved = null;
		$this->contracts->method('save')->willReturnCallback(function (string $s, array $data) use (&$saved): array {
			$saved = $data;
			return $data;
		});

		$result = $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true, subjectRef: 'subject-a'));

		$this->assertSame('signed', $result['status']);
		$this->assertSame('subject-a', $saved['signers'][0]['subjectRef']);
		$this->assertSame('signed', $saved['signers'][0]['state']);
	}

	public function testASignerNotOnTheListIsAdded(): void {
		$this->contracts->method('find')->willReturn($this->contract(['signers' => []]));
		$saved = null;
		$this->contracts->method('save')->willReturnCallback(function (string $s, array $data) use (&$saved): array {
			$saved = $data;
			return $data;
		});

		$this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Fatima El-Amrani', confirmed: true));

		$this->assertSame([['name' => 'Fatima El-Amrani', 'state' => 'signed', 'signedAt' => self::NOW]], $saved['signers']);
	}

	public function testSigningNeedsTheConfirmation(): void {
		$this->contracts->method('find')->willReturn($this->contract());
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'incomplete'], $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: false)));
	}

	public function testSigningNeedsAName(): void {
		$this->contracts->method('find')->willReturn($this->contract());
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'incomplete'], $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: '   ', confirmed: true)));
	}

	public function testAnotherClientsContractIsNotFound(): void {
		$this->contracts->method('find')->willReturn($this->contract(['clientRef' => 'c2']));
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'not_found'], $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true)));
		$this->assertSame(['status' => 'not_found'], $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Te duur', confirmed: false)));
	}

	public function testAnEmptyClientReferenceFindsNothing(): void {
		$this->contracts->method('find')->willReturn($this->contract(['clientRef' => '']));
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'not_found'], $this->service()->sign(new PortalContractAnswer(clientRef: '', contractId: 'k1', text: 'Jan de Vries', confirmed: true)));
	}

	public function testAnEmptyContractIdIsNotLookedUp(): void {
		$this->contracts->expects($this->never())->method('find');

		$this->assertSame(['status' => 'not_found'], $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: '', text: 'Te duur', confirmed: false)));
	}

	public function testAContractThatDoesNotWaitIsNotOpen(): void {
		$this->contracts->method('find')->willReturn($this->contract(['signatureStatus' => 'signed']));
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'not_open'], $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true)));
		$this->assertSame(['status' => 'not_open'], $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Te duur', confirmed: false)));
	}

	public function testRefusingRecordsTheReasonAndTheMoment(): void {
		$this->contracts->method('find')->willReturn($this->contract());
		$saved = null;
		$this->contracts->expects($this->once())->method('save')->willReturnCallback(function (string $s, array $data) use (&$saved): array {
			$saved = $data;
			return $data;
		});

		$result = $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: ' De opzegtermijn klopt niet. ', confirmed: false));

		$this->assertSame(['status' => 'refused', 'id' => 'k1', 'refusedAt' => self::NOW], $result);
		$this->assertSame('refused', $saved['signatureStatus']);
		$this->assertSame('De opzegtermijn klopt niet.', $saved['refusalReason']);
		$this->assertSame(self::NOW, $saved['refusedAt']);
	}

	public function testRefusingNeedsAReason(): void {
		$this->contracts->method('find')->willReturn($this->contract());
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(['status' => 'incomplete'], $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: ' ', confirmed: false)));
	}

	public function testASignWhileAnotherAnswerHoldsTheLockIsNotRecorded(): void {
		$this->locking->method('acquireLock')->willThrowException(new LockedException('pipelinq/contract-signature/k1'));
		$this->contracts->expects($this->never())->method('find');
		$this->contracts->expects($this->never())->method('save');

		$result = $this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true));

		$this->assertSame(['status' => 'not_open'], $result);
	}

	public function testARefuseWhileAnotherAnswerHoldsTheLockIsNotRecorded(): void {
		$this->locking->method('acquireLock')->willThrowException(new LockedException('pipelinq/contract-signature/k1'));
		$this->contracts->expects($this->never())->method('save');

		$result = $this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Too expensive', confirmed: false));

		$this->assertSame(['status' => 'not_open'], $result);
	}

	public function testTheLockIsHeldAroundTheWriteAndReleasedAfterIt(): void {
		$events = [];
		$this->locking->method('acquireLock')->willReturnCallback(function (string $key, int $type) use (&$events): void {
			$events[] = 'lock ' . $key;
		});
		$this->locking->method('releaseLock')->willReturnCallback(function (string $key, int $type) use (&$events): void {
			$events[] = 'release ' . $key;
		});
		$this->contracts->method('find')->willReturn($this->contract());
		$this->contracts->method('save')->willReturnCallback(function (string $schema, array $data, ?string $id) use (&$events): array {
			$events[] = 'save';
			return $data;
		});

		$this->service()->sign(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'Jan de Vries', confirmed: true));

		$this->assertSame(
			['lock pipelinq/contract-signature/k1', 'save', 'release pipelinq/contract-signature/k1'],
			$events
		);
	}

	public function testTheLockIsReleasedWhenTheSaveFails(): void {
		$this->contracts->method('find')->willReturn($this->contract());
		$this->contracts->method('save')->willThrowException(new \RuntimeException('down'));
		$this->locking->expects($this->once())->method('releaseLock');

		$this->expectException(\RuntimeException::class);
		$this->service()->refuse(new PortalContractAnswer(clientRef: 'c1', contractId: 'k1', text: 'No', confirmed: false));
	}
}
