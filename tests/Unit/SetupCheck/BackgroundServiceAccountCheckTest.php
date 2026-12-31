<?php

/**
 * The administration overview says whether the background service account can be used.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-the-mirror-writes-as-the-background-service-account
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\SetupCheck;

use OCA\Pipelinq\AppInfo\Application;
use OCA\Pipelinq\Service\AccountAddressBook;
use OCA\Pipelinq\Service\BackgroundServiceAccount;
use OCA\Pipelinq\SetupCheck\BackgroundServiceAccountCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IL10N;
use OCP\SetupCheck\SetupResult;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The check over a given account status, and its registration.
 */
#[CoversClass(\OCA\Pipelinq\SetupCheck\BackgroundServiceAccountCheck::class)]
#[CoversClass(\OCA\Pipelinq\SetupCheck\ServiceAccountCheck::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\Application::class)]
#[UsesClass(\OCA\Pipelinq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Pipelinq\Adapter\AdapterRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\BackgroundJob\JobRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Dashboard\DashboardRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Integration\IntegrationRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\LifecycleContractRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Lifecycle\LifecycleRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Notification\NotificationRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Portal\PortalRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Service\AppointmentServiceFactories::class)]
#[UsesClass(\OCA\Pipelinq\Service\ContractBindings::class)]
#[UsesClass(\OCA\Pipelinq\Service\ServiceRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\ErasureAndMergeListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\FollowUpListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\IntegrationListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\LinePricingListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\QuoteAndClientListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\QuoteContractListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\QuoteLifecycleListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\RecordListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\StandaloneListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Listener\TicketHandlingListenerRegistrar::class)]
#[UsesClass(\OCA\Pipelinq\Service\GdprSeamProviders::class)]
class BackgroundServiceAccountCheckTest extends TestCase {
	/**
	 * Build the check over a given account status.
	 *
	 * @param array{userId: string, usable: bool, reason: string|null} $status      The status.
	 * @param bool|null                                                $addressBook Whether the account owns an addressbook.
	 *
	 * @return BackgroundServiceAccountCheck The check.
	 */
	private function check(array $status, ?bool $addressBook = true): BackgroundServiceAccountCheck {
		$account = $this->createMock(BackgroundServiceAccount::class);
		$account->method('status')->willReturn($status);
		$account->method('configuredUserId')->willReturn($status['userId']);
		$addressBooks = $this->createMock(originalClassName: AccountAddressBook::class);
		$addressBooks->method('owns')->willReturnMap([[$status['userId'], $addressBook]]);
		$account->method('group')->willReturn(BackgroundServiceAccount::GROUP);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new BackgroundServiceAccountCheck(account: $account, l10n: $l10n, addressBooks: $addressBooks);
	}//end check()

	/**
	 * The application registers the check: a check nobody registers never shows.
	 *
	 * @return void
	 */
	public function testTheApplicationRegistersTheCheck(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerSetupCheck')->willReturnCallback(
			function (string $class) use (&$registered): void {
				$registered[] = ltrim($class, '\\');
			}
		);

		(new \ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

		$this->assertContains(BackgroundServiceAccountCheck::class, $registered);
	}//end testTheApplicationRegistersTheCheck()

	/**
	 * No account picked: a warning that says calls are not logged.
	 *
	 * @return void
	 */
	public function testAnUnsetAccountWarns(): void {
		$check = $this->check(['userId' => '', 'usable' => false, 'reason' => BackgroundServiceAccount::REASON_UNSET]);
		$result = $check->run();

		$this->assertSame('Pipelinq background service account', $check->getName());
		$this->assertSame('system', $check->getCategory());
		$this->assertSame(SetupResult::WARNING, $result->getSeverity());
		$this->assertStringContainsString('No account is chosen.', (string)$result->getDescription());
		$this->assertStringContainsString('incoming calls are not logged', (string)$result->getDescription());
	}//end testAnUnsetAccountWarns()

	/**
	 * An account outside the group warns and names the group.
	 *
	 * @return void
	 */
	public function testAnAccountOutsideTheGroupWarns(): void {
		$result = $this->check(['userId' => 'call-bot', 'usable' => false, 'reason' => BackgroundServiceAccount::REASON_NOT_IN_GROUP])->run();

		$this->assertSame(SetupResult::WARNING, $result->getSeverity());
		$this->assertStringContainsString(BackgroundServiceAccount::GROUP, (string)$result->getDescription());
	}//end testAnAccountOutsideTheGroupWarns()

	/**
	 * A usable account passes and is named.
	 *
	 * @return void
	 */
	public function testAUsableAccountPasses(): void {
		$result = $this->check(['userId' => 'call-bot', 'usable' => true, 'reason' => null])->run();

		$this->assertSame(SetupResult::SUCCESS, $result->getSeverity());
		$this->assertSame('Incoming calls are logged as call-bot.', (string)$result->getDescription());
	}//end testAUsableAccountPasses()

	/**
	 * A usable account that never signed in owns no addressbook: a warning
	 * that names it and says how to make one.
	 *
	 * @return void
	 */
	public function testAUsableAccountWithoutAnAddressbookWarns(): void {
		$result = $this->check(status: ['userId' => 'call-bot', 'usable' => true, 'reason' => null], addressBook: false)->run();

		$this->assertSame(expected: SetupResult::WARNING, actual: $result->getSeverity());
		$this->assertSame(
			expected: 'call-bot has no addressbook yet, so public forms save leads without their contact. Sign in as call-bot once to create it.',
			actual: (string)$result->getDescription()
		);
	}//end testAUsableAccountWithoutAnAddressbookWarns()

	/**
	 * When the addressbook cannot be read, the check does not claim one is missing.
	 *
	 * @return void
	 */
	public function testAnUnreadableAddressbookDoesNotWarn(): void {
		$result = $this->check(status: ['userId' => 'call-bot', 'usable' => true, 'reason' => null], addressBook: null)->run();

		$this->assertSame(expected: SetupResult::SUCCESS, actual: $result->getSeverity());
	}//end testAnUnreadableAddressbookDoesNotWarn()
}//end class
