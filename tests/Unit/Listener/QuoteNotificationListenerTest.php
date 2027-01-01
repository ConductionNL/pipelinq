<?php

/**
 * Tests for QuoteNotificationListener: who is told when a quote is sent or accepted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Listener\QuoteNotificationListener;
use OCA\Pipelinq\Service\ActivityService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Pipelinq\Listener\QuoteNotificationListener::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ContainerObjectFind::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class QuoteNotificationListenerTest extends TestCase {
	/** @var array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
	private array $notified = [];

	/** @var array<int, array{0: string, 1: ?string}> */
	private array $published = [];

	/**
	 * The listener with a lead assigned to `lead-owner`, signed in as `$me`.
	 *
	 * @param string $me The signed-in user.
	 */
	private function listener(string $me): QuoteNotificationListener {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['register' => 'r', 'salesQuote_schema' => 's-quote', 'lead_schema' => 's-lead'][$key] ?? $default
		);
		$lead = new ObjectEntity();
		$lead->setUuid('lead-1');
		$lead->setObject(['title' => 'Kassasysteem', 'assignee' => 'lead-owner']);
		$objects = new class($lead) {
			public function __construct(private ObjectEntity $lead) {
			}//end __construct()

			public function find(string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				return ($id === 'lead-1' && $options?->schema === 's-lead') ? $this->lead : null;
			}//end find()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$notifications = $this->createMock(NotificationServiceInterface::class);
		$notifications->method('sendNotification')->willReturnCallback(
			function (string $userId, string $subject, array $parameters, string $objectType = '', string $objectId = ''): void {
				$this->notified[] = [$userId, $subject, $parameters];
			}
		);
		$activity = $this->createMock(ActivityService::class);
		$activity->method('publishQuoteChange')->willReturnCallback(
			function (string $subject, array $parameters, string $objectId, ?string $affectedUser = null): void {
				$this->published[] = [$subject, $affectedUser];
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($me);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new QuoteNotificationListener($config, $container, $this->createMock(LoggerInterface::class), $notifications, $activity, $session);
	}//end listener()

	/**
	 * An update of a quote from one status to another.
	 *
	 * @param string $from The old status.
	 * @param string $to   The new status.
	 */
	private static function change(string $from, string $to, string $schema = 's-quote'): ObjectUpdatedEvent {
		$data = ['number' => 'OFF-2026-0042', 'lead' => 'lead-1', 'assignee' => 'quote-owner'];
		$new  = new ObjectEntity();
		$new->setUuid('q-1');
		$new->setSchema($schema);
		$new->setObject(array_merge($data, ['status' => $to]));
		$old = new ObjectEntity();
		$old->setSchema($schema);
		$old->setObject(array_merge($data, ['status' => $from]));
		return new ObjectUpdatedEvent($new, $old);
	}//end change()

	/**
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-sent-notification
	 */
	public function testASentQuoteNotifiesTheLeadsAssignee(): void {
		$this->listener(me: 'seller')->handle(self::change(from: 'draft', to: 'sent'));
		$this->assertSame([['lead-owner', 'quote_sent', ['title' => 'OFF-2026-0042', 'leadTitle' => 'Kassasysteem', 'author' => 'seller']]], $this->notified);
		$this->assertSame([['quote_sent', 'lead-owner'], ['quote_sent', 'seller']], $this->published);
	}

	public function testTheAssigneeWhoSendsIsNotNotified(): void {
		$this->listener(me: 'lead-owner')->handle(self::change(from: 'draft', to: 'sent'));
		$this->assertSame([], $this->notified);
		$this->assertSame([['quote_sent', 'lead-owner']], $this->published);
	}

	/**
	 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-accepted-notification
	 */
	public function testAnAcceptedQuoteNotifiesTheQuotesAndTheLeadsAssignee(): void {
		$this->listener(me: 'manager')->handle(self::change(from: 'sent', to: 'accepted'));
		$this->assertSame(['quote-owner', 'lead-owner'], array_column($this->notified, 0));
		$this->assertSame(['quote_accepted', 'quote_accepted'], array_column($this->notified, 1));
		$this->assertNotSame([], $this->published, 'an accepted quote publishes an activity event');
		$this->assertSame(['quote_accepted'], array_values(array_unique(array_column($this->published, 0))));
	}

	public function testNothingHappensWithoutASendOrAcceptance(): void {
		$listener = $this->listener(me: 'seller');
		$listener->handle(self::change(from: 'sent', to: 'sent'));
		$listener->handle(self::change(from: 'sent', to: 'rejected'));
		$listener->handle(self::change(from: 'draft', to: 'sent', schema: 's-lead'));
		$this->assertSame([], $this->notified);
		$this->assertSame([], $this->published);
	}
}//end class
