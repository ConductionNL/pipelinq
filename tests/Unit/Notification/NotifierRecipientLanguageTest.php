<?php

/**
 * Unit test for the recipient's language in the Notifier's assignment notifications.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Notification
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-notification-and-email-strings-must-be-translated
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Notification;

use OCA\Pipelinq\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A lead assignment is worded in the recipient's language, read from the shipped Dutch catalogue.
 */
#[CoversClass(\OCA\Pipelinq\Notification\Notifier::class)]
class NotifierRecipientLanguageTest extends TestCase {

	/**
	 * A Dutch recipient's lead assignment is resolved for 'nl' and reads in Dutch.
	 *
	 * @return void
	 */
	public function testALeadAssignmentReadsInTheRecipientsDutch(): void {
		$catalogue = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../l10n/nl.json'),
			associative: true
		)['translations'];

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => vsprintf(
				format: (string)($catalogue[$text] ?? $text),
				values: (array)$parameters
			)
		);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->expects($this->once())->method('get')->with('pipelinq', 'nl')->willReturn($l10n);

		$parsed = [];
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('getApp')->willReturn('pipelinq');
		$notification->method('getSubject')->willReturn('lead_assigned');
		$notification->method('getSubjectParameters')->willReturn(['title' => 'Gemeente Utrecht']);
		$notification->method('getObjectType')->willReturn('lead');
		$notification->method('getObjectId')->willReturn('lead-1');
		$notification->method('setParsedSubject')->willReturnCallback(
			function (string $subject) use (&$parsed, $notification): INotification {
				$parsed[] = $subject;
				return $notification;
			}
		);
		foreach (['setRichSubject', 'setIcon', 'setLink'] as $setter) {
			$notification->method($setter)->willReturn($notification);
		}

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/pipelinq/');

		(new Notifier(l10nFactory: $factory, urlGenerator: $urls))->prepare(notification: $notification, languageCode: 'nl');

		$this->assertSame(expected: ['Lead toegewezen: Gemeente Utrecht'], actual: $parsed);
	}//end testALeadAssignmentReadsInTheRecipientsDutch()

	/**
	 * A lead's stage change is worded in the language the notification is prepared for.
	 *
	 * @return void
	 */
	public function testAStageChangeReadsInEachRecipientsLanguage(): void {
		$catalogue = json_decode(
			json: (string)file_get_contents(filename: __DIR__ . '/../../../l10n/nl.json'),
			associative: true
		)['translations'];

		$parsedByLanguage = [];
		foreach (['nl' => $catalogue, 'en' => []] as $language => $translations) {
			$l10n = $this->createMock(originalClassName: IL10N::class);
			$l10n->method('t')->willReturnCallback(
				static fn (string $text, array|string $parameters = []): string => vsprintf(
					format: (string)($translations[$text] ?? $text),
					values: (array)$parameters
				)
			);
			$factory = $this->createMock(originalClassName: IFactory::class);
			$factory->expects($this->once())->method('get')->with('pipelinq', $language)->willReturn($l10n);

			$parsed = [];
			$notification = $this->createMock(originalClassName: INotification::class);
			$notification->method('getApp')->willReturn('pipelinq');
			$notification->method('getSubject')->willReturn('lead_stage_changed');
			$notification->method('getSubjectParameters')->willReturn(['title' => 'Gemeente Utrecht', 'stage' => 'Offerte']);
			$notification->method('getObjectType')->willReturn('lead');
			$notification->method('getObjectId')->willReturn('lead-1');
			$notification->method('setParsedSubject')->willReturnCallback(
				function (string $subject) use (&$parsed, $notification): INotification {
					$parsed[] = $subject;
					return $notification;
				}
			);
			foreach (['setRichSubject', 'setIcon', 'setLink'] as $setter) {
				$notification->method($setter)->willReturn($notification);
			}

			$urls = $this->createMock(originalClassName: IURLGenerator::class);
			$urls->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/pipelinq/');

			(new Notifier(l10nFactory: $factory, urlGenerator: $urls))->prepare(notification: $notification, languageCode: $language);
			$parsedByLanguage[$language] = $parsed;
		}

		$this->assertSame(
			expected: ['nl' => ['Lead Gemeente Utrecht verplaatst naar Offerte'], 'en' => ['Lead Gemeente Utrecht moved to Offerte']],
			actual: $parsedByLanguage
		);
	}//end testAStageChangeReadsInEachRecipientsLanguage()
}//end class
