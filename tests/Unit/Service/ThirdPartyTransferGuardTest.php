<?php

/**
 * Unit tests for ThirdPartyTransferGuard.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\BsnAuditServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\OptOutServiceInterface;
use OCA\Pipelinq\Service\BsnAudit\LookupAudit;
use OCA\Pipelinq\Service\ThirdPartyTransferGuard;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A contact whose linked BRP person is shielded from commercial third parties is
 * refused for every external sink, and the refusal is audited.
 *
 * @covers \OCA\Pipelinq\Service\ThirdPartyTransferGuard
 * @uses   \OCA\Pipelinq\Service\BsnAudit\LookupAudit
 * @uses   \OCA\Pipelinq\Service\BsnAudit\LookupReason
 * @uses   \OCA\Pipelinq\Service\BsnAudit\LookupResult
 * @uses   \OCA\Pipelinq\Service\BsnAudit\LookupSubject
 * @uses   \OCA\Pipelinq\Service\RegisterResolverService
 * @uses   \OCA\Pipelinq\Util\SerialisedToArray
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-006-03
 */
class ThirdPartyTransferGuardTest extends TestCase {

	/** @var ObjectServiceInterface&MockObject */
	private ObjectServiceInterface $objectService;

	/** @var OptOutServiceInterface&MockObject */
	private OptOutServiceInterface $optOut;

	/** @var BsnAuditServiceInterface&MockObject */
	private BsnAuditServiceInterface $audit;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var list<LookupAudit> */
	private array $audits = [];

	/**
	 * Wire the mocks: contact `c-1` is linked to the person with hash `h-1`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($config['filters']['gekoppeldContact'] ?? '') === 'c-1' ? [['bsnHash' => 'h-1']] : []
		);
		$this->optOut = $this->createMock(OptOutServiceInterface::class);
		$this->audit = $this->createMock(BsnAuditServiceInterface::class);
		$this->audit->method('recordLookup')->willReturnCallback(
			function (string $actor, LookupAudit $lookup): string {
				$this->audits[] = $lookup;
				return 'audit-1';
			}
		);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The guard under test.
	 *
	 * @return ThirdPartyTransferGuard
	 */
	private function guard(): ThirdPartyTransferGuard {
		$config = ['register' => 'pipelinq', 'brpPersoon_schema' => 'brpPersoon'];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $config[$key] ?? $default
		);

		return new ThirdPartyTransferGuard($appConfig, $this->logger, $this->objectService, $this->optOut, $this->audit);
	}//end guard()

	/**
	 * A limited contact is refused for a CRM export and the attempt is audited.
	 *
	 * @return void
	 */
	public function testALimitedContactIsRefusedAndTheAttemptIsAudited(): void {
		$this->optOut->method('restrictionsForHash')->with('h-1')->willReturn(['commerciele-derden']);
		$this->logger->expects(self::once())->method('warning')->with(
			'Doorgifte aan derden niet toegestaan voor dit Contact (BRP-geheimhouding)',
			['contactId' => 'c-1', 'sink' => 'crm-sync']
		);

		self::assertFalse($this->guard()->mayTransfer(['id' => 'c-1'], ThirdPartyTransferGuard::SINK_CRM));

		self::assertCount(1, $this->audits);
		self::assertSame('h-1', $this->audits[0]->subject->bsnHash);
		self::assertSame('third-party-transfer-refused', $this->audits[0]->result->action);
		self::assertSame('refused-third-party', $this->audits[0]->result->outcome);
		self::assertSame('Doorgifte aan derden: crm-sync', $this->audits[0]->reason->verzoekreden);
	}//end testALimitedContactIsRefusedAndTheAttemptIsAudited()

	/**
	 * A contact whose flag restricts something else, or who has no linked person, passes unaudited.
	 *
	 * @return void
	 */
	public function testAnUnlimitedContactPasses(): void {
		$this->optOut->method('restrictionsForHash')->willReturn(['kerkgenootschappen']);

		self::assertTrue($this->guard()->mayTransfer(['@self' => ['id' => 'c-1']], ThirdPartyTransferGuard::SINK_OUTBOX));
		self::assertTrue($this->guard()->mayTransfer(['id' => 'c-2'], ThirdPartyTransferGuard::SINK_OUTBOX));
		self::assertTrue($this->guard()->mayTransfer([], ThirdPartyTransferGuard::SINK_OUTBOX));
		self::assertSame([], $this->audits);
	}//end testAnUnlimitedContactPasses()

	/**
	 * A sink flagged as the municipality's own system is exempt and reads nothing.
	 *
	 * @return void
	 */
	public function testTheMunicipalitysOwnSystemIsExempt(): void {
		$this->optOut->expects(self::never())->method('restrictionsForHash');

		self::assertTrue($this->guard()->mayTransfer(['id' => 'c-1'], ThirdPartyTransferGuard::SINK_BI_EXPORT, ownSystem: true));
		self::assertSame([], $this->audits);
	}//end testTheMunicipalitysOwnSystemIsExempt()

	/**
	 * When the flags cannot be read the contact is refused and audited, never passed on unchecked.
	 *
	 * @return void
	 */
	public function testAFailedCheckRefuses(): void {
		$this->optOut->method('restrictionsForHash')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects(self::once())->method('error');

		self::assertFalse($this->guard()->mayTransfer(['id' => 'c-1'], ThirdPartyTransferGuard::SINK_CRM));
		self::assertSame('unresolved', $this->audits[0]->subject->bsnHash);
	}//end testAFailedCheckRefuses()

	/**
	 * A batch keeps the allowed contacts in order and drops the limited ones.
	 *
	 * @return void
	 */
	public function testTransferableDropsTheLimitedContacts(): void {
		$this->optOut->method('restrictionsForHash')->willReturn(['commerciele-derden']);

		$kept = $this->guard()->transferable([['id' => 'c-0'], ['id' => 'c-1'], ['id' => 'c-2']], ThirdPartyTransferGuard::SINK_BI_EXPORT);

		self::assertSame([['id' => 'c-0'], ['id' => 'c-2']], $kept);
		self::assertCount(1, $this->audits);
	}//end testTransferableDropsTheLimitedContacts()
}//end class
