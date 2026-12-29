<?php

/**
 * The refund reasons seeded on a fresh install are imported once.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.pipelinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/archive/2026-05-31-pos-refund-return/tasks.md#8.8
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use OCA\Pipelinq\Service\ConfigFileLoaderService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * OpenRegister matches seed objects on their slug, so a second import of the same
 * register changes nothing as long as every refund reason has one unique slug
 * and one unique code.
 */
#[CoversClass(\OCA\Pipelinq\Service\ConfigFileLoaderService::class)]
#[UsesClass(\OCA\Pipelinq\Service\ConfigFragmentValue::class)]
class RefundSeedDataTest extends TestCase {

	/**
	 * The refund reason objects of the register as the import composes it.
	 *
	 * @return array<int, array<string, mixed>> The seeded refund reasons.
	 */
	private function seededReasons(): array {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 3));

		$register = (new ConfigFileLoaderService($appManager))->loadConfigurationFile();
		$objects = ($register['components']['objects'] ?? []);
		$this->assertIsArray($objects, 'The register holds no seed objects.');

		return array_values(
			array_filter(
				$objects,
				static fn (array $object): bool => (($object['@self']['schema'] ?? '') === 'refundReason')
			)
		);
	}//end seededReasons()

	/**
	 * The six standard reasons are seeded, each in the pipelinq register.
	 *
	 * @return void
	 */
	public function testTheStandardReasonsAreSeeded(): void {
		$reasons = $this->seededReasons();

		$this->assertSame(
			['DAMAGED', 'ERROR', 'EXPIRED', 'OTHER', 'UNWANTED', 'WRONG'],
			$this->sorted(array_column($reasons, 'code'))
		);
		foreach ($reasons as $reason) {
			$this->assertSame('pipelinq', $reason['@self']['register']);
			$this->assertTrue($reason['isActive']);
		}
	}//end testTheStandardReasonsAreSeeded()

	/**
	 * Every reason has its own slug, so importing twice matches the same objects.
	 *
	 * @return void
	 */
	public function testEveryReasonHasOneUniqueSlug(): void {
		$slugs = array_map(
			static fn (array $reason): string => (string)($reason['@self']['slug'] ?? ''),
			$this->seededReasons()
		);

		$this->assertNotContains('', $slugs, 'A refund reason has no slug.');
		$this->assertSame(count($slugs), count(array_unique($slugs)), 'Two refund reasons share a slug.');
	}//end testEveryReasonHasOneUniqueSlug()

	/**
	 * No two reasons share a code, so the refund form lists each reason once.
	 *
	 * @return void
	 */
	public function testEveryReasonHasOneUniqueCode(): void {
		$codes = array_column($this->seededReasons(), 'code');

		$this->assertSame(count($codes), count(array_unique($codes)), 'Two refund reasons share a code.');
	}//end testEveryReasonHasOneUniqueCode()

	/**
	 * Sort a list of strings.
	 *
	 * @param array<int, mixed> $values The values.
	 *
	 * @return array<int, mixed> The sorted values.
	 */
	private function sorted(array $values): array {
		sort($values);

		return $values;
	}//end sorted()
}//end class
