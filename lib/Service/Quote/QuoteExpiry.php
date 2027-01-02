<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Quote;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Kernel\AppIdentity;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Util\StoredObjectData;
use OCA\Pipelinq\Util\StoredReference;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sent quotes and their expiry date.
 *
 * A sent quote whose expiry date has passed is moved to "expired" (the
 * schema's `expire` transition, made as the app) and its assignee is told
 * "Quote {number} has expired". A sent quote that expires within three days
 * warns its assignee once: "Quote {number} expires in {days} days".
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-quote-expiry-warning
 */
class QuoteExpiry {
	use StoredObjectData;
	use StoredReference;

	/**
	 * Days before the expiry date the assignee is warned.
	 */
	public const WARN_DAYS = 3;

	/**
	 * App config key prefix remembering which expiry date was warned about.
	 */
	public const WARNED_PREFIX = 'quote_expiry_warned_';

	private const LIMIT = 500;

	/**
	 * @param ObjectServiceInterface       $objects       OpenRegister objects.
	 * @param IAppConfig                   $appConfig     The pipelinq configuration.
	 * @param NotificationServiceInterface $notifications The notifier.
	 * @param LoggerInterface              $logger        The log.
	 * @param RegisterResolverServiceInterface $registerResolver Finds the configured register.
	 * @param TransitionEngine|null        $lifecycle     The lifecycle engine.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objects,
		private readonly IAppConfig $appConfig,
		private readonly NotificationServiceInterface $notifications,
		private readonly LoggerInterface $logger,
		private readonly RegisterResolverServiceInterface $registerResolver,
		private readonly ?TransitionEngine $lifecycle=null,
	) {
	}//end __construct()

	/**
	 * What to do with one quote today.
	 *
	 * @param array<string, mixed> $quote The quote.
	 * @param DateTimeImmutable    $today Today (midnight).
	 *
	 * @return array{0: string, 1: int} ['expire'|'warn'|'none', days left].
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
	 */
	public static function decide(array $quote, DateTimeImmutable $today): array
	{
		if (($quote['status'] ?? '') !== 'sent') {
			return ['none', 0];
		}

		$expires = self::day(value: $quote['expiresAt'] ?? null);
		if ($expires === null) {
			return ['none', 0];
		}

		$days = (int) $today->diff($expires)->format('%r%a');
		if ($days < 0) {
			return ['expire', $days];
		}

		if ($days <= self::WARN_DAYS) {
			return ['warn', $days];
		}

		return ['none', $days];
	}//end decide()

	/**
	 * The date part of a date or date-time string.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null Midnight of that day, or null.
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTimeImmutable's factories are stdlib value-object constructors, not collaborators to inject.
	 */
	public static function day(mixed $value): ?DateTimeImmutable
	{
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		$day = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
		if ($day === false) {
			return null;
		}

		return $day;
	}//end day()

	/**
	 * Expire and warn every sent quote that is due.
	 *
	 * @param DateTimeImmutable|null $today Today, for tests.
	 *
	 * @return array{expired: int, warned: int}
	 *
	 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management
	 */
	public function run(?DateTimeImmutable $today=null): array
	{
		$register = $this->registerResolver->resolve();
		$schema   = $this->appConfig->getValueString(AppIdentity::APP_ID, 'salesQuote_schema', '');
		$result   = ['expired' => 0, 'warned' => 0];
		if ($register === '' || $schema === '') {
			return $result;
		}

		$today ??= new DateTimeImmutable('today');
		$found   = $this->objects->findAll(
			config: ['filters' => ['register' => $register, 'schema' => $schema, 'status' => 'sent'], 'limit' => self::LIMIT],
			_rbac: false,
			_multitenancy: false
		);

		foreach ($found as $row) {
			$outcome = $this->settle(quote: self::dataOf(row: $row), today: $today);
			if ($outcome !== '') {
				$result[$outcome]++;
			}
		}

		return $result;
	}//end run()

	/**
	 * Expire or warn about one sent quote; a failing check is logged and counts for nothing.
	 *
	 * @param array<string, mixed> $quote The quote.
	 * @param DateTimeImmutable    $today Today.
	 *
	 * @return string `expired`, `warned` or an empty string.
	 */
	private function settle(array $quote, DateTimeImmutable $today): string {
		try {
			return $this->apply(quote: $quote, decision: self::decide(quote: $quote, today: $today));
		} catch (Throwable $e) {
			$this->logger->warning('Pipelinq: quote expiry check failed', ['quote' => ($quote['id'] ?? ''), 'exception' => $e]);

			return '';
		}
	}//end settle()

	/**
	 * Carry out the decision made for a quote.
	 *
	 * @param array<string, mixed> $quote    The quote.
	 * @param array{0: string, 1: int} $decision The action and the days left.
	 *
	 * @return string `expired`, `warned` or an empty string.
	 */
	private function apply(array $quote, array $decision): string {
		[$action, $days] = $decision;
		if ($action === 'expire' && $this->expire(quote: $quote) === true) {
			return 'expired';
		}

		if ($action === 'warn' && $this->warn(quote: $quote, days: $days) === true) {
			return 'warned';
		}

		return '';
	}//end apply()

	/**
	 * Move one quote to expired and tell its assignee.
	 *
	 * @param array<string, mixed> $quote The quote.
	 *
	 * @return bool Whether it moved.
	 */
	private function expire(array $quote): bool
	{
		$id = (string) ($quote['id'] ?? '');
		if ($id === '' || $this->lifecycle === null) {
			return false;
		}

		$this->lifecycle->transitionAsSystem(objectId: $id, action: 'expire', app: AppIdentity::APP_ID);
		$this->notify(quote: $quote, subject: 'quote_expired', extra: []);
		$this->appConfig->deleteKey(AppIdentity::APP_ID, self::WARNED_PREFIX.$id);
		return true;
	}//end expire()

	/**
	 * Warn the assignee once per expiry date.
	 *
	 * @param array<string, mixed> $quote The quote.
	 * @param int                  $days  Days left.
	 *
	 * @return bool Whether a warning went out.
	 */
	private function warn(array $quote, int $days): bool
	{
		$id      = (string) ($quote['id'] ?? '');
		$expires = (string) ($quote['expiresAt'] ?? '');
		$key     = self::WARNED_PREFIX.$id;
		if ($id === '' || $this->appConfig->getValueString(AppIdentity::APP_ID, $key, '') === $expires) {
			return false;
		}

		$this->notify(quote: $quote, subject: 'quote_expiring', extra: ['days' => $days]);
		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $expires);
		return true;
	}//end warn()

	/**
	 * Notify the quote's assignee.
	 *
	 * @param array<string, mixed> $quote   The quote.
	 * @param string               $subject The subject.
	 * @param array<string, mixed> $extra   Extra parameters.
	 *
	 * @return void
	 */
	private function notify(array $quote, string $subject, array $extra): void
	{
		$assignee = self::reference(value: $quote['assignee'] ?? null);
		if ($assignee === '') {
			return;
		}

		$number = (string) ($quote['number'] ?? '');
		if ($number === '') {
			$number = (string) ($quote['title'] ?? '');
		}

		$this->notifications->sendNotification(
			userId: $assignee,
			subject: $subject,
			parameters: (['title' => $number] + $extra),
			objectType: 'quote',
			objectId: (string) ($quote['id'] ?? '')
		);
	}//end notify()
}//end class
