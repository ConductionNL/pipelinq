<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/kcc-agent-panel/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\OpenRegister\Contract\IdentifierMatchInterface;
use OCA\Pipelinq\Service\Calls\ElsewhereResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

require_once __DIR__ . '/../../../Stubs/Contract/IdentifierMatchInterface.php';

/**
 * The "Elsewhere" matches: which numbers are asked for, and what of an answer is kept.
 *
 * @covers \OCA\Pipelinq\Service\Calls\ElsewhereResolver
 */
class ElsewhereResolverTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * A resolver over a container that holds the given seam, or none.
	 *
	 * @param IdentifierMatchInterface|null $seam The identifier match.
	 *
	 * @return ElsewhereResolver
	 */
	private function resolver(?IdentifierMatchInterface $seam): ElsewhereResolver {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($seam !== null);
		$container->method('get')->willReturn($seam);
		return new ElsewhereResolver($container, new NullLogger());
	}

	public function testThePhoneAndEveryIdentifierAreAskedForAcrossRequesterAndCustomer(): void {
		$asked = [];
		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturnCallback(
			function (string $kind, string $value, array $kinds) use (&$asked): array {
				$asked[] = [$kind, $value, $kinds];
				return [];
			}
		);

		$this->resolver($seam)->elsewhere('+31612345678', [['kind' => 'bsn', 'value' => '999993653']]);

		$this->assertSame(
			[
				['bsn', '999993653', ElsewhereResolver::KINDS],
				['phone', '+31612345678', ElsewhereResolver::KINDS],
			],
			$asked
		);
	}

	public function testAMatchKeepsWhereItLivesAndItsNameOnly(): void {
		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturn(
			[['app' => 'dossiq', 'register' => 'dossiq', 'schema' => 'brp-person', 'id' => self::UUID, 'displayName' => "Anna\x07 de Vries", 'citizenServiceNumber' => '999993653']]
		);

		$matches = $this->resolver($seam)->elsewhere('', [['kind' => 'bsn', 'value' => '999993653']]);

		$this->assertSame([['app' => 'dossiq', 'register' => 'dossiq', 'schema' => 'brp-person', 'id' => self::UUID, 'name' => 'Anna de Vries']], $matches);
		$this->assertStringNotContainsString('999993653', (string)json_encode($matches));
	}

	public function testTheSameRowFoundTwiceIsOneMatchAndPipelinqsOwnRowsAreLeftOut(): void {
		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturn(
			[
				['app' => 'dossiq', 'register' => 'r', 'schema' => 's', 'id' => self::UUID, 'displayName' => 'Anna'],
				['app' => 'pipelinq', 'register' => 'pipelinq', 'schema' => 'client', 'id' => 'c-1', 'displayName' => 'Anna'],
				['app' => '', 'id' => 'x'],
				['app' => 'shillinq', 'id' => ''],
				'not a row',
			]
		);

		$matches = $this->resolver($seam)->elsewhere('+31612345678', [['kind' => 'bsn', 'value' => '999993653']]);

		$this->assertCount(1, $matches);
		$this->assertSame('dossiq', $matches[0]['app']);
	}

	public function testAtMostTenMatchesAreKept(): void {
		$rows = [];
		for ($i = 0; $i < 15; $i++) {
			$rows[] = ['app' => 'dossiq', 'register' => 'r', 'schema' => 's', 'id' => 'id-' . $i, 'displayName' => 'n'];
		}

		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturn($rows);

		$this->assertCount(10, $this->resolver($seam)->elsewhere('+31612345678', []));
	}

	public function testWithoutTheSeamOrANumberNothingIsAsked(): void {
		$this->assertSame([], $this->resolver(null)->elsewhere('+31612345678', [['kind' => 'bsn', 'value' => '999993653']]));

		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->expects($this->never())->method('findByIdentifier');
		$this->assertSame([], $this->resolver($seam)->elsewhere('', []));
	}

	public function testAFailingMatchAnswersNoMatchForThatNumber(): void {
		$seam = $this->createMock(IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturnCallback(
			static function (string $kind): array {
				if ($kind === 'bsn') {
					throw new RuntimeException('down');
				}

				return [['app' => 'shillinq', 'register' => 'r', 'schema' => 'customer', 'id' => 'k-1', 'displayName' => 'Bakkerij']];
			}
		);

		$matches = $this->resolver($seam)->elsewhere('+31612345678', [['kind' => 'bsn', 'value' => '999993653']]);

		$this->assertSame(['shillinq'], array_column($matches, 'app'));
	}

	public function testTheIdentifiersOfAResolvedParty(): void {
		$caller = [
			'naam' => 'Sanne de Vries',
			'partijIdentificatoren' => [
				['partijIdentificator' => ['codeSoortObjectId' => 'bsn', 'objectId' => '999993653']],
				['partijIdentificator' => ['codeSoortObjectId' => 'kvk_nummer', 'objectId' => '12345678']],
				['partijIdentificator' => ['codeSoortObjectId' => 'vestigingsnummer', 'objectId' => '000012345678']],
				['partijIdentificator' => ['codeSoortObjectId' => 'rsin', 'objectId' => '123456789']],
				['objectId' => '123456782'],
				['objectId' => '87654321'],
				['objectId' => '12-34'],
				['objectId' => 123456782],
				['objectId' => '999993653', 'codeSoortObjectId' => 'BSN'],
				'garbage',
			],
		];

		$this->assertSame(
			[
				['kind' => 'bsn', 'value' => '999993653'],
				['kind' => 'kvk', 'value' => '12345678'],
				['kind' => 'bsn', 'value' => '123456782'],
				['kind' => 'kvk', 'value' => '87654321'],
			],
			ElsewhereResolver::identifiersOf($caller)
		);
	}

	public function testNoPartyHasNoIdentifiers(): void {
		$this->assertSame([], ElsewhereResolver::identifiersOf(null));
		$this->assertSame([], ElsewhereResolver::identifiersOf(['naam' => 'x']));
		$this->assertSame([], ElsewhereResolver::identifiersOf(['partijIdentificatoren' => 'nope']));
	}
}
