<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Calls;

use OCA\OpenRegister\Contract\IdentifierMatchInterface;
use OCA\Pipelinq\Service\Calls\ElsewhereResolver;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/../../../Stubs/Contract/IdentifierMatchInterface.php';

/**
 * The "Elsewhere" matches: which numbers are asked for, and what of an answer is kept.
 *
 *
 * @spec openspec/specs/kcc-agent-panel/spec.md#requirement-a-call-event-is-mirrored-and-resolved-once
 */
#[CoversClass(\OCA\Pipelinq\Service\Calls\ElsewhereResolver::class)]
class ElsewhereResolverTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private const BSN = '999993653';

	private const PHONE = '+31612345678';

	/**
	 * A resolver over a container that holds the given seam, or none.
	 *
	 * @param IdentifierMatchInterface|null $seam The identifier match.
	 *
	 * @return ElsewhereResolver
	 */
	private function resolver(?IdentifierMatchInterface $seam): ElsewhereResolver {
		// Like pipelinq's real app container: has() is false for another app's
		// service, get() resolves it (measured live, NC 34 with OpenRegister).
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(false);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($seam ?? throw new \RuntimeException('No service ' . $id))
		);
		return new ElsewhereResolver(container: $container, logger: new NullLogger());
	}//end resolver()

	/**
	 * A seam that answers the given rows to every question.
	 *
	 * @param array<int, mixed> $rows The answer.
	 *
	 * @return IdentifierMatchInterface
	 */
	private function seamAnswering(array $rows): IdentifierMatchInterface {
		$seam = $this->createMock(originalClassName: IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturn($rows);
		return $seam;
	}//end seamAnswering()

	/**
	 * The BSN and the phone number are each asked for, across requester and customer.
	 *
	 * @return void
	 */
	public function testThePhoneAndEveryIdentifierAreAskedForAcrossRequesterAndCustomer(): void {
		$asked = [];
		$seam  = $this->createMock(originalClassName: IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturnCallback(
			function (string $kind, string $value, array $kinds, string $callingApp='') use (&$asked): array {
				$asked[] = [$kind, $value, $kinds, $callingApp];
				return [];
			}
		);

		$this->resolver(seam: $seam)->elsewhere(e164: self::PHONE, identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		// pipelinq names itself, so OpenRegister logs a BSN match against it.
		$expected = [
			['bsn', self::BSN, ElsewhereResolver::KINDS, 'pipelinq'],
			['phone', self::PHONE, ElsewhereResolver::KINDS, 'pipelinq'],
		];
		$this->assertSame(expected: $expected, actual: $asked);
	}//end testThePhoneAndEveryIdentifierAreAskedForAcrossRequesterAndCustomer()

	/**
	 * A match keeps where it lives and its name, without control characters, and never a number.
	 *
	 * @return void
	 */
	public function testAMatchKeepsWhereItLivesAndItsNameOnly(): void {
		$answer = [
			'app' => 'dossiq',
			'register' => 'dossiq',
			'schema' => 'brp-person',
			'id' => self::UUID,
			'displayName' => "Anna\x07 de Vries",
			'citizenServiceNumber' => self::BSN,
		];
		$seam   = $this->seamAnswering(rows: [$answer]);

		$matches = $this->resolver(seam: $seam)->elsewhere(e164: '', identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		$expected = [['app' => 'dossiq', 'register' => 'dossiq', 'schema' => 'brp-person', 'id' => self::UUID, 'name' => 'Anna de Vries']];
		$this->assertSame(expected: $expected, actual: $matches);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: (string)json_encode($matches));
	}//end testAMatchKeepsWhereItLivesAndItsNameOnly()

	/**
	 * The owning app's page OpenRegister answered is kept, so the panel opens that app's own page.
	 *
	 * @return void
	 */
	public function testTheOwningAppsPageIsKept(): void {
		$answer = self::answerWith(url: '/apps/dossiq/contacts/' . self::UUID);

		$matches = $this->resolver(seam: $this->seamAnswering(rows: [$answer]))
			->elsewhere(e164: '', identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		$this->assertSame(expected: '/apps/dossiq/contacts/' . self::UUID, actual: $matches[0]['url']);
	}//end testTheOwningAppsPageIsKept()

	/**
	 * A page on another host, with a scheme or with control characters is not kept; the match stays.
	 *
	 * @return void
	 */
	public function testAPageOffThisInstanceIsDropped(): void {
		$urls = ['https://evil.example/x', '//evil.example/x', '/apps/x' . "\n" . 'y', 'javascript:alert(1)', str_repeat('/a', 300)];
		foreach ($urls as $url) {
			$matches = $this->resolver(seam: $this->seamAnswering(rows: [self::answerWith(url: $url)]))
				->elsewhere(e164: '', identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

			$this->assertCount(expectedCount: 1, haystack: $matches);
			$this->assertArrayNotHasKey(key: 'url', array: $matches[0], message: $url);
		}
	}//end testAPageOffThisInstanceIsDropped()

	/**
	 * An identifier match answer for dossiq's requester row with this page.
	 *
	 * @param string $url The answered page.
	 *
	 * @return array<string, string>
	 */
	private static function answerWith(string $url): array {
		return [
			'app' => 'dossiq',
			'register' => 'dossiq',
			'schema' => 'brpPerson',
			'id' => self::UUID,
			'displayName' => 'Anna de Vries',
			'url' => $url,
		];
	}//end answerWith()

	/**
	 * The same row found twice is one match; pipelinq's own rows and rows without an app or id are left out.
	 *
	 * @return void
	 */
	public function testTheSameRowFoundTwiceIsOneMatchAndPipelinqsOwnRowsAreLeftOut(): void {
		$seam = $this->seamAnswering(
			rows: [
				['app' => 'dossiq', 'register' => 'r', 'schema' => 's', 'id' => self::UUID, 'displayName' => 'Anna'],
				['app' => 'pipelinq', 'register' => 'pipelinq', 'schema' => 'client', 'id' => 'c-1', 'displayName' => 'Anna'],
				['app' => '', 'id' => 'x'],
				['app' => 'shillinq', 'id' => ''],
				'not a row',
			]
		);

		$matches = $this->resolver(seam: $seam)->elsewhere(e164: self::PHONE, identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		$this->assertSame(expected: ['dossiq'], actual: array_column($matches, 'app'));
	}//end testTheSameRowFoundTwiceIsOneMatchAndPipelinqsOwnRowsAreLeftOut()

	/**
	 * At most ten matches are kept, the schema's bound.
	 *
	 * @return void
	 */
	public function testAtMostTenMatchesAreKept(): void {
		$rows = [];
		for ($i = 0; $i < 15; $i++) {
			$rows[] = ['app' => 'dossiq', 'register' => 'r', 'schema' => 's', 'id' => 'id-' . $i, 'displayName' => 'n'];
		}

		$matches = $this->resolver(seam: $this->seamAnswering(rows: $rows))->elsewhere(e164: self::PHONE, identifiers: []);

		$this->assertCount(expectedCount: 10, haystack: $matches);
	}//end testAtMostTenMatchesAreKept()

	/**
	 * Without the seam, or without any number, nothing is asked.
	 *
	 * @return void
	 */
	public function testWithoutTheSeamOrANumberNothingIsAsked(): void {
		$withoutSeam = $this->resolver(seam: null)->elsewhere(e164: self::PHONE, identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);
		$this->assertSame(expected: [], actual: $withoutSeam);

		$seam = $this->createMock(originalClassName: IdentifierMatchInterface::class);
		$seam->expects($this->never())->method('findByIdentifier');
		$this->assertSame(expected: [], actual: $this->resolver(seam: $seam)->elsewhere(e164: '', identifiers: []));
	}//end testWithoutTheSeamOrANumberNothingIsAsked()

	/**
	 * A failing match answers no match for that number only.
	 *
	 * @return void
	 */
	public function testAFailingMatchAnswersNoMatchForThatNumber(): void {
		$seam = $this->createMock(originalClassName: IdentifierMatchInterface::class);
		$seam->method('findByIdentifier')->willReturnCallback(
			static function (string $kind): array {
				if ($kind === 'bsn') {
					throw new RuntimeException('down');
				}

				return [['app' => 'shillinq', 'register' => 'r', 'schema' => 'customer', 'id' => 'k-1', 'displayName' => 'Bakkerij']];
			}
		);

		$matches = $this->resolver(seam: $seam)->elsewhere(e164: self::PHONE, identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		$this->assertSame(expected: ['shillinq'], actual: array_column($matches, 'app'));
	}//end testAFailingMatchAnswersNoMatchForThatNumber()

	/**
	 * A non-string or malformed name reads as no name; the match stays.
	 *
	 * @return void
	 */
	public function testANonStringOrMalformedNameIsBlank(): void {
		$rows = [
			['app' => 'dossiq', 'id' => 'id-1', 'displayName' => 42],
			['app' => 'dossiq', 'id' => 'id-2', 'displayName' => "Anna\xff"],
		];

		$matches = $this->resolver(seam: $this->seamAnswering(rows: $rows))
			->elsewhere(e164: '', identifiers: [['kind' => 'bsn', 'value' => self::BSN]]);

		$this->assertSame(['id-1', 'id-2'], array_column($matches, 'id'));
		$this->assertSame(['', ''], array_column($matches, 'name'));
	}//end testANonStringOrMalformedNameIsBlank()

	/**
	 * A service without findByIdentifier() is no seam: nothing is matched.
	 *
	 * @return void
	 */
	public function testAServiceWithoutTheMatchMethodMatchesNothing(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->atLeastOnce())->method('get')->willReturn(new \stdClass());
		$resolver = new ElsewhereResolver(container: $container, logger: new NullLogger());

		$this->assertSame([], $resolver->elsewhere(e164: self::PHONE, identifiers: [['kind' => 'bsn', 'value' => self::BSN]]));
	}//end testAServiceWithoutTheMatchMethodMatchesNothing()
}//end class
