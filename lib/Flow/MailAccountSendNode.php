<?php

/**
 * Pipelinq MailAccountSendNode.
 *
 * `pipelinq.mail-account-send`: sends one mail per item from a mailbox in the
 * Nextcloud Mail app, through Nextcloud's mail provider API
 * (`OCP\Mail\Provider\IManager`), the way Calendar sends an invitation from
 * the organiser's own account.
 *
 * The mailbox is app configuration, not step configuration: the address is
 * `flow_mail_sender_address` and the Nextcloud user whose Mail app holds it
 * is `flow_mail_sender_user`. A missing provider, user or mailbox stops the
 * step before anything is sent. There is no fallback to the system mailer.
 *
 * Each item is sent on its own. An item whose mail fails leaves the step
 * without it, so the steps after this one only see the items that were sent;
 * the step fails when no item was sent at all.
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

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Sends each item's mail from the configured Mail app mailbox.
 *
 * @psalm-suppress MissingDependency ICallFlowNode is OpenRegister's, loaded at
 *     runtime and suppressed as an undefined class in psalm.xml.
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
 */
class MailAccountSendNode implements ICallFlowNode, IFlowNodeConfigKeys {

	/**
	 * The node type, as a shipped flow names it.
	 *
	 * @var string
	 */
	public const NODE_ID = 'pipelinq.mail-account-send';

	/**
	 * A `{{ field }}` placeholder.
	 *
	 * @var string
	 */
	private const PLACEHOLDER = '/\{\{\s*([A-Za-z0-9_.-]+)\s*\}\}/';

	/**
	 * Constructor.
	 *
	 * @param IL10N              $l10n      Palette strings and refusals.
	 * @param IURLGenerator      $urls      Palette icon.
	 * @param MailAccountMailbox $mailboxes Finds the configured Mail app mailbox.
	 * @param LoggerInterface    $logger    Records a mail that could not be sent.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly MailAccountMailbox $mailboxes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Send a mail from a Mail app mailbox');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Send one mail per item from the Mail app mailbox set in flow_mail_sender_address and flow_mail_sender_user. Only sent items continue.'
		);
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function getIcon(): string {
		return $this->urls->imagePath('pipelinq', 'app-dark.svg');
	}//end getIcon()

	/**
	 * Offered to administrators only: the step mails as a shared mailbox.
	 *
	 * @param int $scope The Nextcloud workflow scope constant.
	 *
	 * @return bool Whether the node is offered in this scope.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function isAvailableForScope(int $scope): bool {
		return $scope === IManager::SCOPE_ADMIN;
	}//end isAvailableForScope()

	/**
	 * The keys this step reads.
	 *
	 * @return array<int, string> The config keys.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function configKeys(): array {
		return ['to', 'subject', 'body'];
	}//end configKeys()

	/**
	 * The recipient, subject and body are each a non-empty text.
	 *
	 * @param array $config The step's authored configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When one of them is missing or empty.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function validateConfig(array $config): void {
		foreach ($this->configKeys() as $key) {
			if (is_string($config[$key] ?? null) === false || trim($config[$key]) === '') {
				throw new UnexpectedValueException($this->l10n->t('"%s" must be a text that is not empty.', [$key]));
			}
		}
	}//end validateConfig()

	/**
	 * Send each item's mail and keep the items that were sent.
	 *
	 * @param FlowNodeCall $call The items, the step config and the run context.
	 *
	 * @return array The items whose mail was sent.
	 *
	 * @throws UnexpectedValueException When the config is invalid.
	 * @throws RuntimeException When the mailbox cannot be found, or no mail was sent.
	 *
	 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
	 */
	#[Override]
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$this->validateConfig(config: $config);
		if ($call->items === []) {
			return [];
		}

		$sender = $this->mailboxes->senderAddress();
		$mailbox = $this->mailboxes->mailbox(address: $sender);
		$sent = [];
		$failures = [];
		foreach ($call->items as $item) {
			$json = (array)(((array)$item)['json'] ?? []);
			try {
				$this->mailboxes->send(mailbox: $mailbox, sender: $sender, mail: $this->rendered(config: $config, json: $json));
				$sent[] = $item;
			} catch (Throwable $e) {
				$failures[] = $e->getMessage();
				$this->logger->warning(
					'pipelinq: a flow mail was not sent: '.$e->getMessage(),
					['app' => AppIdentity::APP_ID, 'uuid' => (string)($json['uuid'] ?? '')]
				);
			}
		}

		if ($sent === []) {
			throw new RuntimeException('No mail was sent: '.implode(' | ', array_slice($failures, 0, 3)));
		}

		return $sent;
	}//end execute()

	/**
	 * The recipient, subject and body with the item's values filled in.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item's record.
	 *
	 * @return array<string, string> The rendered `to`, `subject` and `body`.
	 *
	 * @throws RuntimeException When a placeholder names a value the item does not carry.
	 */
	private function rendered(array $config, array $json): array {
		$mail = [];
		foreach ($this->configKeys() as $key) {
			$mail[$key] = trim(self::render(template: (string)$config[$key], json: $json));
		}

		return $mail;
	}//end rendered()

	/**
	 * Fill each `{{ field }}` with the item's plain value; an absent or non-scalar value refuses the mail.
	 *
	 * @param string $template The text with placeholders.
	 * @param array  $json     The item's record.
	 *
	 * @return string The filled text.
	 *
	 * @throws RuntimeException When a placeholder names a value the item does not carry.
	 */
	private static function render(string $template, array $json): string {
		return (string)preg_replace_callback(
			self::PLACEHOLDER,
			static function (array $match) use ($json): string {
				$value = ($json[$match[1]] ?? null);
				if (is_scalar($value) === false || (string)$value === '') {
					throw new RuntimeException('The item has no value for {{ '.$match[1].' }}.');
				}

				return (string)$value;
			},
			$template
		);
	}//end render()
}//end class
