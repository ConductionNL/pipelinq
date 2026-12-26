<?php

/**
 * Behavioural tests for ReadsCallerQuote.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller\Support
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

namespace OCA\Pipelinq\Tests\Unit\Controller\Support;

use OCA\Pipelinq\Controller\Support\ReadsCallerQuote;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;

/**
 * A quote is returned only to a signed-in caller who may use its lead.
 *
 * @covers \OCA\Pipelinq\Controller\Support\ReadsCallerQuote
 */
class ReadsCallerQuoteTest extends TestCase {

	/**
	 * Build a host over a caller uid (null = signed out), the stored quote and the lead access answer.
	 *
	 * @param string|null $uid    The signed-in uid, or null.
	 * @param array|null  $quote  What the reader finds.
	 * @param bool        $access Whether the caller may use the lead.
	 *
	 * @return object A host exposing requireCallerQuote() as run().
	 */
	private function host(?string $uid, ?array $quote, bool $access): object {
		return new class($uid, $quote, $access) {
			use ReadsCallerQuote;

			public object $userSession;

			public object $reader;

			public object $leadAccess;

			public function __construct(?string $uid, ?array $quote, bool $access) {
				$user = $uid === null ? null : new class($uid) {
					public function __construct(private string $uid) {
					}

					public function getUID(): string {
						return $this->uid;
					}
				};
				$this->userSession = new class($user) {
					public function __construct(private ?object $user) {
					}

					public function getUser(): ?object {
						return $this->user;
					}
				};
				$this->reader = new class($quote) {
					public function __construct(private ?array $quote) {
					}

					public function read(string $id, string $schemaKey): ?array {
						return ($schemaKey === 'salesQuote_schema') ? $this->quote : null;
					}
				};
				$this->leadAccess = new class($access) {
					public function __construct(private bool $access) {
					}

					public function mayUseLead(string $uid, array $quote): bool {
						return $this->access;
					}
				};
			}

			public function run(string $id): array|JSONResponse {
				return $this->requireCallerQuote(id: $id);
			}
		};
	}//end host()

	/**
	 * A signed-out caller is refused with 401.
	 *
	 * @return void
	 */
	public function testSignedOutCallerGetsUnauthorized(): void {
		$result = $this->host(uid: null, quote: ['id' => 'q1'], access: true)->run(id: 'q1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
	}//end testSignedOutCallerGetsUnauthorized()

	/**
	 * A missing quote is a 404.
	 *
	 * @return void
	 */
	public function testMissingQuoteIsNotFound(): void {
		$result = $this->host(uid: 'u1', quote: null, access: true)->run(id: 'q1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_NOT_FOUND, $result->getStatus());
	}//end testMissingQuoteIsNotFound()

	/**
	 * A quote the caller may not use looks the same as a missing one.
	 *
	 * @return void
	 */
	public function testQuoteWithoutLeadAccessIsNotFound(): void {
		$result = $this->host(uid: 'u1', quote: ['id' => 'q1'], access: false)->run(id: 'q1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(Http::STATUS_NOT_FOUND, $result->getStatus());
		$this->assertSame(['message' => 'Quote not found'], $result->getData());
	}//end testQuoteWithoutLeadAccessIsNotFound()

	/**
	 * A permitted caller gets the quote itself.
	 *
	 * @return void
	 */
	public function testPermittedCallerGetsTheQuote(): void {
		$result = $this->host(uid: 'u1', quote: ['id' => 'q1'], access: true)->run(id: 'q1');

		$this->assertSame(['id' => 'q1'], $result);
	}//end testPermittedCallerGetsTheQuote()
}//end class
