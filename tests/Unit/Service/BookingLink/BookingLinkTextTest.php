<?php

/**
 * Unit tests for BookingLinkText.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\BookingLink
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

namespace OCA\Pipelinq\Tests\Unit\Service\BookingLink;

use OCA\Pipelinq\Service\BookingLink\BookingLinkText;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * How a booked meeting takes place is said per channel.
 */
#[CoversClass(\OCA\Pipelinq\Service\BookingLink\BookingLinkText::class)]
class BookingLinkTextTest extends TestCase {

	/**
	 * Each known channel has its own translated line; an unknown one is not said.
	 *
	 * @return void
	 */
	public function testHowEachChannelIsSaid(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);
		$text = new BookingLinkText($l10n);

		$this->assertSame('NL:How: phone call', $text->how('phone'));
		$this->assertSame('NL:How: video call', $text->how('video'));
		$this->assertSame('NL:How: at the desk', $text->how('desk'));
		$this->assertSame('', $text->how('carrier pigeon'));
	}//end testHowEachChannelIsSaid()
}//end class
