<?php

/**
 * Unit tests for BearerJsonPost.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Cti\Adapter
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 */
class BearerJsonPostPr5965Test extends TestCase {

	/**
	 * The options carry the bearer token, a JSON content type and a ten second timeout.
	 *
	 * @return void
	 */
	public function testOptionsCarryBearerTokenJsonTypeAndTimeout(): void {
		$options = (new BearerJsonPost('s3cret'))->options(['to' => '+31612345678']);

		$this->assertSame('Bearer s3cret', $options['headers']['Authorization']);
		$this->assertSame('application/json', $options['headers']['Content-Type']);
		$this->assertSame(10, $options['timeout']);
	}//end testOptionsCarryBearerTokenJsonTypeAndTimeout()

	/**
	 * The body is the JSON encoding of the array given, and decodes back to it.
	 *
	 * @return void
	 */
	public function testBodyIsTheJsonOfTheGivenArray(): void {
		$body    = ['to' => '+31612345678', 'from' => ['ext' => 12]];
		$options = (new BearerJsonPost('t'))->options($body);

		$this->assertSame($body, json_decode($options['body'], true));
	}//end testBodyIsTheJsonOfTheGivenArray()

	/**
	 * Each instance keeps its own token.
	 *
	 * @return void
	 */
	public function testTwoInstancesKeepTheirOwnToken(): void {
		$a = (new BearerJsonPost('a'))->options([]);
		$b = (new BearerJsonPost('b'))->options([]);

		$this->assertSame('Bearer a', $a['headers']['Authorization']);
		$this->assertSame('Bearer b', $b['headers']['Authorization']);
	}//end testTwoInstancesKeepTheirOwnToken()
}//end class
