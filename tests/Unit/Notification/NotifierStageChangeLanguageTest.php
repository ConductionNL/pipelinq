<?php

/**
 * Unit test for the recipient's language in the Notifier's lead stage change notifications.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A lead stage change is worded in the recipient's language: English without a catalogue entry, Dutch from nl.json.
 */
#[CoversClass(\OCA\Pipelinq\Notification\Notifier::class)]
class NotifierStageChangeLanguageTest extends TestCase {

	/**
	 * The language, its catalogue file (null for the English source) and the expected subject.
	 *
	 * @return array<string, array{0: string, 1: ?string, 2: string}>
	 */
	public static function recipientLanguages(): array {
		return [
			'english recipient' => ['en', null, 'Lead Gemeente Utrecht moved to Quote'],
			'dutch recipient'   => ['nl', 'nl.json', 'Lead Gemeente Utrecht verplaatst naar Quote'],
		];
	}//end recipientLanguages()

	/**
	 * The stage change subject follows the recipient's language and keeps the stage name as given.
	 *
	 * @param string      $language  The recipient's language code.
	 * @param string|null $catalogue The catalogue file under l10n/, or null for the English source.
	 * @param string      $expected  The parsed subject the recipient sees.
	 *
	 * @return void
	 */
	#[DataProvider('recipientLanguages')]
	public function testAStageChangeReadsInTheRecipientsLanguage(string $language, ?string $catalogue, string $expected): void {
		$translations = [];
		if ($catalogue !== null) {
			$translations = json_decode(
				json: (string)file_get_contents(filename: __DIR__ . '/../../../l10n/' . $catalogue),
				associative: true
			)['translations'];
		}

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
		$notification->method('getSubjectParameters')->willReturn(['title' => 'Gemeente Utrecht', 'stage' => 'Quote']);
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

		$this->assertSame(expected: [$expected], actual: $parsed);
	}//end testAStageChangeReadsInTheRecipientsLanguage()
}//end class
