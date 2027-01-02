<?php

/**
 * Pipelinq BrokerDouble test helper.
 *
 * Makes one mocked credential broker answer the same way on the typed `send()` and on the
 * deprecated parameter-list `request()`.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Support;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * The broker the tests mock is the installed OpenRegister's class, which has `send()` on a
 * current release and only `request()` on an older one. The code under test picks one of the
 * two, so a double answers on both.
 */
final class BrokerDouble {
	/**
	 * Answer every call with what the callback returns, whichever form the caller used.
	 *
	 * @param MockObject $broker The mocked broker.
	 * @param callable   $answer Takes the `request()` arguments: credentialId, appId, method,
	 *                           path, headers, body, actingUserId.
	 *
	 * @return void
	 */
	public static function answer(MockObject $broker, callable $answer): void {
		$broker->method('request')->willReturnCallback($answer);
		if (method_exists(object_or_class: $broker, method: 'send') === false) {
			return;
		}

		$broker->method('send')->willReturnCallback(
			static fn (object $caller, object $call): mixed => $answer(
				$caller->credentialId,
				$caller->appId,
				$call->method,
				$call->path,
				$call->headers,
				$call->body,
				$caller->actingUserId
			)
		);
	}//end answer()

	/**
	 * Make every call throw, whichever form the caller used.
	 *
	 * @param MockObject $broker  The mocked broker.
	 * @param Throwable  $failure What to throw.
	 *
	 * @return void
	 */
	public static function fail(MockObject $broker, Throwable $failure): void {
		$broker->method('request')->willThrowException($failure);
		if (method_exists(object_or_class: $broker, method: 'send') === true) {
			$broker->method('send')->willThrowException($failure);
		}
	}//end fail()
	/**
	 * Answer every call with the same reply, whichever form the caller used.
	 *
	 * @param MockObject $broker The mocked broker.
	 * @param mixed      $reply  What every call returns.
	 *
	 * @return void
	 */
	public static function reply(MockObject $broker, mixed $reply): void {
		self::answer(broker: $broker, answer: static fn (): mixed => $reply);
	}//end reply()

	/**
	 * Fail the test when the broker is called in either form.
	 *
	 * @param MockObject $broker  The mocked broker.
	 * @param TestCase   $testCase The test, for its `never()` matcher.
	 *
	 * @return void
	 */
	public static function neverCalled(MockObject $broker, TestCase $testCase): void {
		$broker->expects($testCase->never())->method('request');
		if (method_exists(object_or_class: $broker, method: 'send') === true) {
			$broker->expects($testCase->never())->method('send');
		}
	}//end neverCalled()
}//end class
