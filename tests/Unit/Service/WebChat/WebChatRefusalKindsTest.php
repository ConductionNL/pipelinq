<?php

/**
 * Unit tests for the typed web chat refusals.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\WebChat
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\WebChat;

use OCA\Pipelinq\Service\WebChat\WebChatEnded;
use OCA\Pipelinq\Service\WebChat\WebChatInvalidInput;
use OCA\Pipelinq\Service\WebChat\WebChatNotFound;
use OCA\Pipelinq\Service\WebChat\WebChatRefusal;
use OCA\Pipelinq\Service\WebChat\WebChatUnavailable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each kind of refusal answers its own HTTP status and is still a WebChatRefusal.
 */
#[CoversClass(WebChatEnded::class)]
#[CoversClass(WebChatInvalidInput::class)]
#[CoversClass(WebChatNotFound::class)]
#[CoversClass(WebChatUnavailable::class)]
#[UsesClass(WebChatRefusal::class)]
class WebChatRefusalKindsTest extends TestCase {

	/**
	 * A chat that is not known answers 404 unless a status is given.
	 *
	 * @return void
	 */
	public function testANotFoundRefusalAnswers404OrTheGivenStatus(): void {
		$default = new WebChatNotFound(message: 'This chat is not known.');
		$forbidden = new WebChatNotFound(message: 'This chat is not known.', status: 403);

		$this->assertSame(expected: 404, actual: $default->getStatus());
		$this->assertSame(expected: 403, actual: $forbidden->getStatus());
		$this->assertSame(expected: 'This chat is not known.', actual: $default->getMessage());
	}//end testANotFoundRefusalAnswers404OrTheGivenStatus()

	/**
	 * A chat that cannot be served answers 503.
	 *
	 * @return void
	 */
	public function testAnUnavailableRefusalAnswers503(): void {
		$refusal = new WebChatUnavailable(message: 'The chat is not available right now.');

		$this->assertSame(expected: 503, actual: $refusal->getStatus());
		$this->assertSame(expected: 'The chat is not available right now.', actual: $refusal->getMessage());
	}//end testAnUnavailableRefusalAnswers503()

	/**
	 * Input the chat cannot take answers 400.
	 *
	 * @return void
	 */
	public function testAnInvalidInputRefusalAnswers400(): void {
		$refusal = new WebChatInvalidInput(message: 'Type a message first.');

		$this->assertSame(expected: 400, actual: $refusal->getStatus());
		$this->assertSame(expected: 'Type a message first.', actual: $refusal->getMessage());
	}//end testAnInvalidInputRefusalAnswers400()

	/**
	 * A chat that has ended answers 409 with its own message.
	 *
	 * @return void
	 */
	public function testAnEndedRefusalAnswers409(): void {
		$refusal = new WebChatEnded();

		$this->assertSame(expected: 409, actual: $refusal->getStatus());
		$this->assertSame(expected: 'This chat has ended.', actual: $refusal->getMessage());
	}//end testAnEndedRefusalAnswers409()

	/**
	 * Every kind is caught where a WebChatRefusal is caught.
	 *
	 * @return void
	 */
	public function testEveryKindIsAWebChatRefusal(): void {
		$kinds = [new WebChatEnded(), new WebChatInvalidInput(message: 'x'), new WebChatNotFound(message: 'x'), new WebChatUnavailable(message: 'x')];

		foreach ($kinds as $kind) {
			$this->assertInstanceOf(expected: WebChatRefusal::class, actual: $kind);
		}
	}//end testEveryKindIsAWebChatRefusal()
}//end class
