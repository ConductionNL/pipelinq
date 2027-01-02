<?php

/**
 * Tests for the pipelinq.mail-account-send flow node and the mailbox it sends from.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Flow
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/demo-access-answer-flow/specs/website-enquiry-intake/spec.md#requirement-the-answer-is-sent-from-a-mailbox-in-the-mail-app
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\Pipelinq\Flow\MailAccountMailbox;
use OCA\Pipelinq\Flow\MailAccountSendNode;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Mail\Provider\IManager as IMailProviderManager;
use OCP\Mail\Provider\IMessage;
use OCP\Mail\Provider\IMessageSend;
use OCP\Mail\Provider\IService;
use OCP\Mail\Provider\Message;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(MailAccountSendNode::class)]
#[CoversClass(MailAccountMailbox::class)]
class MailAccountSendNodeTest extends TestCase {

	/**
	 * The step config the shipped flow uses, in short.
	 */
	private const CONFIG = [
		'to'      => '{{ submitterEmail }}',
		'subject' => 'Uw toegang',
		'body'    => "Wachtwoord: {{ demoPassword }}\nGroet",
	];

	/**
	 * The messages the fake mailbox sent, in order.
	 *
	 * @var array<int, IMessage>
	 */
	private array $sent = [];

	/**
	 * The recipients the fake mailbox refuses.
	 *
	 * @var array<int, string>
	 */
	private array $refused = [];

	/**
	 * A Mail app service that records what it sends and refuses some recipients.
	 *
	 * @return IService&IMessageSend The service.
	 */
	private function mailService(): IService&IMessageSend {
		$service = $this->createStub(MailServiceDouble::class);
		$service->method('capable')->willReturnCallback(static fn (string $ability): bool => $ability === 'MessageSend');
		$service->method('initiateMessage')->willReturnCallback(static fn (): IMessage => new Message());
		$service->method('sendMessage')->willReturnCallback(
			function (IMessage $message): void {
				$to = (string)$message->getTo()[0]->getAddress();
				if (in_array($to, $this->refused, true) === true) {
					throw new RuntimeException('refused '.$to);
				}

				$this->sent[] = $message;
			}
		);

		return $service;
	}//end mailService()

	/**
	 * The node over the given settings, user and provider answers.
	 *
	 * @param array<string, string> $settings The pipelinq settings.
	 * @param bool                  $userExists Whether the mailbox owner exists.
	 * @param IService|null         $service  What the provider finds for the address.
	 * @param bool                  $hasProvider Whether any mail provider is installed.
	 *
	 * @return MailAccountSendNode The node.
	 */
	private function node(array $settings, bool $userExists = true, ?IService $service = null, bool $hasProvider = true): MailAccountSendNode {
		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($settings[$key] ?? $default)
		);
		$users = $this->createStub(IUserManager::class);
		$users->method('userExists')->willReturn($userExists);
		$providers = $this->createStub(IMailProviderManager::class);
		$providers->method('has')->willReturn($hasProvider);
		$providers->method('findServiceByAddress')->willReturnCallback(
			static fn (string $user, string $address): ?IService => ($user === 'support' && $address === 'support@conduction.nl') ? $service : null
		);
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new MailAccountSendNode(
			l10n: $l10n,
			urls: $this->createStub(IURLGenerator::class),
			mailboxes: new MailAccountMailbox(appConfig: $appConfig, users: $users, providers: $providers),
			logger: $this->createStub(LoggerInterface::class)
		);
	}//end node()

	/**
	 * Two lead items, as the read step hands them on.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function leads(): array {
		return [
			['json' => ['uuid' => 'lead-a', 'submitterEmail' => 'a@example.org', 'demoPassword' => 'Pw-1']],
			['json' => ['uuid' => 'lead-b', 'submitterEmail' => 'b@example.org', 'demoPassword' => 'Pw-1']],
		];
	}//end leads()

	/**
	 * The step a shipped flow names, its keys, and the admin scope only.
	 *
	 * @return void
	 */
	public function testTheNodeIdKeysAndScope(): void {
		$node = $this->node(settings: []);

		$this->assertSame('pipelinq.mail-account-send', $node->getId());
		$this->assertSame(['to', 'subject', 'body'], $node->configKeys());
		$this->assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertFalse($node->isAvailableForScope(IManager::SCOPE_USER));
	}//end testTheNodeIdKeysAndScope()

	/**
	 * With the provider, the user and the mailbox found, every lead is mailed from the mailbox and continues.
	 *
	 * @return void
	 */
	public function testAFoundMailboxSendsEachLeadAndPassesItOn(): void {
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], service: $this->mailService());

		$out = $node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));

		$this->assertSame(['lead-a', 'lead-b'], array_column(array_column($out, 'json'), 'uuid'));
		$this->assertCount(2, $this->sent);
		$this->assertSame('support@conduction.nl', $this->sent[0]->getFrom()?->getAddress());
		$this->assertSame('a@example.org', $this->sent[0]->getTo()[0]->getAddress());
		$this->assertSame('Uw toegang', $this->sent[0]->getSubject());
		$this->assertSame("Wachtwoord: Pw-1\nGroet", $this->sent[0]->getBodyPlain());
	}//end testAFoundMailboxSendsEachLeadAndPassesItOn()

	/**
	 * A lead whose mail fails leaves the step; the other lead is still sent and continues to its stamp.
	 *
	 * @return void
	 */
	public function testEachLeadIsSentAndPassedOnByItself(): void {
		$this->refused = ['a@example.org'];
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], service: $this->mailService());

		$out = $node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));

		$this->assertSame(['lead-b'], array_column(array_column($out, 'json'), 'uuid'));
		$this->assertCount(1, $this->sent);
	}//end testEachLeadIsSentAndPassedOnByItself()

	/**
	 * A lead without a recipient address is not mailed and does not continue.
	 *
	 * @return void
	 */
	public function testALeadWithoutAnAddressIsNotPassedOn(): void {
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], service: $this->mailService());
		$items = self::leads();
		unset($items[0]['json']['submitterEmail']);

		$out = $node->execute(new FlowNodeCall(items: $items, config: self::CONFIG, context: []));

		$this->assertSame(['lead-b'], array_column(array_column($out, 'json'), 'uuid'));
	}//end testALeadWithoutAnAddressIsNotPassedOn()

	/**
	 * When every mail fails the step fails, so nothing after it runs.
	 *
	 * @return void
	 */
	public function testTheStepFailsWhenNoMailWasSent(): void {
		$this->refused = ['a@example.org', 'b@example.org'];
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], service: $this->mailService());

		$this->expectException(RuntimeException::class);
		$node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));
	}//end testTheStepFailsWhenNoMailWasSent()

	/**
	 * No mail provider installed: the step fails before sending, so nothing is stamped.
	 *
	 * @return void
	 */
	public function testNoProviderFailsBeforeSending(): void {
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], service: $this->mailService(), hasProvider: false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No mail provider');
		try {
			$node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));
		} finally {
			$this->assertSame([], $this->sent);
		}
	}//end testNoProviderFailsBeforeSending()

	/**
	 * No mailbox owner configured: the step fails and names the occ setting.
	 *
	 * @return void
	 */
	public function testNoUserSettingFailsBeforeSending(): void {
		$node = $this->node(settings: [], service: $this->mailService());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('occ config:app:set pipelinq flow_mail_sender_user');
		$node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));
	}//end testNoUserSettingFailsBeforeSending()

	/**
	 * A mailbox owner that is not a Nextcloud user fails the step.
	 *
	 * @return void
	 */
	public function testAnUnknownUserFailsBeforeSending(): void {
		$node = $this->node(settings: ['flow_mail_sender_user' => 'support'], userExists: false, service: $this->mailService());

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('does not exist');
		$node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));
	}//end testAnUnknownUserFailsBeforeSending()

	/**
	 * An address the user has no Mail app mailbox for fails the step, with no fallback.
	 *
	 * @return void
	 */
	public function testAnUnknownAddressFailsBeforeSending(): void {
		$node = $this->node(
			settings: ['flow_mail_sender_user' => 'support', 'flow_mail_sender_address' => 'sales@conduction.nl'],
			service: $this->mailService()
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('has no mailbox for sales@conduction.nl');
		try {
			$node->execute(new FlowNodeCall(items: self::leads(), config: self::CONFIG, context: []));
		} finally {
			$this->assertSame([], $this->sent);
		}
	}//end testAnUnknownAddressFailsBeforeSending()

	/**
	 * No items, no lookup: an empty firing needs no mailbox.
	 *
	 * @return void
	 */
	public function testNoItemsNeedsNoMailbox(): void {
		$node = $this->node(settings: [], hasProvider: false);

		$this->assertSame([], $node->execute(new FlowNodeCall(items: [], config: self::CONFIG, context: [])));
	}//end testNoItemsNeedsNoMailbox()
}//end class

/**
 * A Mail app service: a mail service that can send.
 */
interface MailServiceDouble extends IService, IMessageSend {
}//end interface
