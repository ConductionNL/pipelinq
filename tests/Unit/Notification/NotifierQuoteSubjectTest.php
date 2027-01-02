<?php

/**
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Notification
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Notification;

use OCA\Pipelinq\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What a user reads when a quote is sent, accepted, expired or about to expire.
 *
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-notifications-and-activity-enterprise
 */
#[CoversClass(\OCA\Pipelinq\Notification\Notifier::class)]
class NotifierQuoteSubjectTest extends TestCase {

	/**
	 * Prepare a quote notification and record the parsed and the rich subject.
	 *
	 * @param string               $subject The subject.
	 * @param array<string, mixed> $params  The subject parameters.
	 *
	 * @return array<string, string> The `subject` and `rich` text the notifier set.
	 */
	private function prepared(string $subject, array $params): array {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $one, string $many, int $count, array $parameters = []): string => vsprintf(($count === 1) ? $one : $many, $parameters)
		);
		$factory = $this->createStub(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://nc.example/apps/pipelinq/');
		$urls->method('imagePath')->willReturn('/apps/pipelinq/img/app-dark.svg');
		$urls->method('getAbsoluteURL')->willReturnArgument(0);

		$set          = [];
		$notification = $this->createStub(INotification::class);
		$notification->method('getApp')->willReturn('pipelinq');
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($params);
		$notification->method('getObjectType')->willReturn('quote');
		$notification->method('getObjectId')->willReturn('q-1');
		$notification->method('setParsedSubject')->willReturnCallback(
			function (string $value) use (&$set, $notification): INotification {
				$set['subject'] = $value;
				return $notification;
			}
		);
		$notification->method('setRichSubject')->willReturnCallback(
			function (string $value) use (&$set, $notification): INotification {
				$set['rich'] = $value;
				return $notification;
			}
		);
		foreach (['setParsedMessage', 'setLink', 'setIcon'] as $method) {
			$notification->method($method)->willReturnSelf();
		}

		(new Notifier($factory, $urls))->prepare($notification, 'en');

		return $set;
	}//end prepared()

	/**
	 * A sent quote names its number and the lead it was made for.
	 *
	 * @return void
	 */
	public function testASentQuoteNamesItsNumberAndLead(): void {
		$set = $this->prepared('quote_sent', ['title' => 'Q-0007', 'leadTitle' => 'Afvalpas deal']);

		$this->assertSame('Quote Q-0007 sent for Afvalpas deal', $set['subject']);
		$this->assertSame('Quote {title} sent for Afvalpas deal', $set['rich']);
	}//end testASentQuoteNamesItsNumberAndLead()

	/**
	 * An accepted quote is the fallback wording of the category.
	 *
	 * @return void
	 */
	public function testAnAcceptedQuoteNamesItsNumberAndLead(): void {
		$set = $this->prepared('quote_accepted', ['title' => 'Q-0007', 'leadTitle' => 'Afvalpas deal']);

		$this->assertSame('Quote Q-0007 accepted for Afvalpas deal', $set['subject']);
		$this->assertSame('Quote {title} accepted for Afvalpas deal', $set['rich']);
	}//end testAnAcceptedQuoteNamesItsNumberAndLead()

	/**
	 * An expired quote says only that it expired.
	 *
	 * @return void
	 */
	public function testAnExpiredQuoteSaysItExpired(): void {
		$set = $this->prepared('quote_expired', ['title' => 'Q-0007']);

		$this->assertSame('Quote Q-0007 has expired', $set['subject']);
		$this->assertSame('Quote {title} has expired', $set['rich']);
	}//end testAnExpiredQuoteSaysItExpired()

	/**
	 * An expiring quote counts its days, singular for one and plural otherwise.
	 *
	 * @return void
	 */
	public function testAnExpiringQuoteCountsItsDaysInTheRightNumber(): void {
		$one  = $this->prepared('quote_expiring', ['title' => 'Q-0007', 'days' => 1]);
		$many = $this->prepared('quote_expiring', ['title' => 'Q-0007', 'days' => 5]);

		$this->assertSame('Quote Q-0007 expires in 1 day', $one['subject']);
		$this->assertSame('Quote {title} expires in 1 day', $one['rich']);
		$this->assertSame('Quote Q-0007 expires in 5 days', $many['subject']);
	}//end testAnExpiringQuoteCountsItsDaysInTheRightNumber()
}//end class
