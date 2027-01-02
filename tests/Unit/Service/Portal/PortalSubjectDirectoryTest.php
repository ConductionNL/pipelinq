<?php

/**
 * PortalSubjectDirectory: a name binds to a subject only when exactly one account of the client bears it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Portal;

use OCA\Pipelinq\Service\Portal\PortalSubjectDirectory;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/portal-contract-signing/specs/portal-contribution/spec.md#requirement-a-contracts-named-signer-is-bound-to-a-portal-subject
 */
#[CoversClass(\OCA\Pipelinq\Service\Portal\PortalSubjectDirectory::class)]
class PortalSubjectDirectoryTest extends TestCase {

	/**
	 * @param array<int, array<string, mixed>> $rows
	 */
	private function directory(array $rows, bool $installed = true): PortalSubjectDirectory {
		$objects = new class($rows) {
			public ?array $config = null;

			public function __construct(private array $rows) {
			}

			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				$this->config = $config;
				return $this->rows;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([['OCA\\OpenRegister\\Service\\ObjectService', $objects]]);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnMap([['portaliq', $installed]]);

		return new PortalSubjectDirectory(container: $container, appManager: $apps, logger: $this->createMock(LoggerInterface::class));
	}

	private function account(string $name, string $subject, string $client = 'c1'): array {
		return ['displayName' => $name, 'subjectRef' => $subject, 'clientOrganisation' => $client];
	}

	public function testTheOneAccountThatBearsTheNameAnswersItsSubjectWithoutCaseOrSpace(): void {
		$directory = $this->directory([$this->account('Jan de Vries', 'subject-jan'), $this->account('Piet', 'subject-piet')]);

		$this->assertSame('subject-jan', $directory->subjectOf(clientRef: 'c1', name: '  jan DE vries '));
	}

	public function testTwoPeopleWithOneNameBindNobody(): void {
		$directory = $this->directory([$this->account('Jan', 'subject-1'), $this->account('Jan', 'subject-2')]);

		$this->assertSame('', $directory->subjectOf(clientRef: 'c1', name: 'Jan'));
	}

	public function testTheSamePersonOnTwoRowsStillBindsOne(): void {
		$directory = $this->directory([$this->account('Jan', 'subject-1'), $this->account('Jan', 'subject-1')]);

		$this->assertSame('subject-1', $directory->subjectOf(clientRef: 'c1', name: 'Jan'));
	}

	public function testAnAccountOfAnotherClientOrWithoutASubjectDoesNotCount(): void {
		$directory = $this->directory([$this->account('Jan', 'subject-other', 'c2'), $this->account('Jan', '')]);

		$this->assertSame('', $directory->subjectOf(clientRef: 'c1', name: 'Jan'));
	}

	public function testAnEmptyNameOrClientAnswersNothing(): void {
		$directory = $this->directory([$this->account('', 'subject-1')]);

		$this->assertSame('', $directory->subjectOf(clientRef: 'c1', name: ' '));
		$this->assertSame('', $directory->subjectOf(clientRef: '', name: 'Jan'));
	}

	public function testWithoutPortaliqNobodyIsBound(): void {
		$directory = $this->directory([$this->account('Jan', 'subject-1')], installed: false);

		$this->assertSame('', $directory->subjectOf(clientRef: 'c1', name: 'Jan'));
	}
}
