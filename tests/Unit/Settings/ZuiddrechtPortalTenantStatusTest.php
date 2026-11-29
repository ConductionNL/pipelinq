<?php

/**
 * The Zuiddrecht set seeds two live portals and one draft.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Board PqBeheerPortaal lists three portals, two with a Live pill and one
 * with a Concept pill; every seeded status is one the schema allows.
 *
 * @spec openspec/changes/archive/2026-11-29-portal-tenants-on-one-admin-tab/tasks.md#t5
 */
class ZuiddrechtPortalTenantStatusTest extends TestCase {
	/**
	 * Two portals are live, one is a draft, and each status is in the schema's enum.
	 *
	 * @return void
	 */
	public function testTheSetSeedsTwoLivePortalsAndOneDraft(): void {
		$root     = __DIR__ . '/../../../lib/Settings';
		$fragment = json_decode(
			(string)file_get_contents($root . '/example-sets/zuiddrecht.d/64-admin-integrations.json'),
			true
		);
		$schema   = json_decode(
			(string)file_get_contents($root . '/register.d/99-zzzzz-portal-tenant-status.json'),
			true
		);
		$allowed  = $schema['components']['schemas']['portalTenantConfig']['properties']['status']['enum'];

		$statuses = [];
		foreach ($fragment['objects'] as $object) {
			if ($object['schema'] !== 'portalTenantConfig') {
				continue;
			}

			$statuses[$object['data']['tenantId']] = $object['data']['status'] ?? null;
		}

		self::assertSame(
			expected: ['default' => 'live', 'westervliet' => 'live', 'oosterhaven' => 'draft'],
			actual: $statuses
		);
		foreach ($statuses as $status) {
			self::assertContains(needle: $status, haystack: $allowed);
		}
	}//end testTheSetSeedsTwoLivePortalsAndOneDraft()

	/**
	 * The portal tenants, accounts and audit events land in the register the
	 * portal reads (found live: in the main register the Customer portal tab
	 * listed no portal), and the set names the portal service account the
	 * board shows chosen, in the group the portal's records allow.
	 *
	 * @return void
	 */
	public function testThePortalRecordsLandWhereThePortalReadsThem(): void {
		$root     = __DIR__ . '/../../../lib/Settings';
		$fragment = json_decode(
			(string)file_get_contents($root . '/example-sets/zuiddrecht.d/64-admin-integrations.json'),
			true
		);

		$registers = [];
		foreach ($fragment['objects'] as $object) {
			if (in_array($object['schema'], ['portalTenantConfig', 'crmPortalAccount', 'portalAuditEvent'], true) === true) {
				$registers[$object['key']] = $object['register'];
			}
		}

		self::assertCount(expectedCount: 10, haystack: $registers);
		self::assertSame(expected: ['pipelinq-portal'], actual: array_values(array_unique($registers)));

		$accounts = array_column($fragment['serviceAccounts'], null, 'uid');
		self::assertSame(expected: ['pipelinq-portal-service'], actual: $accounts['pipelinq-portal']['groups'] ?? null);
		$config = array_column($fragment['appConfig'], 'value', 'key');
		self::assertSame(expected: 'pipelinq-portal', actual: $config['portal_service_account'] ?? null);
	}//end testThePortalRecordsLandWhereThePortalReadsThem()
}//end class
