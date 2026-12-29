<?php

/**
 * The day span, field match, forms answer and landing placement carriers keep their values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Spec: none, no behaviour change (tests only).
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use DateTimeImmutable;
use Error;
use OCA\Pipelinq\Listener\FormsAnswer;
use OCA\Pipelinq\Service\DaySpan;
use OCA\Pipelinq\Service\FieldMatch;
use OCA\Pipelinq\Service\LandingPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\Pipelinq\Service\DaySpan::class)]
#[CoversClass(\OCA\Pipelinq\Service\FieldMatch::class)]
#[CoversClass(\OCA\Pipelinq\Listener\FormsAnswer::class)]
#[CoversClass(\OCA\Pipelinq\Service\LandingPlacement::class)]
class MatchCarriersTest extends TestCase {

	/**
	 * A day span keeps its start and end stamp.
	 *
	 * @return void
	 */
	public function testDaySpanKeepsStartAndEnd(): void {
		$from = new DateTimeImmutable(datetime: '2026-12-27T00:00:00+00:00');
		$span = new DaySpan(from: $from, untilStamp: 1798329600);

		$this->assertSame(expected: $from, actual: $span->from);
		$this->assertSame(expected: 1798329600, actual: $span->untilStamp);
	}

	/**
	 * A day span cannot be rewritten.
	 *
	 * @return void
	 */
	public function testDaySpanCannotBeRewritten(): void {
		$span = new DaySpan(from: new DateTimeImmutable(datetime: '2026-12-27'), untilStamp: 1);

		$this->expectException(exception: Error::class);
		$span->untilStamp = 2;
	}

	/**
	 * A field match keeps the field and the value.
	 *
	 * @return void
	 */
	public function testFieldMatchKeepsFieldAndValue(): void {
		$match = new FieldMatch(field: 'email', value: 'a@example.test');

		$this->assertSame(expected: 'email', actual: $match->field);
		$this->assertSame(expected: 'a@example.test', actual: $match->value);
	}

	/**
	 * A field match cannot be rewritten.
	 *
	 * @return void
	 */
	public function testFieldMatchCannotBeRewritten(): void {
		$match = new FieldMatch(field: 'email', value: 'x');

		$this->expectException(exception: Error::class);
		$match->value = 'y';
	}

	/**
	 * A forms answer keeps the form and submission ids.
	 *
	 * @return void
	 */
	public function testFormsAnswerKeepsIds(): void {
		$answer = new FormsAnswer(formId: 7, submissionId: 42);

		$this->assertSame(expected: 7, actual: $answer->formId);
		$this->assertSame(expected: 42, actual: $answer->submissionId);
	}

	/**
	 * A forms answer cannot be rewritten.
	 *
	 * @return void
	 */
	public function testFormsAnswerCannotBeRewritten(): void {
		$answer = new FormsAnswer(formId: 7, submissionId: 42);

		$this->expectException(exception: Error::class);
		$answer->formId = 8;
	}

	/**
	 * A landing placement keeps the portal and route.
	 *
	 * @return void
	 */
	public function testLandingPlacementKeepsPortalAndRoute(): void {
		$placement = new LandingPlacement(portal: 'main', route: '/offer');

		$this->assertSame(expected: 'main', actual: $placement->portal);
		$this->assertSame(expected: '/offer', actual: $placement->route);
	}

	/**
	 * A landing placement cannot be rewritten.
	 *
	 * @return void
	 */
	public function testLandingPlacementCannotBeRewritten(): void {
		$placement = new LandingPlacement(portal: 'main', route: '/offer');

		$this->expectException(exception: Error::class);
		$placement->route = '/other';
	}
}
