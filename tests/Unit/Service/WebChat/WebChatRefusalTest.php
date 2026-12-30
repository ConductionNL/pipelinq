<?php

/**
 * Unit tests for WebChatRefusal.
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

use OCA\Pipelinq\Service\WebChat\WebChatRefusal;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A refusal carries the message the window may show and its HTTP status.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatRefusal::class)]
class WebChatRefusalTest extends TestCase {

	/**
	 * Without a status the refusal answers 400.
	 *
	 * @return void
	 */
	public function testDefaultsToBadRequest(): void {
		$refusal = new WebChatRefusal('The chat is closed.');

		$this->assertSame('The chat is closed.', $refusal->getMessage());
		$this->assertSame(400, $refusal->getStatus());
	}//end testDefaultsToBadRequest()

	/**
	 * A given status is kept.
	 *
	 * @return void
	 */
	public function testKeepsTheGivenStatus(): void {
		$this->assertSame(429, (new WebChatRefusal('Slow down.', 429))->getStatus());
	}//end testKeepsTheGivenStatus()
}//end class
