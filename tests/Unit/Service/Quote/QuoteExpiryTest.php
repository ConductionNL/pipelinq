<?php

/**
 * Unit tests for QuoteExpiry.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Quote
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#scenario-auto-expire-overdue-quotes
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Quote;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Pipelinq\Kernel\Contracts\NotificationServiceInterface;
use OCA\Pipelinq\Service\Quote\QuoteExpiry;
use OCA\Pipelinq\Service\RegisterResolverService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Sent quotes expire after their date and warn three days before it.
 */
#[CoversClass(\OCA\Pipelinq\Service\Quote\QuoteExpiry::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
final class QuoteExpiryTest extends TestCase {
	/**
	 * Only a sent quote with a date is looked at; past expires, three days warns.
	 *
	 * @return void
	 */
	public function testDecide(): void {
		$today = new DateTimeImmutable('2026-12-13');
		$this->assertSame(['expire', -1], QuoteExpiry::decide(quote: ['status' => 'sent', 'expiresAt' => '2026-12-12'], today: $today));
		$this->assertSame(['warn', 0], QuoteExpiry::decide(quote: ['status' => 'sent', 'expiresAt' => '2026-12-13'], today: $today));
		$this->assertSame(['warn', 3], QuoteExpiry::decide(quote: ['status' => 'sent', 'expiresAt' => '2026-12-16T00:00:00+00:00'], today: $today));
		$this->assertSame(['none', 4], QuoteExpiry::decide(quote: ['status' => 'sent', 'expiresAt' => '2026-12-17'], today: $today));
		$this->assertSame(['none', 0], QuoteExpiry::decide(quote: ['status' => 'draft', 'expiresAt' => '2026-12-01'], today: $today));
		$this->assertSame(['none', 0], QuoteExpiry::decide(quote: ['status' => 'sent'], today: $today));
		$this->assertSame(['none', 0], QuoteExpiry::decide(quote: ['status' => 'sent', 'expiresAt' => 'soon'], today: $today));
	}//end testDecide()

	/**
	 * An overdue quote moves to expired and its assignee hears so; a quote
	 * about to expire warns once per expiry date.
	 *
	 * @return void
	 */
	public function testRunExpiresAndWarnsOnce(): void {
		$config = $this->createMock(IAppConfig::class);
		$stored = [];
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use (&$stored): string {
				return match ($key) {
					'register' => 'reg',
					'salesQuote_schema' => 'quote',
					default => ($stored[$key] ?? $default),
				};
			}
		);
		$config->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn(
			[
				['id' => 'q1', 'status' => 'sent', 'number' => 'OFF-1', 'assignee' => 'sanne', 'expiresAt' => '2026-12-10'],
				['id' => 'q2', 'status' => 'sent', 'number' => 'OFF-2', 'assignee' => 'joost', 'expiresAt' => '2026-12-15'],
				['id' => 'q3', 'status' => 'sent', 'number' => 'OFF-3', 'assignee' => 'joost', 'expiresAt' => '2027-01-15'],
			]
		);

		$lifecycle = $this->createMock(TransitionEngine::class);
		$lifecycle->expects($this->once())->method('transitionAsSystem')
			->with('q1', 'expire', 'pipelinq')->willReturn(new ObjectEntity());

		$sent = [];
		$notifications = $this->createMock(NotificationServiceInterface::class);
		$notifications->method('sendNotification')->willReturnCallback(
			static function (string $userId, string $subject, array $parameters) use (&$sent): void {
				$sent[] = [$userId, $subject, $parameters];
			}
		);

		$expiry = new QuoteExpiry($objects, $config, $notifications, $this->createMock(LoggerInterface::class), new RegisterResolverService(appConfig: $config), $lifecycle);
		$today  = new DateTimeImmutable('2026-12-13');
		$this->assertSame(['expired' => 1, 'warned' => 1], $expiry->run(today: $today));
		$this->assertSame(
			[
				['sanne', 'quote_expired', ['title' => 'OFF-1']],
				['joost', 'quote_expiring', ['title' => 'OFF-2', 'days' => 2]],
			],
			$sent
		);
		$this->assertSame('2026-12-15', $stored['quote_expiry_warned_q2']);
	}//end testRunExpiresAndWarnsOnce()

	/**
	 * A quote whose check throws is logged and counts for nothing; the next quote is still handled.
	 *
	 * @return void
	 */
	public function testAFailingCheckIsLoggedAndTheNextQuoteStillRuns(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => match ($key) {
				'register' => 'reg',
				'salesQuote_schema' => 'quote',
				default => $default,
			}
		);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturn(
			[
				['id' => 'q1', 'status' => 'sent', 'number' => 'OFF-1', 'assignee' => 'sanne', 'expiresAt' => '2026-12-10'],
				['id' => 'q2', 'status' => 'sent', 'number' => 'OFF-2', 'assignee' => 'joost', 'expiresAt' => '2026-12-09'],
			]
		);

		$lifecycle = $this->createMock(TransitionEngine::class);
		$lifecycle->method('transitionAsSystem')->willReturnCallback(
			static function (string $id): ObjectEntity {
				if ($id === 'q1') {
					throw new \RuntimeException('lifecycle down');
				}

				return new ObjectEntity();
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Pipelinq: quote expiry check failed', $this->callback(static fn (array $c): bool => $c['quote'] === 'q1'));

		$expiry = new QuoteExpiry($objects, $config, $this->createMock(NotificationServiceInterface::class), $logger, new RegisterResolverService(appConfig: $config), $lifecycle);
		$this->assertSame(['expired' => 1, 'warned' => 0], $expiry->run(today: new DateTimeImmutable('2026-12-13')));
	}//end testAFailingCheckIsLoggedAndTheNextQuoteStillRuns()

	/**
	 * Without a configured register nothing is read.
	 *
	 * @return void
	 */
	public function testUnconfiguredDoesNothing(): void {
		$config  = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('findAll');
		$expiry = new QuoteExpiry($objects, $config, $this->createMock(NotificationServiceInterface::class), $this->createMock(LoggerInterface::class), new RegisterResolverService(appConfig: $config));
		$this->assertSame(['expired' => 0, 'warned' => 0], $expiry->run());
	}//end testUnconfiguredDoesNothing()
}//end class
