<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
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
 * The drop notification reads as the board draws it and opens the pipeline.
 */
#[CoversClass(\OCA\Pipelinq\Notification\Notifier::class)]
class NotifierPipelineValueDropTest extends TestCase {

	/**
	 * Setter calls made on the notification.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * Prepare the drop notification in a language.
	 *
	 * @param string                $language  The translator's language code.
	 * @param array<string, string> $catalogue Translations the translator looks up first.
	 *
	 * @return void
	 */
	private function prepare(string $language, array $catalogue = []): void {
		$this->calls = [];
		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('getApp')->willReturn('pipelinq');
		$notification->method('getSubject')->willReturn('pipeline_value_drop');
		$notification->method('getSubjectParameters')->willReturn(['percent' => 23, 'from' => 412000, 'to' => 317000]);
		$notification->method('getObjectType')->willReturn('pipeline');
		$notification->method('getObjectId')->willReturn('2026-12-07');
		foreach (['setParsedSubject', 'setRichSubject', 'setParsedMessage', 'setIcon', 'setLink'] as $setter) {
			$notification->method($setter)->willReturnCallback(
				callback: function (mixed ...$args) use ($setter, $notification): INotification {
					$this->calls[$setter] = $args;
					return $notification;
				}
			);
		}

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn($language);
		$l10n->method('t')->willReturnCallback(
			callback: static fn (string $text, array|string $parameters = []): string => vsprintf(($catalogue[$text] ?? $text), (array) $parameters)
		);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/img.svg');
		$urls->method('getAbsoluteURL')->willReturnArgument(0);
		$urls->method('linkToRouteAbsolute')->willReturn('https://cloud/apps/pipelinq/');

		(new Notifier(l10nFactory: $factory, urlGenerator: $urls))->prepare(notification: $notification, languageCode: $language);
	}//end prepare()

	/**
	 * English groups thousands with a comma and links to the pipeline page.
	 *
	 * @return void
	 */
	public function testEnglish(): void {
		$this->prepare(language: 'en');

		$this->assertSame(
			expected: ['Pipelinq: the pipeline value fell 23% compared with yesterday (from 412,000 to 317,000 euro).'],
			actual: $this->calls['setParsedSubject']
		);
		$this->assertSame(expected: ['https://cloud/apps/pipelinq/pipeline'], actual: $this->calls['setLink']);
	}//end testEnglish()

	/**
	 * Dutch (the board's language) groups thousands with a dot.
	 *
	 * @return void
	 */
	public function testDutchGroupsThousandsWithADot(): void {
		$this->prepare(language: 'nl');

		$this->assertStringContainsString(needle: '(from 412.000 to 317.000 euro)', haystack: $this->calls['setParsedSubject'][0]);
	}//end testDutchGroupsThousandsWithADot()

	/**
	 * With the shipped Dutch catalogue the notification reads word for word as the board's sample.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/prometheus-metrics/spec.md#requirement-alerting-threshold-configuration
	 */
	public function testDutchReadsAsTheBoardsSample(): void {
		$nl = json_decode(
			(string) file_get_contents(__DIR__ . '/../../../l10n/nl.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);
		$this->prepare(language: 'nl', catalogue: $nl['translations']);

		$this->assertSame(
			expected: ['Pipelinq: de pijplijnwaarde daalde 23% ten opzichte van gisteren (van 412.000 naar 317.000 euro).'],
			actual: $this->calls['setParsedSubject']
		);
		$this->assertSame(expected: ['https://cloud/apps/pipelinq/pipeline'], actual: $this->calls['setLink']);
	}//end testDutchReadsAsTheBoardsSample()
}//end class
