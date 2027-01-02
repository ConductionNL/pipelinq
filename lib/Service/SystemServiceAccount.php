<?php

/**
 * Pipelinq SystemServiceAccount.
 *
 * The Nextcloud account pipelinq's own background writes run as when nobody
 * is signed in, such as the repair step that creates the default pipelines
 * during `occ upgrade` or an app install. Without it OpenRegister sees the
 * caller as Anonymous and refuses the write. OpenRegister's access checks stay
 * on: the writes run as this one account, the same model as the portal
 * service account (PortalServiceAccount), never with `_rbac: false`.
 *
 * The account is created on first use, disabled, with a random password, so
 * nobody can sign in with it. The identity is set with
 * `IUserSession::setVolatileActiveUser()` and the previous user is restored
 * in a `finally`. It is never written to the PHP session.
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
 * @spec openspec/specs/pipeline/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service;

use OCA\Pipelinq\Kernel\Contracts\SystemAccountRunnerInterface;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use Override;
use RuntimeException;

/**
 * Runs pipelinq's own writes as a dedicated, disabled system account.
 *
 * @spec openspec/specs/pipeline/spec.md
 */
class SystemServiceAccount implements SystemAccountRunnerInterface {
	/**
	 * The account's user id.
	 */
	public const USER_ID = 'pipelinq-system';

	/**
	 * The account's display name.
	 */
	public const DISPLAY_NAME = 'Pipelinq system';

	/**
	 * Appended to the random password: an upper case letter, a digit and a special character.
	 */
	private const PASSWORD_POLICY_SUFFIX = '-Pq7!';

	/**
	 * Constructor.
	 *
	 * @param IUserManager  $userManager Finds or creates the account.
	 * @param IUserSession  $userSession Switches the active user.
	 * @param ISecureRandom $random      Generates the unusable password.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IUserSession $userSession,
		private readonly ISecureRandom $random,
	) {
	}//end __construct()

	/**
	 * Run an operation as the signed-in user, or as the system account when
	 * nobody is signed in.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	#[Override]
	public function runAsCurrentOrSystem(callable $operation): mixed {
		if ($this->userSession->getUser() !== null) {
			return $operation();
		}

		return $this->runAsSystem(operation: $operation);
	}//end runAsCurrentOrSystem()

	/**
	 * Run an operation as the system account, whoever is signed in, restoring
	 * the previous user afterwards.
	 *
	 * OpenRegister asks its permission checks of the session user, so a write
	 * that must be judged as this account runs with it as the active user.
	 *
	 * @param callable $operation The work to run.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/changes/archive/2026-12-07-website-forms-submit-into-tickets/tasks.md#task-1.3
	 */
	public function runAsSystem(callable $operation): mixed {
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser($this->account());
		try {
			return $operation();
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end runAsSystem()

	/**
	 * The system account, created disabled on first use.
	 *
	 * @return IUser The account.
	 *
	 * @throws RuntimeException When the account cannot be created.
	 *
	 * @spec openspec/specs/pipeline/spec.md
	 */
	public function account(): IUser {
		$account = $this->userManager->get(self::USER_ID);
		if ($account !== null) {
			return $account;
		}

		// The suffix brings a special character and a digit, which a password_policy may enforce.
		$password = $this->random->generate(64).self::PASSWORD_POLICY_SUFFIX;
		$account  = $this->userManager->createUser(self::USER_ID, $password);
		if ($account === false) {
			throw new RuntimeException('The '.self::USER_ID.' account could not be created.');
		}

		$account->setDisplayName(self::DISPLAY_NAME);
		$account->setEnabled(false);
		return $account;
	}//end account()
}//end class
