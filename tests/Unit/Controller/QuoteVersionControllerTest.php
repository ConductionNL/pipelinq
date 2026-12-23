<?php

/**
 * Tests for QuoteVersionController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-quote-lifecycle-management-enterprise
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Controller;

use OCA\Pipelinq\Controller\QuoteVersionController;
use OCA\Pipelinq\Kernel\Contracts\CallerObjectReaderInterface;
use OCA\Pipelinq\Lifecycle\ObjectOwnerAccessPolicy;
use OCA\Pipelinq\Service\Quote\QuoteLeadAccess;
use OCA\Pipelinq\Service\Quote\QuoteNewVersion;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * POST /api/quotes/{id}/version: a sent quote gets a new draft version.
 */
class QuoteVersionControllerTest extends TestCase {

	/**
	 * The controller over these objects, signed in as alice when $signedIn.
	 *
	 * @param array<string, array<string, mixed>> $objects  The quotes and leads by id.
	 * @param QuoteNewVersion|null                $versions The new-version double.
	 * @param bool                                $signedIn Whether alice is signed in.
	 *
	 * @return QuoteVersionController
	 */
	private function controller(array $objects, ?QuoteNewVersion $versions=null, bool $signedIn=true): QuoteVersionController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(($signedIn === true ? $user : null));

		$reader = $this->createMock(CallerObjectReaderInterface::class);
		$reader->method('read')->willReturnCallback(static fn (string $id, string $schemaKey): ?array => ($objects[$id] ?? null));
		$policy = $this->createMock(ObjectOwnerAccessPolicy::class);
		$policy->method('mayAccess')->willReturnCallback(
			static fn (string $uid, array $object, string $ownerField): bool => ($object[$ownerField] ?? '') === $uid
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route, array $args): string => '/'.$args['path']);

		return new QuoteVersionController(
			$this->createMock(IRequest::class),
			$session,
			$reader,
			new QuoteLeadAccess($reader, $policy),
			($versions ?? $this->createMock(QuoteNewVersion::class)),
			$urls
		);
	}//end controller()

	/**
	 * A sent quote on the caller's lead gets a new version with its page.
	 *
	 * @return void
	 */
	public function testASentQuoteGetsANewDraftVersion(): void {
		$versions = $this->createMock(QuoteNewVersion::class);
		$versions->expects(self::once())->method('create')
			->with('q-1', ['status' => 'sent', 'lead' => 'l-1'])
			->willReturn(['id' => 'q-2', 'version' => 2]);

		$response = $this->controller(['q-1' => ['status' => 'sent', 'lead' => 'l-1'], 'l-1' => ['assignee' => 'alice']], $versions)->create('q-1');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['id' => 'q-2', 'version' => 2, 'url' => '/quotes/q-2'], $response->getData());
	}//end testASentQuoteGetsANewDraftVersion()

	/**
	 * No user answers 401; a missing quote or another user's lead answers 404.
	 *
	 * @return void
	 */
	public function testRefusesWithoutAccess(): void {
		$objects = ['q-1' => ['status' => 'sent', 'lead' => 'l-1'], 'l-1' => ['assignee' => 'bob']];

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller($objects, null, false)->create('q-1')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller($objects)->create('q-1')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller($objects)->create('q-9')->getStatus());
	}//end testRefusesWithoutAccess()

	/**
	 * A draft is edited, not versioned (409).
	 *
	 * @return void
	 */
	public function testADraftIsNotVersioned(): void {
		$versions = $this->createMock(QuoteNewVersion::class);
		$versions->expects(self::never())->method('create');

		$response = $this->controller(['q-1' => ['status' => 'draft']], $versions)->create('q-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['message' => 'A draft quote is edited, not versioned.'], $response->getData());
	}//end testADraftIsNotVersioned()

	/**
	 * A failed write answers 500 with its reason.
	 *
	 * @return void
	 */
	public function testAFailedWriteAnswers500(): void {
		$versions = $this->createMock(QuoteNewVersion::class);
		$versions->method('create')->willThrowException(new RuntimeException('Register not set up'));

		$response = $this->controller(['q-1' => ['status' => 'accepted']], $versions)->create('q-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'Register not set up'], $response->getData());
	}//end testAFailedWriteAnswers500()
}//end class
