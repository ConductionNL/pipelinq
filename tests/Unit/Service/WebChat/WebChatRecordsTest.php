<?php

/**
 * Unit tests for WebChatRecords.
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

use OCA\Pipelinq\Service\WebChat\WebChatAccess;
use OCA\Pipelinq\Service\WebChat\WebChatMessages;
use OCA\Pipelinq\Service\WebChat\WebChatRecords;
use OCA\Pipelinq\Service\WebChat\WebChatStore;
use OCA\Pipelinq\Service\WebChat\WebChatWindow;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The record seams of the web chat travel together, each as given.
 */
#[CoversClass(\OCA\Pipelinq\Service\WebChat\WebChatRecords::class)]
class WebChatRecordsTest extends TestCase {

	/**
	 * Each seam is exposed as the one it was built with.
	 *
	 * @return void
	 */
	public function testEachSeamIsKeptAsGiven(): void {
		$store    = $this->createMock(WebChatStore::class);
		$messages = $this->createMock(WebChatMessages::class);
		$access   = $this->createMock(WebChatAccess::class);
		$window   = $this->createMock(WebChatWindow::class);

		$records = new WebChatRecords(store: $store, messages: $messages, access: $access, window: $window);

		$this->assertSame($store, $records->store);
		$this->assertSame($messages, $records->messages);
		$this->assertSame($access, $records->access);
		$this->assertSame($window, $records->window);
	}//end testEachSeamIsKeptAsGiven()
}//end class
