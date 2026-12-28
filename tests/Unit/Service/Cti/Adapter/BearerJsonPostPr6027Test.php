<?php

/**
 * Behavioural tests for BearerJsonPost.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\\Cti\\Adapter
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
use PHPUnit\Framework\TestCase;

/**
 * The request options carry the bearer token, a JSON content type and the encoded body.
 *
 * @covers \OCA\Pipelinq\Service\Cti\Adapter\BearerJsonPost
 */
class BearerJsonPostPr6027Test extends TestCase {

	/**
	 * The headers, body and timeout are built from the token and payload.
	 *
	 * @return void
	 */
	public function testOptionsCarryTokenAndEncodedBody(): void {
		$options = (new BearerJsonPost('abc123'))->options(['to' => '+31612345678', 'n' => 2]);

		$this->assertSame('Bearer abc123', $options['headers']['Authorization']);
		$this->assertSame('application/json', $options['headers']['Content-Type']);
		$this->assertSame(['to' => '+31612345678', 'n' => 2], json_decode($options['body'], true));
		$this->assertSame(10, $options['timeout']);
	}//end testOptionsCarryTokenAndEncodedBody()

	/**
	 * An empty payload is encoded as an empty JSON list.
	 *
	 * @return void
	 */
	public function testEmptyBodyIsEncoded(): void {
		$this->assertSame('[]', (new BearerJsonPost('t'))->options([])['body']);
	}//end testEmptyBodyIsEncoded()
}//end class
