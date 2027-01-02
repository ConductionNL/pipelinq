<?php

/**
 * Pipelinq MailAddInCallerGate.
 *
 * Admits a caller of the mail add-in's calls: signed in, with the app password
 * of the add-in in the request, and, to add contacts, a CRM user.
 *
 * @category Controller
 * @package  OCA\Pipelinq\Controller
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Controller;

use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The caller check of MailAddInController.
 *
 * The add-in's routes skip the CSRF token, because the pane has no session to
 * take one from. So a call must carry its own credentials in an
 * `Authorization` header (the app password of the login flow). A browser
 * never adds that header to a request another site starts, which is what
 * keeps a logged-in colleague's session from being ridden.
 *
 * @spec openspec/changes/contact-moments-mail-add-in/specs/mail-add-in/spec.md
 */
final class MailAddInCallerGate {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request     The request.
	 * @param IUserSession            $userSession Who is calling.
	 * @param ObjectOwnerAccessPolicy $policy      Who may create contacts.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectOwnerAccessPolicy $policy,
	) {
	}//end __construct()

	/**
	 * Refuse a call that does not come from a signed-in pane.
	 *
	 * @return array{0: string, 1: JSONResponse|null} The caller's user id, or a refusal.
	 *
	 * @spec openspec/specs/mail-add-in/spec.md#requirement-the-pane-shows-the-senders-record-or-adds-it-req-mai-002
	 */
	public function caller(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return ['', new JSONResponse(['error' => 'Sign in first.'], Http::STATUS_UNAUTHORIZED)];
		}

		if (trim((string)$this->request->getHeader('Authorization')) === '') {
			return [
				'',
				new JSONResponse(
					['error' => 'Send the app password of the add-in with this call.'],
					Http::STATUS_FORBIDDEN
				),
			];
		}

		return [$user->getUID(), null];
	}//end caller()

	/**
	 * Whether the caller may add contacts: colleagues who work with clients,
	 * the same rule the Contacts page applies.
	 *
	 * @param string $uid The caller's user id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mail-add-in/spec.md#requirement-the-pane-shows-the-senders-record-or-adds-it-req-mai-002
	 */
	public function mayAddContacts(string $uid): bool {
		return $this->policy->isPrivileged(uid: $uid);
	}//end mayAddContacts()
}//end class
