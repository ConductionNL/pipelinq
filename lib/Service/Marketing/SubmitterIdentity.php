<?php

/**
 * The Nextcloud contact a form-made contact or client is saved with.
 *
 * The `contact` and `client` schemas require `contactsUid`: the Nextcloud
 * Contact is the identity and is never minted locally. A visitor who submits
 * a public form has no account and so no addressbook. The identity write then
 * runs as pipelinq's background service account, in that account's own
 * addressbook (29 Nov 2026 decision, the same account BRP records are written
 * as). A signed-in submitter keeps their own addressbook.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\Service\ContactVcardService;
use OCA\Pipelinq\Service\ServiceAccountUnavailableException;
use OCP\IUserSession;

/**
 * Saves a form-made contact or client with its Nextcloud contact.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class SubmitterIdentity {

	/**
	 * Constructor.
	 *
	 * @param ContactVcardService      $vcards      Matches or creates the Nextcloud contact.
	 * @param BackgroundServiceAccount $account     The account an anonymous submit writes as.
	 * @param IUserSession             $userSession Tells a visitor from a signed-in user.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function __construct(
		private readonly ContactVcardService $vcards,
		private readonly BackgroundServiceAccount $account,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Resolve the Nextcloud contact, then save the record with its `contactsUid`.
	 *
	 * Both steps run as the same account, so the post-save sync finds the
	 * addressbook the contact was written to. Nothing is saved when no contact
	 * could be resolved or no background service account is usable (its
	 * refusal is logged): a record without `contactsUid` would be refused anyway.
	 *
	 * @param string                                       $objectType `contact` or `client`.
	 * @param array<string, mixed>                         $payload    The record to save.
	 * @param callable(array<string, mixed>): (array|null) $save       Saves the completed record.
	 *
	 * @return array<string, mixed>|null The saved record, or null when nothing was saved.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function save(string $objectType, array $payload, callable $save): ?array {
		$write = function () use ($objectType, $payload, $save): ?array {
			$identity = $this->vcards->provisionContactFromForm(form: $payload, objectType: $objectType);
			if ($identity === null) {
				return null;
			}

			return $save(array_merge($payload, ['contactsUid' => $identity['contactsUid']]));
		};

		if ($this->userSession->getUser() !== null) {
			return $write();
		}

		try {
			return $this->account->runAs(operation: $write);
		} catch (ServiceAccountUnavailableException) {
			return null;
		}
	}//end save()
}//end class
