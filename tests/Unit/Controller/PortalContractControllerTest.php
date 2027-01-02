<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use DateTime;
use OCA\Pipelinq\Controller\PortalContractController;
use OCA\Pipelinq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Pipelinq\Service\Portal\MainRegisterReader;
use OCA\Pipelinq\Service\Portal\PortalContractSignature;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Lock\ILockingProvider;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The portal endpoints that sign or refuse a contract: the client comes only from the assertion.
 *
 *
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-client-administrator-signs-or-refuses-their-own-contract-in-the-portal
 */
#[CoversClass(\OCA\Pipelinq\Controller\PortalContractController::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalContractSignature::class)]
#[UsesClass(\OCA\Pipelinq\Controller\Support\EndpointAssertionGate::class)]
#[UsesClass(\OCA\Pipelinq\Service\Portal\PortalContractAnswer::class)]
#[UsesTrait(\OCA\Pipelinq\Controller\Support\TrimmedRequestText::class)]
#[UsesTrait(\OCA\Pipelinq\Controller\Support\RejectedTokenCount::class)]
class PortalContractControllerTest extends TestCase {

	/** @var PortalAssertionVerifierInterface&MockObject */
	private PortalAssertionVerifierInterface $verifier;

	/** @var MainRegisterReader&MockObject */
	private MainRegisterReader $contracts;

	/** @var IThrottler&MockObject */
	private IThrottler $throttler;

	/** @var array<string, mixed> */
	private array $params = [];

	protected function setUp(): void {
		$this->verifier  = $this->createMock(PortalAssertionVerifierInterface::class);
		$this->contracts = $this->createMock(MainRegisterReader::class);
		$this->throttler = $this->createMock(IThrottler::class);
	}

	private function controller(): PortalContractController {
		$request = $this->createStub(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === PortalAssertionVerifierInterface::HEADER ? 'jwt-token' : '')
		);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-26T22:40:00+00:00'));

		return new PortalContractController(
			$request,
			$this->verifier,
			new PortalContractSignature(contracts: $this->contracts, time: $time, locking: $this->createMock(ILockingProvider::class)),
			$this->throttler,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function client(): void {
		$this->verifier->method('verify')->willReturnCallback(
			static fn (string $token): ?array => $token === 'jwt-token'
				? ['audience' => 'client', 'clientId' => 'c1', 'clientRole' => 'administrator', 'sub' => 'subject-b']
				: null
		);
	}

	private function waiting(string $clientRef = 'c1'): void {
		$this->contracts->method('find')->willReturnCallback(
			static fn (string $schema, string $id): ?array => ($schema === 'salesContract' && $id === 'k1')
				? ['id' => 'k1', 'clientRef' => $clientRef, 'signatureStatus' => 'awaiting', 'signers' => []]
				: null
		);
	}

	public function testAnInvalidAssertionIsUnauthorisedAndNothingIsRead(): void {
		$this->verifier->method('verify')->willReturn(null);
		$this->contracts->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->sign()->getStatus());
	}

	public function testAValidAssertionWithoutTheAdministratorRoleIsForbiddenAndNothingIsRecorded(): void {
		foreach ([['audience' => 'client', 'clientId' => 'c1'], ['audience' => 'client', 'clientId' => 'c1', 'clientRole' => 'member']] as $claims) {
			$verifier = $this->createStub(PortalAssertionVerifierInterface::class);
			$verifier->method('verify')->willReturn($claims);
			$this->verifier = $verifier;
			$this->contracts = $this->createMock(MainRegisterReader::class);
			$this->contracts->expects($this->never())->method('find');
			$this->contracts->expects($this->never())->method('save');
			$this->params = ['contract' => 'k1', 'confirmed' => 'true', 'signedName' => 'Jan', 'refusalReason' => 'No'];

			$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->sign()->getStatus());
			$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->refuse()->getStatus());
		}
	}

	public function testAnAdministratorTypingAnotherSignersNameIs403(): void {
		$this->client();
		$this->contracts->method('find')->willReturn(
			['id' => 'k1', 'clientRef' => 'c1', 'signatureStatus' => 'awaiting', 'signers' => [['name' => 'Jan', 'state' => 'waiting', 'subjectRef' => 'subject-a']]]
		);
		$this->contracts->expects($this->never())->method('save');
		$this->params = ['contract' => 'k1', 'confirmed' => 'true', 'signedName' => 'Jan'];

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->sign()->getStatus());
	}

	public function testAnotherAudienceIsForbidden(): void {
		$this->verifier->method('verify')->willReturn(['audience' => 'employee', 'clientId' => 'c1']);
		$this->contracts->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->refuse()->getStatus());
	}

	public function testSigningWithTheConfirmationAndANameIsOk(): void {
		$this->client();
		$this->waiting();
		$this->params = ['contract' => ' k1 ', 'confirmed' => 'true', 'signedName' => ' Jan de Vries '];
		$this->contracts->expects($this->once())->method('save')->with(
			'salesContract',
			$this->callback(static fn (array $d): bool => $d['signedName'] === 'Jan de Vries' && $d['signatureStatus'] === 'signed'),
			'k1'
		);

		$response = $this->controller()->sign();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'signed', 'id' => 'k1', 'signedAt' => '2026-12-26T22:40:00+00:00'], $response->getData());
	}

	public function testTheClientInTheBodyIsIgnored(): void {
		$this->client();
		$this->waiting(clientRef: 'c2');
		$this->params = ['contract' => 'k1', 'confirmed' => true, 'signedName' => 'Jan', 'clientId' => 'c2', 'clientRef' => 'c2'];
		$this->contracts->expects($this->never())->method('save');
		$this->throttler->expects($this->once())->method('registerAttempt')->with('pipelinq_portal_contract', '10.0.0.1');

		$response = $this->controller()->sign();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'not_found'], $response->getData());
	}

	public function testSigningWithoutTheConfirmationIs422(): void {
		$this->client();
		$this->waiting();
		$this->params = ['contract' => 'k1', 'confirmed' => 'yes', 'signedName' => 'Jan de Vries'];
		$this->contracts->expects($this->never())->method('save');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $this->controller()->sign()->getStatus());
	}

	public function testRefusingASignedContractIs409(): void {
		$this->client();
		$this->contracts->method('find')->willReturn(['id' => 'k1', 'clientRef' => 'c1', 'signatureStatus' => 'signed']);
		$this->params = ['contract' => 'k1', 'refusalReason' => 'Te duur'];

		$this->assertSame(Http::STATUS_CONFLICT, $this->controller()->refuse()->getStatus());
	}

	public function testRefusingWithAReasonIsOk(): void {
		$this->client();
		$this->waiting();
		$this->params = ['contract' => 'k1', 'refusalReason' => 'De opzegtermijn klopt niet.'];
		$this->contracts->expects($this->once())->method('save');

		$response = $this->controller()->refuse();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('refused', $response->getData()['status']);
	}

	public function testAStoreFailureIs503(): void {
		$this->client();
		$this->waiting();
		$this->params = ['contract' => 'k1', 'refusalReason' => 'Te duur'];
		$this->contracts->method('save')->willThrowException(new \RuntimeException('db down'));

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $this->controller()->refuse()->getStatus());
	}
}
