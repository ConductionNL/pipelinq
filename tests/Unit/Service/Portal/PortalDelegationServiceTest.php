<?php

/**
 * Unit tests for PortalDelegationService.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalAuditEvent;
use OCA\Pipelinq\Service\Portal\PortalAuditService;
use OCA\Pipelinq\Service\Portal\PortalDelegationService;
use OCA\Pipelinq\Service\Portal\PortalException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use OCP\IAppConfig;

/**
 * Tests for B2B delegation grant/revoke + scope hygiene.
 */
class PortalDelegationServiceTest extends TestCase {
	/**
	 * The fake repository.
	 *
	 * @var FakePortalObjectRepository
	 */
	private FakePortalObjectRepository $repository;

	/**
	 * The service under test.
	 *
	 * @var PortalDelegationService
	 */
	private PortalDelegationService $service;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->repository = new FakePortalObjectRepository(InstalledAppConfig::wire($this->createMock(IAppConfig::class)));
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		$time->method('getDateTime')->willReturn((new \DateTime())->setTimestamp(1000));
		$audit = $this->createMock(PortalAuditService::class);

		$this->service = new PortalDelegationService($this->repository, $audit, $time);
	}//end setUp()

	/**
	 * A grant only persists recognised scopes (unknown scopes are dropped).
	 *
	 * @return void
	 */
	public function testGrantSanitisesScopes(): void {
		$this->repository->seed('crmPortalAccount', 'granter', ['email' => 'boss@org.nl', 'tenantId' => 'tenant-a']);

		$delegation = $this->service->grant(
			['granterAccountId' => 'granter', 'tenantId' => 'tenant-a', 'granteeEmail' => 'colleague@org.nl', 'scopes' => ['view-invoices', 'evil-scope', 'submit-requests'], 'validUntil' => null]
		);

		$this->assertSame(['view-invoices', 'submit-requests'], $delegation['scopes']);
	}//end testGrantSanitisesScopes()

	/**
	 * Granting access to your own email is refused.
	 *
	 * @return void
	 */
	public function testCannotGrantToSelf(): void {
		$this->repository->seed('crmPortalAccount', 'granter', ['email' => 'boss@org.nl', 'tenantId' => 'tenant-a']);

		try {
			$this->service->grant(['granterAccountId' => 'granter', 'tenantId' => 'tenant-a', 'granteeEmail' => 'boss@org.nl', 'scopes' => ['view-invoices'], 'validUntil' => null]);
			$this->fail('Expected PortalException');
		} catch (PortalException $e) {
			$this->assertSame('cannotDelegateToSelf', $e->getErrorCode());
		}
	}//end testCannotGrantToSelf()

	/**
	 * Revoking another account's delegation is a 404 (no existence leak).
	 *
	 * @return void
	 */
	public function testCannotRevokeOthersDelegation(): void {
		$this->repository->seed('portalDelegation', 'del-1', [
			'granterAccountId' => 'someone-else',
			'tenantId' => 'tenant-a',
			'scopes' => ['view-invoices'],
		]);

		try {
			$this->service->revoke('del-1', 'attacker', 'tenant-a');
			$this->fail('Expected PortalException');
		} catch (PortalException $e) {
			$this->assertSame(Http::STATUS_NOT_FOUND, $e->getStatus());
		}
	}//end testCannotRevokeOthersDelegation()

	/**
	 * The granter can revoke their own delegation (soft delete sets revokedAt).
	 *
	 * @return void
	 */
	public function testGranterCanRevoke(): void {
		$this->repository->seed('portalDelegation', 'del-1', [
			'granterAccountId' => 'granter',
			'tenantId' => 'tenant-a',
			'scopes' => ['view-invoices'],
			'revokedAt' => null,
		]);

		$this->service->revoke('del-1', 'granter', 'tenant-a');
		$stored = $this->repository->find('portalDelegation', 'del-1');
		$this->assertNotNull($stored['revokedAt']);
	}//end testGranterCanRevoke()

	/**
	 * getActiveScopes returns only valid, unrevoked grants for the grantee.
	 *
	 * @return void
	 */
	public function testGetActiveScopesFiltersInactive(): void {
		$this->repository->seed('portalDelegation', 'active', [
			'granterAccountId' => 'g1',
			'granteeAccountId' => 'grantee',
			'tenantId' => 'tenant-a',
			'scopes' => ['view-invoices'],
			'revokedAt' => null,
		]);
		$this->repository->seed('portalDelegation', 'revoked', [
			'granterAccountId' => 'g2',
			'granteeAccountId' => 'grantee',
			'tenantId' => 'tenant-a',
			'scopes' => ['view-contracts'],
			'revokedAt' => '2020-01-01T00:00:00+00:00',
		]);

		$active = $this->service->getActiveScopes('grantee');
		$this->assertCount(1, $active);
		$this->assertSame('g1', $active[0]['grantorAccountId']);
	}//end testGetActiveScopesFiltersInactive()

	/**
	 * A grant stores the normalised email, the grantee's account in the same
	 * tenant only, the sanitised scopes and the moment, and audits it; a grant
	 * to the granter's own email (any case or spacing) is refused before any
	 * write or audit.
	 *
	 * @return void
	 */
	public function testGrantRecordsAndAuditsAndRefusesSelfInAnyCase(): void {
		$audits = [];
		$audit = $this->createMock(PortalAuditService::class);
		$audit->method('log')->willReturnCallback(
			static function (PortalAuditEvent $event) use (&$audits): void {
				$audits[] = [$event->accountId, $event->tenantId, $event->eventType, $event->outcome, $event->details];
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn((new \DateTime())->setTimestamp(1000));
		$service = new PortalDelegationService($this->repository, $audit, $time);
		$this->repository->seed('crmPortalAccount', 'granter', ['email' => 'Boss@Org.nl', 'tenantId' => 'tenant-a']);
		$this->repository->seed('crmPortalAccount', 'colleague-a', ['email' => 'colleague@org.nl', 'tenantId' => 'tenant-a']);
		$this->repository->seed('crmPortalAccount', 'colleague-b', ['email' => 'other@org.nl', 'tenantId' => 'tenant-b']);

		$delegation = $service->grant(['granterAccountId' => 'granter', 'tenantId' => 'tenant-a', 'granteeEmail' => '  Colleague@ORG.nl ', 'scopes' => ['view-invoices'], 'validUntil' => '2027-01-01T00:00:00+00:00']);
		$this->assertSame('colleague-a', $delegation['granteeAccountId']);
		$this->assertSame('colleague@org.nl', $delegation['granteeEmail']);
		$this->assertSame(['view-invoices'], $delegation['scopes']);
		$this->assertSame((new \DateTime())->setTimestamp(1000)->format(DATE_ATOM), $delegation['validFrom']);
		$this->assertSame('2027-01-01T00:00:00+00:00', $delegation['validUntil']);
		$this->assertNull($delegation['revokedAt']);
		$this->assertSame(
			[['granter', 'tenant-a', 'delegation-grant', 'success', ['targetObjectType' => 'portalDelegation', 'targetObjectId' => $this->repository->idOf(object: $delegation), 'granteeEmail' => 'colleague@org.nl', 'scopes' => ['view-invoices']]]],
			$audits
		);

		$this->assertNull($service->grant(['granterAccountId' => 'granter', 'tenantId' => 'tenant-a', 'granteeEmail' => 'other@org.nl', 'scopes' => [], 'validUntil' => null])['granteeAccountId']);

		$audits = [];
		try {
			$service->grant(['granterAccountId' => 'granter', 'tenantId' => 'tenant-a', 'granteeEmail' => ' BOSS@org.NL', 'scopes' => ['view-invoices'], 'validUntil' => null]);
			$this->fail('Expected PortalException');
		} catch (PortalException $e) {
			$this->assertSame('cannotDelegateToSelf', $e->getErrorCode());
		}

		$this->assertSame([], $audits);
	}//end testGrantRecordsAndAuditsAndRefusesSelfInAnyCase()

	/**
	 * A grant whose window has not opened yet, or has already closed, gives
	 * no scopes; a grant whose stored scopes are not a list is active but
	 * carries no scopes.
	 *
	 * @return void
	 */
	public function testGetActiveScopesRespectsTheValidityWindow(): void {
		$this->repository->seed('portalDelegation', 'future', [
			'granterAccountId' => 'g-future',
			'granteeAccountId' => 'grantee',
			'scopes' => ['view-invoices'],
			'validFrom' => '2030-01-01T00:00:00+00:00',
		]);
		$this->repository->seed('portalDelegation', 'expired', [
			'granterAccountId' => 'g-expired',
			'granteeAccountId' => 'grantee',
			'scopes' => ['view-invoices'],
			'validUntil' => '1970-01-01T00:00:00+00:00',
		]);
		$this->repository->seed('portalDelegation', 'open', [
			'granterAccountId' => 'g-open',
			'granteeAccountId' => 'grantee',
			'scopes' => 'view-invoices',
			'validFrom' => '1970-01-01T00:00:00+00:00',
			'validUntil' => '2030-01-01T00:00:00+00:00',
		]);

		$this->assertSame(
			[['grantorAccountId' => 'g-open', 'scopes' => []]],
			$this->service->getActiveScopes('grantee')
		);
	}//end testGetActiveScopesRespectsTheValidityWindow()

	/**
	 * listGrantedBy answers only the granter's own delegations.
	 *
	 * @return void
	 */
	public function testListGrantedByAnswersOnlyOwnGrants(): void {
		$this->repository->seed('portalDelegation', 'mine', ['granterAccountId' => 'granter', 'scopes' => []]);
		$this->repository->seed('portalDelegation', 'theirs', ['granterAccountId' => 'someone-else', 'scopes' => []]);

		$granted = $this->service->listGrantedBy('granter');
		$this->assertCount(1, $granted);
		$this->assertSame('granter', $granted[0]['granterAccountId']);
	}//end testListGrantedByAnswersOnlyOwnGrants()
}//end class
