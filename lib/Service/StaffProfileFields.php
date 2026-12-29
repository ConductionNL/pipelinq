<?php

/**
 * Pipelinq StaffProfileFields.
 *
 * The work line of a colleague, read from their Nextcloud profile as that
 * profile shows it to the visitor.
 *
 * @category Service
 * @package  OCA\Pipelinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * @version GIT: <git_id>
 * @link https://pipelinq.nl
 * @spec openspec/changes/screens-inloop-resource-board/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\Accounts\PropertyDoesNotExistException;
use OCP\IUser;
use OCP\Profile\IProfileManager;

/**
 * Reads a colleague's function and department from their profile.
 *
 * @spec openspec/changes/screens-inloop-resource-board/specs/appointment-booking/spec.md
 */
class StaffProfileFields {

	/**
	 * The fields shown, by the name the API gives them, and the profile property each reads.
	 */
	private const FIELDS = [
		'function'   => IAccountManager::PROPERTY_HEADLINE,
		'department' => IAccountManager::PROPERTY_ORGANISATION,
	];

	/**
	 * Constructor.
	 *
	 * @param IAccountManager $accountManager Reads a user's account.
	 * @param IProfileManager $profileManager Says which profile fields the visitor may see.
	 */
	public function __construct(
		private readonly IAccountManager $accountManager,
		private readonly IProfileManager $profileManager,
	) {
	}//end __construct()

	/**
	 * The fields the visitor may see of the target's profile; the others read as an empty string.
	 *
	 * @param IUser $target  The colleague whose profile is read.
	 * @param IUser $visitor The signed-in user.
	 *
	 * @return array<string, string> The fields by name.
	 *
	 * @spec openspec/changes/screens-inloop-resource-board/specs/appointment-booking/spec.md
	 */
	public function visibleTo(IUser $target, IUser $visitor): array {
		$account = $this->accountManager->getAccount(user: $target);
		$fields  = [];
		foreach (self::FIELDS as $field => $name) {
			$fields[$field] = '';
			if ($this->profileManager->isProfileFieldVisible(profileField: $name, targetUser: $target, visitingUser: $visitor) === true) {
				$fields[$field] = $this->publicValue(account: $account, name: $name);
			}
		}

		return $fields;
	}//end visibleTo()

	/**
	 * A property's value, empty when the account has none or keeps it private.
	 *
	 * @param IAccount $account The account.
	 * @param string   $name    The property name.
	 *
	 * @return string The value, or an empty string.
	 */
	private function publicValue(IAccount $account, string $name): string {
		try {
			$property = $account->getProperty(property: $name);
		} catch (PropertyDoesNotExistException) {
			return '';
		}

		if ($property->getScope() === IAccountManager::SCOPE_PRIVATE) {
			return '';
		}

		return trim($property->getValue());
	}//end publicValue()
}//end class
