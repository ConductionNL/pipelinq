<?php

/**
 * Pipelinq MailAccountMailbox.
 *
 * Finds the Mail app mailbox a flow mail is sent from: the address in
 * `flow_mail_sender_address` (support@conduction.nl when unset), held by the
 * Nextcloud user in `flow_mail_sender_user`, through Nextcloud's mail
 * provider API. Anything missing is refused; there is no fallback.
 *
 * @category Flow
 * @package  OCA\Pipelinq\Flow
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Flow;

use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\Mail\Provider\Address;
use OCP\Mail\Provider\IManager as IMailProviderManager;
use OCP\Mail\Provider\IMessageSend;
use OCP\Mail\Provider\IService;
use RuntimeException;

/**
 * Resolves the configured sending mailbox.
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
 */
class MailAccountMailbox {

	/**
	 * The app setting holding the sending mailbox address.
	 *
	 * @var string
	 */
	public const SENDER_ADDRESS_KEY = 'flow_mail_sender_address';

	/**
	 * The app setting holding the Nextcloud user whose Mail app holds that mailbox.
	 *
	 * @var string
	 */
	public const SENDER_USER_KEY = 'flow_mail_sender_user';

	/**
	 * The sending address when none is set.
	 *
	 * @var string
	 */
	public const DEFAULT_SENDER_ADDRESS = 'support@conduction.nl';

	/**
	 * The ability a mail service needs to send.
	 *
	 * @var string
	 */
	private const SEND_ABILITY = 'MessageSend';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig           $appConfig Where the sending mailbox is configured.
	 * @param IUserManager         $users     Checks the mailbox owner exists.
	 * @param IMailProviderManager $providers Nextcloud's mail provider API.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IUserManager $users,
		private readonly IMailProviderManager $providers,
	) {
	}//end __construct()

	/**
	 * The configured sending address, or the default.
	 *
	 * @return string The address.
	 *
	 * @throws RuntimeException When the configured value is not an address.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	public function senderAddress(): string {
		$address = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SENDER_ADDRESS_KEY, self::DEFAULT_SENDER_ADDRESS));
		if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
			throw new RuntimeException('The pipelinq setting '.self::SENDER_ADDRESS_KEY.' is not a mail address.');
		}

		return $address;
	}//end senderAddress()

	/**
	 * The Mail app service that holds the sending address and can send.
	 *
	 * @param string $address The sending address.
	 *
	 * @return IService&IMessageSend The service.
	 *
	 * @throws RuntimeException When the provider, the user or the mailbox is missing.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	public function mailbox(string $address): IService&IMessageSend {
		if ($this->providers->has() === false) {
			throw new RuntimeException('No mail provider is installed. Install and enable the Nextcloud Mail app.');
		}

		$user = trim($this->appConfig->getValueString(AppIdentity::APP_ID, self::SENDER_USER_KEY, ''));
		if ($user === '') {
			throw new RuntimeException(
				'The pipelinq setting '.self::SENDER_USER_KEY.' is not set. Set it with: occ config:app:set pipelinq '
				.self::SENDER_USER_KEY.' --value=<user>'
			);
		}

		if ($this->users->userExists($user) === false) {
			throw new RuntimeException('The user '.$user.' in '.self::SENDER_USER_KEY.' does not exist.');
		}

		$service = $this->providers->findServiceByAddress($user, $address);
		if ($service === null) {
			throw new RuntimeException('The user '.$user.' has no mailbox for '.$address.' in the Mail app.');
		}

		if (($service instanceof IMessageSend) === false || $service->capable(self::SEND_ABILITY) === false) {
			throw new RuntimeException('The mailbox '.$address.' of user '.$user.' cannot send mail.');
		}

		return $service;
	}//end mailbox()

	/**
	 * Send one rendered mail from the mailbox.
	 *
	 * @param IService&IMessageSend $mailbox The Mail app service.
	 * @param string                $sender  The sending address.
	 * @param array<string, string> $mail    The rendered `to`, `subject` and `body`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the recipient is not a mail address.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	public function send(IService&IMessageSend $mailbox, string $sender, array $mail): void {
		if (filter_var($mail['to'], FILTER_VALIDATE_EMAIL) === false) {
			throw new RuntimeException('The recipient is not a mail address.');
		}

		$message = $mailbox->initiateMessage();
		$message->setFrom(new Address($sender));
		$message->setTo(new Address($mail['to']));
		$message->setSubject($mail['subject']);
		$message->setBodyPlain($mail['body']);
		$mailbox->sendMessage($message);
	}//end send()
}//end class
