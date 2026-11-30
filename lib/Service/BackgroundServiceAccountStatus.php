<?php

/**
 * Pipelinq BackgroundServiceAccountStatus.
 *
 * What the admin settings show about the background service account: whether
 * it can be used, the group it must be in, and whether it owns an addressbook.
 * A public form's contact is written to that addressbook, so an account
 * without one saves leads without their contact.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 *
 * @author    Conduction <info@conduction.nl>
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

namespace OCA\Pipelinq\Service;

/**
 * Reads and picks the background service account, with its addressbook.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class BackgroundServiceAccountStatus {
	/**
	 * Constructor.
	 *
	 * @param BackgroundServiceAccount $account      The account background work writes as.
	 * @param AccountAddressBook       $addressBooks Answers whether it owns an addressbook.
	 */
	public function __construct(
		private readonly BackgroundServiceAccount $account,
		private readonly AccountAddressBook $addressBooks,
	) {
	}//end __construct()

	/**
	 * The account in use.
	 *
	 * @return array<string, mixed> `{userId, usable, reason, group, addressBook}`.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function show(): array {
		return $this->describe(status: $this->account->status());
	}//end show()

	/**
	 * Pick the account.
	 *
	 * @param string $userId The uid.
	 *
	 * @return array<string, mixed> `{userId, usable, reason, group, addressBook}`.
	 *
	 * @throws \InvalidArgumentException When the uid names no enabled account or the group cannot be made.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function assign(string $userId): array {
		return $this->describe(status: $this->account->assign(userId: $userId));
	}//end assign()

	/**
	 * The status with the group and the addressbook: true or false for a
	 * usable account, null when that is unknown or the account cannot be used.
	 *
	 * @param array{userId: string, usable: bool, reason: string|null} $status The status.
	 *
	 * @return array<string, mixed> The described status.
	 */
	private function describe(array $status): array {
		$addressBook = null;
		if ($status['usable'] === true) {
			$addressBook = $this->addressBooks->owns(userId: $status['userId']);
		}

		return array_merge($status, ['group' => BackgroundServiceAccount::GROUP, 'addressBook' => $addressBook]);
	}//end describe()
}//end class
