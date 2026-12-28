<?php

/**
 * Unit tests for BearerJsonPost: the request options an adapter sends.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BearerJsonPost.
 *
 * @covers \OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost
 */
class BearerJsonPostPr6031Test extends TestCase {

	/**
	 * The options carry the bearer token, a JSON content type and the encoded body.
	 *
	 * @return void
	 */
	public function testOptionsCarryTokenAndEncodedBody(): void {
		$options = (new BearerJsonPost(token: 's3cret'))->options(body: ['to' => '+31612345678', 'text' => 'Hallo "wereld"']);

		$this->assertSame('Bearer s3cret', $options['headers']['Authorization']);
		$this->assertSame('application/json', $options['headers']['Content-Type']);
		$this->assertSame(10, $options['timeout']);
		$this->assertSame(['to' => '+31612345678', 'text' => 'Hallo "wereld"'], json_decode($options['body'], true));
	}//end testOptionsCarryTokenAndEncodedBody()

	/**
	 * An empty body is sent as an empty JSON list, and a different token gives a different header.
	 *
	 * @return void
	 */
	public function testEmptyBodyAndOtherToken(): void {
		$options = (new BearerJsonPost(token: 'other'))->options(body: []);

		$this->assertSame('[]', $options['body']);
		$this->assertSame('Bearer other', $options['headers']['Authorization']);
	}//end testEmptyBodyAndOtherToken()
}//end class
