<?php

/**
 * Unit tests for the small run and record value objects of the publishing, adapter and commercial services.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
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

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\AccountPublishRun;
use OCA\Pipelinq\Service\AdapterAttempt;
use OCA\Pipelinq\Service\CommercialRecords;
use OCA\Pipelinq\Service\PublishingAccount;
use OCA\Pipelinq\Service\Social\SocialNetworkAdapter;
use OCA\Pipelinq\Service\Social\SocialPublishRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AccountPublishRun, AdapterAttempt and CommercialRecords.
 */
#[CoversClass(\OCA\Pipelinq\Service\AccountPublishRun::class)]
#[CoversClass(\OCA\Pipelinq\Service\AdapterAttempt::class)]
#[CoversClass(\OCA\Pipelinq\Service\CommercialRecords::class)]
#[UsesClass(\OCA\Pipelinq\Service\PublishingAccount::class)]
#[UsesClass(\OCA\Pipelinq\Service\Social\SocialPublishRequest::class)]
class RunValueObjectsTest extends TestCase {

	/**
	 * A publish run keeps its post and account and starts with no publication.
	 *
	 * @return void
	 */
	public function testPublishRunStartsWithoutPublication(): void {
		$account = new PublishingAccount(id: 'a1', row: ['name' => 'Acme']);
		$run = new AccountPublishRun(post: ['id' => 'p1'], account: $account);

		$this->assertSame(['id' => 'p1'], $run->post);
		$this->assertSame($account, $run->account);
		$this->assertSame([], $run->publication);

		$run->publication = ['status' => 'published'];
		$this->assertSame('published', $run->publication['status']);
	}//end testPublishRunStartsWithoutPublication()

	/**
	 * The post and account of a run cannot be replaced.
	 *
	 * @return void
	 */
	public function testPublishRunPostIsReadonly(): void {
		$run = new AccountPublishRun(post: [], account: new PublishingAccount(id: 'a1', row: null));

		$this->expectException(\Error::class);
		$run->post = ['x'];
	}//end testPublishRunPostIsReadonly()

	/**
	 * An adapter attempt pairs the adapter with the request it will send.
	 *
	 * @return void
	 */
	public function testAdapterAttemptPairsAdapterAndRequest(): void {
		$adapter = $this->createMock(SocialNetworkAdapter::class);
		$request = new SocialPublishRequest(network: 'mastodon', body: 'Hello');

		$attempt = new AdapterAttempt(adapter: $adapter, request: $request);

		$this->assertSame($adapter, $attempt->adapter);
		$this->assertSame($request, $attempt->request);
		$this->assertSame('mastodon', $attempt->request->network);
	}//end testAdapterAttemptPairsAdapterAndRequest()

	/**
	 * Commercial records keep the leads and purchase orders apart.
	 *
	 * @return void
	 */
	public function testCommercialRecordsKeepLeadsAndPosApart(): void {
		$records = new CommercialRecords(leads: [['id' => 'l1']], pos: [['id' => 'po1'], ['id' => 'po2']]);

		$this->assertCount(1, $records->leads);
		$this->assertCount(2, $records->pos);
		$this->assertSame('po2', $records->pos[1]['id']);
	}//end testCommercialRecordsKeepLeadsAndPosApart()
}//end class
