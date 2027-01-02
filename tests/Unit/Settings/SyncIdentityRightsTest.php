<?php

/**
 * The sync group may write, assign and note leads and tickets, and nothing more.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/sync-identity-rights/specs/register-access/spec.md#requirement-the-sync-group-may-write-assign-and-note-leads-and-tickets
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\Access\RegisterAccessSync;
use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/changes/sync-identity-rights/specs/register-access/spec.md#requirement-the-sync-group-may-write-assign-and-note-leads-and-tickets
 */
#[CoversNothing]
class SyncIdentityRightsTest extends TestCase {

	/**
	 * The group the sync service account is a member of.
	 */
	private const SYNC_GROUP = 'integriq-sync';

	/**
	 * The verbs the sync needs on a lead or a ticket.
	 */
	private const SYNC_VERBS = ['create', 'read', 'update', 'assign', 'noteAs'];

	/**
	 * The colleague-on-the-record rule ticket and lead grant read and update by.
	 */
	private const COLLABORATOR_RULE = ['group' => 'authenticated', 'match' => ['collaborators' => ['$contains' => '$userId']]];

	/**
	 * Every grant lead and ticket had before the sync group, per verb.
	 */
	private const BEFORE = [
		'lead'   => [
			'create' => ['public', 'sales', 'user:pipelinq-system'],
			'read'   => ['sales', 'user:pipelinq-system', self::COLLABORATOR_RULE],
			'update' => ['sales', 'user:pipelinq-system', self::COLLABORATOR_RULE],
			'delete' => ['sales', 'user:pipelinq-system'],
			'export' => ['sales', 'user:pipelinq-system'],
		],
		'ticket' => [
			'create' => ['sales', 'user:pipelinq-system', 'pipelinq-messaging-service'],
			'read'   => ['sales', 'user:pipelinq-system', self::COLLABORATOR_RULE],
			'update' => ['sales', 'user:pipelinq-system', 'pipelinq-messaging-service', self::COLLABORATOR_RULE],
			'delete' => ['sales', 'user:pipelinq-system'],
			'export' => ['sales', 'user:pipelinq-system'],
			'assign-to-me' => ['sales', 'user:pipelinq-system'],
			'convert-to-case' => ['sales', 'user:pipelinq-system'],
			'convert-to-woo-request' => ['sales', 'user:pipelinq-system'],
		],
	];

	/**
	 * The merged schemas.
	 *
	 * @var array<string, mixed>
	 */
	private array $schemas = [];

	/**
	 * Merge the shipped register the way the import does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appManager = $this->createStub(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));
		$this->schemas = (new ConfigFileLoaderService($appManager))->loadConfigurationFile()['components']['schemas'];
	}//end setUp()

	/**
	 * Lead and ticket grant the sync group create, read, update, assign and noteAs.
	 *
	 * @return void
	 */
	public function testLeadAndTicketGrantTheSyncGroupWhatTheSyncNeeds(): void {
		foreach (['lead', 'ticket'] as $slug) {
			foreach (self::SYNC_VERBS as $verb) {
				$this->assertContains(self::SYNC_GROUP, $this->schemas[$slug]['authorization'][$verb] ?? [], $slug.'.'.$verb);
			}
		}
	}//end testLeadAndTicketGrantTheSyncGroupWhatTheSyncNeeds()

	/**
	 * The sync group holds no other verb on lead or ticket, and nothing on any other schema.
	 *
	 * @return void
	 */
	public function testTheSyncGroupHoldsNothingMore(): void {
		$extra = [];
		foreach ($this->schemas as $slug => $schema) {
			foreach ((array)($schema['authorization'] ?? []) as $verb => $rules) {
				if (is_array($rules) === false || in_array(self::SYNC_GROUP, $rules, true) === false) {
					continue;
				}

				if (in_array($slug, ['lead', 'ticket'], true) === true && in_array($verb, self::SYNC_VERBS, true) === true) {
					continue;
				}

				$extra[] = $slug.'.'.$verb;
			}
		}

		$this->assertSame([], $extra);
	}//end testTheSyncGroupHoldsNothingMore()

	/**
	 * Every grant from before is still there, and assign and noteAs name nobody but the sync group.
	 *
	 * @return void
	 */
	public function testEveryoneElseKeepsWhatTheyHad(): void {
		foreach (self::BEFORE as $slug => $verbs) {
			$authorization = $this->schemas[$slug]['authorization'];
			foreach ($verbs as $verb => $rules) {
				$this->assertSame($rules, $this->withoutSyncGroup(rules: $authorization[$verb]), $slug.'.'.$verb);
			}

			$this->assertSame([self::SYNC_GROUP], $authorization['assign'], $slug.'.assign');
			$this->assertSame([self::SYNC_GROUP], $authorization['noteAs'], $slug.'.noteAs');
		}
	}//end testEveryoneElseKeepsWhatTheyHad()

	/**
	 * The CRM group sync grants its group beside the staff, so never assign or noteAs.
	 *
	 * @return void
	 */
	public function testTheCrmGroupSyncNeverGrantsAssignOrNoteAs(): void {
		foreach (['lead', 'ticket'] as $slug) {
			$granted = RegisterAccessSync::grant(authorization: $this->schemas[$slug]['authorization'], group: 'crm-team');

			$this->assertSame([self::SYNC_GROUP], $granted['assign'], $slug.'.assign');
			$this->assertSame([self::SYNC_GROUP], $granted['noteAs'], $slug.'.noteAs');
			$this->assertContains('crm-team', $granted['update'], $slug.'.update');
		}
	}//end testTheCrmGroupSyncNeverGrantsAssignOrNoteAs()

	/**
	 * The rules without the sync group.
	 *
	 * @param array<int, mixed> $rules The verb's rules.
	 *
	 * @return array<int, mixed>
	 */
	private function withoutSyncGroup(array $rules): array {
		return array_values(array_filter($rules, static fn (mixed $rule): bool => $rule !== self::SYNC_GROUP));
	}//end withoutSyncGroup()
}//end class
