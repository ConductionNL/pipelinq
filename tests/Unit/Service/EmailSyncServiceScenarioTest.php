<?php

/**
 * Scenario tests for contact communications and sync in contactmomenten.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contactmomenten/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\EmailLinkTarget;
use OCA\Pipelinq\Service\EmailSyncService;
use OCA\Pipelinq\Service\SyncedEmail;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs the documented email sync operations against an in-memory user config, so each
 * result is read from what is stored for the user at call time.
 */
#[CoversClass(EmailSyncService::class)]
#[UsesClass(\OCA\Pipelinq\Service\EmailLinkTarget::class)]
#[UsesClass(\OCA\Pipelinq\Service\SyncedEmail::class)]
class EmailSyncServiceScenarioTest extends TestCase {

	/**
	 * Stored user values: [userId][app][key] => value.
	 *
	 * @var array<string, array<string, array<string, string>>>
	 */
	private array $values = [];

	/**
	 * The service under test, wired to the in-memory config.
	 *
	 * @var EmailSyncService
	 */
	private EmailSyncService $service;

	/**
	 * Wire an IConfig whose user values live in $values.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $userId, string $appName, string $key, mixed $default = ''): string => $this->values[$userId][$appName][$key] ?? (string)$default
		);
		$config->method('setUserValue')->willReturnCallback(
			function (string $userId, string $appName, string $key, mixed $value): void {
				$this->values[$userId][$appName][$key] = (string)$value;
			}
		);

		$this->service = new EmailSyncService($config);
	}//end setUp()

	/**
	 * The documented operations give the domain, the accounts, the last sync and the link record.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#scenario-documented-operations-are-available-for-contact-communications-and-sync
	 *
	 * @return void
	 */
	public function testTheDocumentedOperationsRunForAUser(): void {
		$this->assertSame('gemeente.nl', $this->service->extractDomain(' jan@Gemeente.NL '));

		$this->service->setSyncAccounts('alice', [3, 7]);
		$this->assertSame([3, 7], $this->service->getSyncAccounts('alice'));

		$this->service->updateLastSyncTime('alice');
		$last = $this->service->getLastSyncTime('alice');
		$this->assertNotNull($last);
		$this->assertNotFalse(\DateTime::createFromFormat(\DateTime::ATOM, $last));

		$link = $this->service->buildEmailLinkData(
			new SyncedEmail('<m1@x>', 'Offerte', 'jan@gemeente.nl', ['sales@acme.nl'], '2026-12-31T10:00:00+00:00', 't-1'),
			new EmailLinkTarget('client', 'c-9', 'inbound', 'imap')
		);
		$this->assertSame('<m1@x>', $link['messageId']);
		$this->assertSame('client', $link['linkedEntityType']);
		$this->assertSame('c-9', $link['linkedEntityId']);
		$this->assertSame('inbound', $link['direction']);
		$this->assertSame('imap', $link['syncSource']);
		$this->assertFalse($link['excluded']);
		$this->assertFalse($link['deleted']);
	}//end testTheDocumentedOperationsRunForAUser()

	/**
	 * What a user reads follows what is stored for that user, and only for that user.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#scenario-results-reflect-live-state-for-contact-communications-and-sync
	 *
	 * @return void
	 */
	public function testTheReadsFollowTheStoredValues(): void {
		$this->assertFalse($this->service->isSyncEnabled('alice'));

		$this->service->setSyncEnabled('alice', true);
		$this->service->setSyncAccounts('alice', [1]);
		$this->assertTrue($this->service->isSyncEnabled('alice'));
		$this->assertSame([1], $this->service->getSyncAccounts('alice'));

		$this->service->setSyncAccounts('alice', [1, 2]);
		$this->service->setSyncEnabled('alice', false);
		$this->assertSame([1, 2], $this->service->getSyncAccounts('alice'));
		$this->assertFalse($this->service->isSyncEnabled('alice'));

		$this->values['alice']['pipelinq']['email_sync_last'] = '2026-12-01T08:00:00+00:00';
		$this->assertSame('2026-12-01T08:00:00+00:00', $this->service->getLastSyncTime('alice'));

		$this->assertSame([], $this->service->getSyncAccounts('bob'), 'another user has nothing stored');
		$this->assertNull($this->service->getLastSyncTime('bob'));
	}//end testTheReadsFollowTheStoredValues()

	/**
	 * Absent or malformed input gives null or an empty result instead of an error.
	 *
	 * @spec openspec/specs/contactmomenten/spec.md#scenario-missing-input-does-not-crash-the-flow-for-contact-communications-and-sync
	 *
	 * @return void
	 */
	public function testAbsentOrMalformedInputGivesEmptyResults(): void {
		$this->assertNull($this->service->extractDomain(''));
		$this->assertNull($this->service->extractDomain('no-at-sign'));
		$this->assertNull($this->service->extractDomain('a@b@c'));

		$this->assertSame([], $this->service->getSyncAccounts(''));
		$this->values['alice']['pipelinq']['email_sync_accounts'] = '{not json';
		$this->assertSame([], $this->service->getSyncAccounts('alice'));
		$this->assertNull($this->service->getLastSyncTime('alice'));

		$link = $this->service->buildEmailLinkData(
			new SyncedEmail('<m2@x>', '', '', [], ''),
			new EmailLinkTarget('request', 'r-1', 'outbound')
		);
		$this->assertSame('outbound', $link['direction']);
		$this->assertNull($link['threadId']);
		$this->assertNull($link['syncSource']);

		$this->values['alice']['pipelinq']['email_sync_enabled'] = 'yes';
		$this->assertFalse($this->service->isSyncEnabled('alice'), 'only the stored value true enables sync');
	}//end testAbsentOrMalformedInputGivesEmptyResults()
}//end class
