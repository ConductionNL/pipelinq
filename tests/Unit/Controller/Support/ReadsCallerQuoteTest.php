<?php

/**
 * Behavioural tests for the ReadsCallerQuote trait.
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
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Service\Quote\QuoteLeadAccess;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A quote is read only for a signed-in caller who may use its lead.
 */
#[CoversClass(\OCA\Pipelinq\Controller\Support\ReadsCallerQuote::class)]
class ReadsCallerQuoteTest extends TestCase {

	/**
	 * Read a quote as a caller.
	 *
	 * @param string|null          $uid   The caller's uid, or null when nobody is signed in.
	 * @param array<string,mixed>|null $quote The quote the register holds, or null for none.
	 * @param bool                 $may   Whether the caller may use the quote's lead.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function read(?string $uid, ?array $quote, bool $may): array|JSONResponse {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$reader = $this->createMock(originalClassName: CallerObjectReaderInterface::class);
		$reader->method('read')->willReturn($quote);
		$access = $this->createMock(originalClassName: QuoteLeadAccess::class);
		$access->method('mayUseLead')->willReturn($may);

		$host = new class($session, $reader, $access) {
			use ReadsCallerQuote;

			/**
			 * A host over the given collaborators.
			 *
			 * @param IUserSession                $userSession The session.
			 * @param CallerObjectReaderInterface $reader      The reader.
			 * @param QuoteLeadAccess             $leadAccess  The lead access.
			 */
			public function __construct(
				private readonly IUserSession $userSession,
				private readonly CallerObjectReaderInterface $reader,
				private readonly QuoteLeadAccess $leadAccess,
			) {
			}

			/**
			 * The quote of the caller.
			 *
			 * @param string $id The quote id.
			 *
			 * @return array<string, mixed>|JSONResponse
			 */
			public function run(string $id): array|JSONResponse {
				return $this->requireCallerQuote(id: $id);
			}
		};

		return $host->run(id: 'q-1');
	}//end read()

	/**
	 * A signed-in caller who may use the lead gets the quote.
	 *
	 * @return void
	 */
	public function testACallerWhoMayUseTheLeadGetsTheQuote(): void {
		$this->assertSame(expected: ['id' => 'q-1'], actual: $this->read(uid: 'sanne', quote: ['id' => 'q-1'], may: true));
	}//end testACallerWhoMayUseTheLeadGetsTheQuote()

	/**
	 * Nobody signed in is answered 401.
	 *
	 * @return void
	 */
	public function testNobodySignedInGets401(): void {
		$response = $this->read(uid: null, quote: ['id' => 'q-1'], may: true);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 401, actual: $response->getStatus());
	}//end testNobodySignedInGets401()

	/**
	 * A missing quote, and a quote whose lead the caller may not use, are both answered 404.
	 *
	 * @return void
	 */
	public function testAMissingOrForbiddenQuoteGets404(): void {
		$missing   = $this->read(uid: 'sanne', quote: null, may: true);
		$forbidden = $this->read(uid: 'sanne', quote: ['id' => 'q-1'], may: false);

		$this->assertSame(expected: 404, actual: $missing->getStatus());
		$this->assertSame(expected: 404, actual: $forbidden->getStatus());
		$this->assertSame(expected: ['message' => 'Quote not found'], actual: $forbidden->getData());
	}//end testAMissingOrForbiddenQuoteGets404()
}//end class
