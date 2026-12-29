<?php

/**
 * Behavioural tests for BearerJsonPost.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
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

namespace OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter;

use OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The request options carry the bearer token and the body as JSON.
 */
#[CoversClass(\OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost::class)]
class BearerJsonPostPr5981Test extends TestCase {

	/**
	 * The token goes in the Authorization header, the body is JSON, the timeout is 10 seconds.
	 *
	 * @return void
	 */
	public function testOptionsCarryTokenJsonBodyAndTimeout(): void {
		$options = (new BearerJsonPost(token: 's3cret'))->options(['to' => '+31612345678', 'n' => 2]);

		$this->assertSame('Bearer s3cret', $options['headers']['Authorization']);
		$this->assertSame('application/json', $options['headers']['Content-Type']);
		$this->assertSame('{"to":"+31612345678","n":2}', $options['body']);
		$this->assertSame(10, $options['timeout']);
	}

	/**
	 * An empty body encodes as an empty JSON list, and each call uses its own token.
	 *
	 * @return void
	 */
	public function testEmptyBodyAndSeparateTokens(): void {
		$first = (new BearerJsonPost(token: 'a'))->options([]);
		$second = (new BearerJsonPost(token: 'b'))->options([]);

		$this->assertSame('[]', $first['body']);
		$this->assertSame('Bearer a', $first['headers']['Authorization']);
		$this->assertSame('Bearer b', $second['headers']['Authorization']);
	}
}
