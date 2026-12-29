<?php

/**
 * Unit tests for LogiusPost.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\LogiusPost;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LogiusPost.
 */
class LogiusPostTest extends TestCase {

	/**
	 * A post keeps the endpoint and the nested message body exactly as given.
	 *
	 * @return void
	 */
	public function testKeepsTheEndpointAndTheBody(): void {
		$body = ['onderwerp' => 'Uw vergunning', 'bijlagen' => [['naam' => 'brief.pdf']]];

		$post = new LogiusPost(endpoint: 'https://bbk.example/berichten', body: $body);

		$this->assertSame('https://bbk.example/berichten', $post->endpoint);
		$this->assertSame($body, $post->body);
		$this->assertSame('brief.pdf', $post->body['bijlagen'][0]['naam']);
	}//end testKeepsTheEndpointAndTheBody()
}//end class
