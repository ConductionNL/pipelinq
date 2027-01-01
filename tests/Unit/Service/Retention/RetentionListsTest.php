<?php

/**
 * Unit tests for the retention review list.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://pipelinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Retention;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\Pipelinq\Kernel\Contracts\RegisterResolverServiceInterface;
use OCA\Pipelinq\Service\Retention\RetentionLists;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/platform-client-retention/specs/client-retention/spec.md
 */
#[CoversClass(RetentionLists::class)]
class RetentionListsTest extends TestCase {
	private DestructionListRepositoryInterface&MockObject $lists;

	private DestructionReviewServiceInterface&MockObject $reviews;

	private ObjectServiceInterface&MockObject $objects;

	private RetentionLists $service;

	protected function setUp(): void {
		$this->lists   = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$config        = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['client_schema' => '11', 'contact_schema' => '12', 'ticket_schema' => '21', 'lead_schema' => '22'][$key] ?? $default
		);

		$register = $this->createMock(RegisterResolverServiceInterface::class);
		$register->method('resolve')->willReturn('5');

		$this->service = new RetentionLists($this->lists, $this->reviews, $this->objects, $config, $register);
	}

	private function list(string $uuid, array $data): ObjectEntity&MockObject {
		$list = $this->createMock(ObjectEntity::class);
		$list->method('getUuid')->willReturn($uuid);
		$list->method('getObject')->willReturn($data);

		return $list;
	}

	public function testOneRowPerListThatHoldsClientsOrContactsNewestFirst(): void {
		$old   = $this->list('l-old', ['status' => 'approved', 'createdAt' => '2026-10-01T00:00:00+00:00', 'entries' => 'old']);
		$new   = $this->list('l-new', ['status' => 'in_review', 'createdAt' => '2026-12-01T00:00:00+00:00', 'entries' => 'new']);
		$other = $this->list('l-other', ['status' => 'in_review', 'createdAt' => '2026-11-01T00:00:00+00:00', 'entries' => 'other']);
		$this->lists->method('findLists')->willReturn([$old, $new, $other]);
		$this->reviews->method('entries')->willReturnCallback(
			static fn (array $listData): array => match ($listData['entries']) {
				'old' => [['schema' => 'contact', 'uuid' => 'p1']],
				'new' => [['schema' => '11', 'uuid' => 'c1'], ['schema' => 'client', 'uuid' => 'c2'], ['schema' => '12', 'uuid' => 'p2']],
				default => [['schema' => 'invoice', 'uuid' => 'i1']],
			}
		);
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ([$config['filters']['register'], $config['filters']['schema']]) {
				['5', '21'] => [1, 2, 3],
				['5', '22'] => [1],
				default => [],
			}
		);

		$rows = $this->service->rows();

		$this->assertSame(['l-new', 'l-old'], array_column($rows, 'id'));
		$this->assertSame(
			['id' => 'l-new', 'created' => '2026-12-01T00:00:00+00:00', 'status' => 'in_review', 'canDecide' => true, 'clients' => 2, 'contacts' => 1, 'tickets' => 6, 'leads' => 2],
			$rows[0]
		);
		$this->assertSame(false, $rows[1]['canDecide']);
		$this->assertSame(0, $rows[1]['tickets']);
	}

	public function testAFailedTicketCountReadsAsZero(): void {
		$this->lists->method('findLists')->willReturn([$this->list('l1', ['status' => 'awaiting_second_approval', 'entries' => 'x'])]);
		$this->reviews->method('entries')->willReturn([['schema' => 'client', 'uuid' => 'c1']]);
		$this->objects->method('findAll')->willThrowException(new \RuntimeException('down'));

		$rows = $this->service->rows();

		$this->assertSame(0, $rows[0]['tickets']);
		$this->assertTrue($rows[0]['canDecide']);
	}

	public function testWithoutARegisterNoTicketsOrLeadsAreCounted(): void {
		$register = $this->createMock(RegisterResolverServiceInterface::class);
		$register->method('resolve')->willReturn('');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ['ticket_schema' => '21', 'lead_schema' => '22'][$key] ?? $default
		);
		$service = new RetentionLists($this->lists, $this->reviews, $this->objects, $config, $register);
		$this->lists->method('findLists')->willReturn([$this->list('l1', ['status' => 'in_review', 'entries' => 'x'])]);
		$this->reviews->method('entries')->willReturn([['schema' => 'client', 'uuid' => 'c1']]);
		$this->objects->expects($this->never())->method('findAll');

		$rows = $service->rows();

		$this->assertSame(1, $rows[0]['clients']);
		$this->assertSame(0, $rows[0]['tickets']);
		$this->assertSame(0, $rows[0]['leads']);
	}

	public function testReportsWhetherOpenRegisterHasADestructionListRegister(): void {
		$this->lists->method('isConfigured')->willReturn(false);

		$this->assertFalse($this->service->isConfigured());
	}
}
