<?php

/**
 * Pipelinq BackgroundServiceAccountCheck.
 *
 * Tells an admin, in the administration overview, whether the background
 * service account can be used and what stops while it cannot. A usable
 * account that owns no addressbook (it never signed in) also warns: public
 * forms then save their leads without the contact.
 *
 * @category SetupCheck
 * @package  OCA\Pipelinq\SetupCheck
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\SetupCheck;

use OCA\Pipelinq\Service\AccountAddressBook;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCP\IL10N;
use OCP\SetupCheck\SetupResult;

/**
 * Warns while the background service account is unset, unknown, disabled or outside its group.
 *
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
 */
class BackgroundServiceAccountCheck extends ServiceAccountCheck {
	/**
	 * Constructor.
	 *
	 * @param BackgroundServiceAccount $serviceAccount The account to check.
	 * @param IL10N                    $l10n           The localisation service.
	 * @param AccountAddressBook       $addressBooks   Answers whether the account owns an addressbook.
	 */
	public function __construct(
		private readonly BackgroundServiceAccount $account,
		IL10N $l10n,
		private readonly AccountAddressBook $addressBooks,
	) {
		parent::__construct(serviceAccount: $account, l10n: $l10n);
	}//end __construct()

	/**
	 * Run the check: the account's own problems first, then a missing addressbook.
	 *
	 * @return SetupResult The result.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SetupResult's named constructors are the only way OCP offers to build one.
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function run(): SetupResult {
		$result = parent::run();
		if ($result->getSeverity() !== SetupResult::SUCCESS) {
			return $result;
		}

		$userId = $this->account->configuredUserId();
		if ($this->addressBooks->owns(userId: $userId) !== false) {
			return $result;
		}

		return SetupResult::warning(
			$this->l10n->t(
				'The account %1$s has no addressbook yet, so contacts and clients from public forms are not saved with their leads. Sign in as %1$s once to create it.',
				[$userId]
			)
		);
	}//end run()

	/**
	 * The name in the administration overview.
	 *
	 * @return string The name.
	 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
	 */
	public function getName(): string {
		return $this->l10n->t('Pipelinq background service account');
	}//end getName()

	/**
	 * What a usable account does.
	 *
	 * @param string $userId The account.
	 *
	 * @return string The sentence.
	 */
	protected function usableText(string $userId): string {
		return $this->l10n->t('Incoming calls are logged as %s.', [$userId]);
	}//end usableText()

	/**
	 * What stops working until an admin picks an account.
	 *
	 * @return string The sentence.
	 */
	protected function consequenceText(): string {
		return $this->l10n->t(
			'Until you choose one in the Pipelinq settings, incoming calls are not logged.'
		);
	}//end consequenceText()
}//end class
