<?php

/**
 * Golden tests for HaalCentraalClient: the lookup through integriq's source
 * over the BRP leaf, and the failed lookup when the source cannot answer,
 * pinned call by call.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md
 * @spec openspec/changes/pipelinq-brp-via-or-leaf/specs/brp-lookup/spec.md
 * @spec openspec/changes/archive/2026-11-28-brp-monitor-moves-to-integriq/specs/brp-lookup/spec.md#requirement-brp-person-lookup-goes-through-integriq-only
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use ArrayObject;
use OCA\Pipelinq\Service\BsnValidationService;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProviderInterface;
use OCA\Pipelinq\Service\HaalCentraalClient;
use OCA\Pipelinq\Service\HaalCentraalException;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every allowed and refused outcome of lookupPersoon().
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-003
 */
class HaalCentraalClientGoldenTest extends TestCase {
	/**
	 * The BSN asked for.
	 *
	 * @var string
	 */
	private const BSN = '123456782';

	/**
	 * Every HTTP call and log line, in order.
	 *
	 * @var ArrayObject<int, array<int, mixed>>
	 */
	private ArrayObject $calls;

	/**
	 * Set up the call log.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->calls = new ArrayObject();
	}//end setUp()

	/**
	 * The leaf answers 200 with a person: the person comes back stamped with
	 * the leaf's meta, one success line is logged and nothing else is called.
	 *
	 * @return void
	 */
	public function testLeafPersonIsStampedFromItsMeta(): void {
		$leaf = ['results' => [$this->raw(bsn: '999999990'), $this->raw(bsn: self::BSN)], 'meta' => ['correlationId' => 42, 'durationMs' => '17', 'status' => 203]];
		$person = $this->client(leaf: $leaf)->lookupPersoon(self::BSN);

		$this->assertSame('P' . self::BSN, $person['givenNames']);
		$this->assertSame('42', $person['_correlationId']);
		$this->assertSame(17, $person['_responseDurationMs']);
		$this->assertSame(203, $person['_responseStatus']);
		$this->assertSame(
			[
				['lookupByBsn', self::BSN],
				['info', 'BRP OR leaf lookup succeeded', ['bsn' => $this->masked(), 'correlationId' => '42', 'duration_ms' => 17, 'source' => 'openregister-leaf']],
			],
			$this->calls->getArrayCopy()
		);
	}//end testLeafPersonIsStampedFromItsMeta()

	/**
	 * Without meta the stamps default; without a person carrying the BSN the
	 * first result is read.
	 *
	 * @return void
	 */
	public function testLeafWithoutMetaDefaultsTheStamps(): void {
		$person = $this->client(leaf: ['results' => [$this->raw(bsn: '999999990')], 'meta' => 'flat'])->lookupPersoon(self::BSN);

		$this->assertSame('P999999990', $person['givenNames']);
		$this->assertNull($person['_correlationId']);
		$this->assertSame(0, $person['_responseDurationMs']);
		$this->assertSame(200, $person['_responseStatus']);
	}//end testLeafWithoutMetaDefaultsTheStamps()

	/**
	 * The leaf answers 200 without a person: not found, no legacy call.
	 *
	 * @return void
	 */
	public function testLeafWithoutPersonIsNotFound(): void {
		$this->assertNull(actual: $this->client(leaf: ['results' => []])->lookupPersoon(self::BSN));
		$this->assertSame(expected: ['lookupByBsn'], actual: array_column($this->calls->getArrayCopy(), 0));
	}//end testLeafWithoutPersonIsNotFound()

	/**
	 * Every unusable leaf answer fails the lookup with the message that names
	 * integriq; nothing is posted to Haal Centraal.
	 *
	 * @param array<string, mixed>|null $leaf The leaf answer, null to throw.
	 *
	 * @return void
	 */
	#[DataProvider('unusableLeafProvider')]
	public function testUnusableLeafFailsTheLookup(?array $leaf): void {
		try {
			$this->client(leaf: $leaf)->lookupPersoon(self::BSN, 'req-7');
			$this->fail(message: 'a lookup without a working source must fail');
		} catch (HaalCentraalException $e) {
			$this->assertSame(expected: HaalCentraalClient::NO_SOURCE_MESSAGE, actual: $e->getMessage());
			$this->assertSame(503, $e->getCode());
		}

		$expected = [['lookupByBsn', self::BSN]];
		if ($leaf === null) {
			$expected[] = ['debug', 'BRP leaf unavailable', ['bsn' => $this->masked(), 'error' => 'leaf down']];
		}

		if (($leaf['unavailable'] ?? false) === true) {
			$expected[] = ['debug', 'BRP leaf unavailable', ['bsn' => $this->masked(), 'cause' => 'upstream-error']];
		}

		$expected[] = ['warning', 'BRP lookup failed: no working integriq source', ['bsn' => $this->masked(), 'requestId' => 'req-7']];

		$this->assertSame(expected: $expected, actual: $this->calls->getArrayCopy());
	}//end testUnusableLeafFailsTheLookup()

	/**
	 * The unusable leaf answers.
	 *
	 * @return array<string, array{0: array{0: int, 1: mixed}|null}>
	 */
	public static function unusableLeafProvider(): array {
		return [
			'leaf throws' => [null],
			'source unavailable' => [['unavailable' => true, 'cause' => 'upstream-error', 'results' => [], 'total' => 0]],
			'no results' => [['total' => 0]],
			'results not a list' => [['results' => 'x']],
			'first result not a person' => [['results' => ['x']]],
		];
	}//end unusableLeafProvider()

	/**
	 * The masked BSN the client logs.
	 *
	 * @return string
	 */
	private function masked(): string {
		return BsnValidationService::mask(self::BSN);
	}//end masked()

	/**
	 * A raw HaalCentraal person.
	 *
	 * @param string $bsn The person's BSN.
	 *
	 * @return array<string, mixed>
	 */
	private function raw(string $bsn): array {
		return ['burgerservicenummer' => $bsn, 'name' => ['givenNames' => 'P' . $bsn, 'surname' => 'Jansen'], 'gender' => ['code' => 'M']];
	}//end raw()

	/**
	 * Build the client over recording doubles.
	 *
	 * @param array<string, mixed>|null $leaf What OpenRegister's BRP leaf answers, null to throw.
	 *
	 * @return HaalCentraalClient
	 */
	private function client(?array $leaf): HaalCentraalClient {
		$calls = $this->calls;
		$provider = $this->createMock(originalClassName: BrpPersonProviderInterface::class);
		$provider->method('lookupByBsn')->willReturnCallback(
			static function (string $bsn) use ($calls, $leaf): array {
				$calls[] = ['lookupByBsn', $bsn];
				if ($leaf === null) {
					throw new RuntimeException('leaf down');
				}

				return $leaf;
			}
		);

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				static function (string $message, array $context = []) use ($calls, $level): void {
					$calls[] = [$level, $message, $context];
				}
			);
		}

		return new HaalCentraalClient(brpProvider: $provider, logger: $logger, appManager: $appManager);
	}//end client()
}//end class
