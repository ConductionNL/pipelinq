<?php

/**
 * Unit tests for the deceased-contact refusal in ComplianceService::permitsSend.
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
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ComplianceService;
use OCA\Pipelinq\Service\Consent\DeceasedContactCheck;
use OCA\Pipelinq\Service\IntegriqMarketingConsent;
use OCA\Pipelinq\Service\Marketing\SegmentSignalService;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCA\Pipelinq\Service\SegmentService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * No automated send reaches a contact the BRP reported deceased.
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
 */
class ComplianceDeceasedGateTest extends TestCase {
	/**
	 * The gate with the given deceased answer.
	 *
	 * @param bool                     $deceased Whether the contact is deceased.
	 * @param IntegriqMarketingConsent $integriq The integriq consent mock.
	 *
	 * @return ComplianceService
	 */
	private function gate(bool $deceased, IntegriqMarketingConsent $integriq): ComplianceService {
		$appConfig = $this->createMock(IAppConfig::class);
		$check = $this->createMock(DeceasedContactCheck::class);
		$check->method('isDeceased')->with('c-1')->willReturn($deceased);

		return new ComplianceService(
			$this->createMock(ContainerInterface::class),
			$appConfig,
			$this->createMock(SegmentService::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(SegmentSignalService::class),
			$integriq,
			new RegisterResolverService($appConfig),
			$check
		);
	}//end gate()

	/**
	 * A deceased contact is refused for promotional and service sends alike, before consent is asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-008-03
	 */
	public function testDeceasedContactIsRefusedForEveryIntent(): void {
		$integriq = $this->createMock(IntegriqMarketingConsent::class);
		$integriq->expects(self::never())->method('isActive');
		$gate = $this->gate(deceased: true, integriq: $integriq);

		foreach ([ComplianceService::INTENT_PROMOTIONAL, ComplianceService::INTENT_SERVICE] as $intent) {
			self::assertSame(
				['allowed' => false, 'reason' => ComplianceService::REASON_DECEASED],
				$gate->permitsSend('c-1', 'email', $intent)
			);
		}
	}//end testDeceasedContactIsRefusedForEveryIntent()

	/**
	 * A living contact goes on to the consent question.
	 *
	 * @return void
	 */
	public function testLivingContactGoesOnToConsent(): void {
		$integriq = $this->createMock(IntegriqMarketingConsent::class);
		$integriq->expects(self::once())->method('isActive')->willReturn(true);
		$integriq->method('categoryFor')->willReturn(['marketing', true]);
		$integriq->method('decide')->willReturn(['send' => false]);

		self::assertSame(
			['allowed' => false, 'reason' => ComplianceService::REASON_NO_CONSENT],
			$this->gate(deceased: false, integriq: $integriq)->permitsSend('c-1', 'email')
		);
	}//end testLivingContactGoesOnToConsent()
}//end class
