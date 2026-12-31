<?php

/**
 * Scenario test for the contacts-sync deletion rule: Pipelinq never deletes a
 * Nextcloud contact.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/contacts-sync/spec.md#requirement-contact-deletion-handling-v1
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * The services that reach Nextcloud Contacts have no code path that deletes a card.
 */
class ContactsSyncDeletionScenarioTest extends TestCase {

	/**
	 * The services that talk to Nextcloud Contacts never call the addressbook's delete,
	 * so deleting a client leaves its card in the user's addressbook.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contacts-sync/spec.md#scenario-deleting-a-pipelinq-client-does-not-delete-the-nextcloud-contact
	 */
	public function testNoContactsServiceDeletesACard(): void {
		$root  = dirname(path: __DIR__, levels: 3);
		$files = array_merge(glob($root.'/lib/Service/Contact*.php'), [$root.'/lib/Service/ClientContactCardSync.php']);
		$this->assertGreaterThan(expected: 5, actual: count($files));

		$deleting = [];
		foreach ($files as $file) {
			$code = (string) file_get_contents($file);
			if (preg_match('/->delete\s*\(|->deleteCard\s*\(|->deleteContact\s*\(/', $code) === 1) {
				$deleting[] = basename($file);
			}
		}

		$this->assertSame(expected: [], actual: $deleting, message: 'A contacts service deletes a Nextcloud card');
	}//end testNoContactsServiceDeletesACard()
}//end class
