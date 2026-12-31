<?php

/**
 * Unit tests for the AvgRequestMapping trait: an avgVerzoek mapped to a data subject request.
 *
 * @category Tests
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/pipelinq
 *
 * @spec exclude Mapping helper of the AVG migration, the migration's own spec carries the scenarios.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\AvgRequestMapping;
use PHPUnit\Framework\TestCase;

/**
 * The old avgVerzoek becomes a data subject request with its evidence, redactions and denial ground.
 */
class AvgRequestMappingTest extends TestCase {

	/**
	 * A host of the trait with the constant maps the trait expects.
	 *
	 * @return object The host, exposing the trait's methods publicly.
	 */
	private function host(): object {
		return new class () {
			use AvgRequestMapping;

			private const ARTICLE_TYPE = ['art-15-inzage' => 'access', 'art-17-wissing' => 'erasure'];
			private const STATUS_MAP = ['ingediend' => 'received', 'in-progress' => 'in-progress', 'gearchiveerd' => 'closed'];
			private const OUTCOME_TERMINAL_STATUS = ['toegekend' => 'fulfilled', 'geweigerd' => 'refused'];
			private const DENIAL_GROUND = ['art-23-lid-1-sub-f' => 'legal-exemption'];

			/**
			 * Call a method of the trait.
			 *
			 * @param string $method  The method.
			 * @param mixed  ...$args Its arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}

			/**
			 * Call a method that takes the case by reference.
			 *
			 * @param string $method  The method.
			 * @param array  $case    The case, changed in place.
			 * @param array  $request The request.
			 *
			 * @return array The case after the call.
			 */
			public function callOnCase(string $method, array $case, array $request): array {
				$this->$method($case, $request);
				return $case;
			}
		};
	}

	/**
	 * A completed request takes its terminal status from the outcome, a no-GDPR request is closed.
	 *
	 * @return void
	 */
	public function testMapStatus(): void {
		$host = $this->host();

		$this->assertSame('received', $host->call('mapStatus', ['status' => 'ingediend']));
		$this->assertSame('received', $host->call('mapStatus', ['status' => 'unknown']));
		$this->assertSame('fulfilled', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'toegekend']));
		$this->assertSame('closed', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'other']));
		$this->assertSame('closed', $host->call('mapStatus', ['status' => 'ingediend', 'artikel' => 'geen-avg']));
		$this->assertSame('refused', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'geweigerd']));
		$this->assertSame('closed', $host->call('mapStatus', ['status' => 'gearchiveerd']));
	}

	/**
	 * The subject is the contact when linked, otherwise the BSN, the name or unknown.
	 *
	 * @return void
	 */
	public function testSubjectIdentity(): void {
		$host = $this->host();

		$this->assertSame('C1', $host->call('subjectIdOf', ['verzoekerContact' => 'C1', 'verzoekerBsn' => '123']));
		$this->assertSame('123', $host->call('subjectIdOf', ['verzoekerBsn' => '123', 'verzoekerNaam' => 'Jan']));
		$this->assertSame('Jan', $host->call('subjectIdOf', ['verzoekerNaam' => 'Jan']));
		$this->assertSame('unknown', $host->call('subjectIdOf', []));
		$this->assertSame('contact', $host->call('subjectTypeOf', ['verzoekerContact' => 'C1']));
		$this->assertSame('natural-person', $host->call('subjectTypeOf', []));
	}

	/**
	 * A denial ground maps through the table, an unknown ground is not applicable, no refusal is null.
	 *
	 * @return void
	 */
	public function testMapDenialGround(): void {
		$host = $this->host();

		$this->assertNull($host->call('mapDenialGround', []));
		$this->assertSame('legal-exemption', $host->call('mapDenialGround', ['grond' => 'art-23-lid-1-sub-f']));
		$this->assertSame('not-applicable', $host->call('mapDenialGround', ['grond' => 'whatever']));
	}

	/**
	 * A due date is extended by the extension days, and left alone without a reason or a parsable date.
	 *
	 * @return void
	 */
	public function testApplyExtension(): void {
		$host = $this->host();

		$request = ['wettelijkeTermijnVerloopt' => '2026-12-01T00:00:00+00:00', 'verlengdMet' => 30, 'verlengingsgrond' => 'complex'];
		$case    = $host->callOnCase('applyExtension', [], $request);
		$this->assertSame('complex', ($case['extensionReason'] ?? null));
		$this->assertSame('2026-12-31T00:00:00+00:00', ($case['extendedUntil'] ?? null));

		$this->assertSame([], $host->callOnCase('applyExtension', [], ['verlengdMet' => 0]));

		$bad = $host->callOnCase('applyExtension', [], ['wettelijkeTermijnVerloopt' => 'not a date', 'verlengdMet' => 5]);
		$this->assertArrayNotHasKey('extendedUntil', $bad);

		$reasonOnly = $host->callOnCase('applyExtension', [], ['wettelijkeTermijnVerloopt' => 'not a date', 'verlengdMet' => 5, 'verlengingsgrond' => 'x']);
		$this->assertSame('x', ($reasonOnly['extensionReason'] ?? null));
		$this->assertArrayNotHasKey('extendedUntil', $reasonOnly);
	}

	/**
	 * Evidence and redactions are mapped field by field, with a hash derived from the id when absent.
	 *
	 * @return void
	 */
	public function testMapEvidenceAndRedactions(): void {
		$host = $this->host();

		$evidence = $host->call('mapEvidence', [['id' => 'e1'], 'junk', ['bronApp' => 'x', 'contentHash' => 'sha256:abc']]);
		$this->assertCount(2, $evidence);
		$this->assertSame('pipelinq-crm', $evidence[0]['sourceId']);
		$this->assertSame('sha256:'.hash('sha256', 'e1'), $evidence[0]['contentHash']);
		$this->assertSame(['sourceId' => 'x', 'contentHash' => 'sha256:abc', 'status' => 'collected'], $evidence[1]);

		$redactions = $host->call('mapRedactions', [['veldpad' => 'a.b', 'voorWaarde' => 'v', 'naWaarde' => 'n', 'grond' => 'g'], 'junk']);
		$this->assertSame([['field' => 'a.b', 'before' => 'v', 'after' => 'n', 'ground' => 'g']], $redactions);
	}

	/**
	 * Redactions are collected from the satellites of every evidence item that has an id.
	 *
	 * @return void
	 */
	public function testRedactionsOf(): void {
		$host = $this->host();

		$satellites = ['redactie' => ['e1' => [['a' => 1]], 'e2' => [['b' => 2], ['c' => 3]]]];
		$result     = $host->call('redactionsOf', [['id' => 'e1'], ['uuid' => 'e2'], []], $satellites);

		$this->assertSame([['a' => 1], ['b' => 2], ['c' => 3]], $result);
	}

	/**
	 * Optional fields are copied only when filled, empty collections are not added.
	 *
	 * @return void
	 */
	public function testOptionalFieldsAndCollections(): void {
		$host = $this->host();

		$case = $host->call('copyOptionalFields', [], ['afgerondOp' => '2026-01-01', 'outcome' => '', 'retentionTo' => '2030-01-01']);
		$this->assertSame(['closedAt' => '2026-01-01', 'retainUntil' => '2030-01-01'], $case);
		$this->assertSame([], $host->call('applyCollection', [], 'evidence', []));
		$this->assertSame(['evidence' => [1]], $host->call('applyCollection', [], 'evidence', [1]));
		$this->assertSame(['denialGround' => 'legal-exemption'], $host->call('applyGround', [], ['grond' => 'art-23-lid-1-sub-f']));
		$this->assertSame([], $host->call('applyGround', [], []));
	}

	/**
	 * The whole request maps to a case with type, status, subject, due date, notes and satellites.
	 *
	 * @return void
	 */
	public function testMapRequest(): void {
		$host    = $this->host();
		$request = [
			'id' => 'R1',
			'artikel' => 'art-15-inzage',
			'status' => 'in-progress',
			'verzoekerContact' => 'C1',
			'ingediendOp' => '2026-11-01',
			'behandelaar' => 'alice',
			'dpiaFlag' => true,
			'wettelijkeTermijnVerloopt' => '2026-12-01',
			'kenmerk' => 'K-1',
		];
		$sat     = [
			'bewijs' => ['R1' => [['id' => 'e1']]],
			'weigering' => ['R1' => ['grond' => 'art-23-lid-1-sub-f', 'weigering' => 'No', 'toelichtingAvg23' => 'Because']],
			'redactie' => ['e1' => [['veldpad' => 'p']]],
		];

		$case = $host->call('mapRequest', $request, $sat);

		$this->assertSame('access', $case['type']);
		$this->assertSame('in-progress', $case['status']);
		$this->assertSame('contact', $case['subjectType']);
		$this->assertSame('NL', $case['jurisdiction']);
		$this->assertTrue($case['dpiaRequired']);
		$this->assertSame('2026-12-01', $case['dueAt']);
		$this->assertSame('legal-exemption', $case['denialGround']);
		$this->assertCount(1, $case['evidence']);
		$this->assertSame('p', $case['redactions'][0]['field']);
		$notes = json_decode($case['notes'], true);
		$this->assertSame('R1', $notes['migratedFromId']);
		$this->assertSame('K-1', $notes['kenmerk']);
		$this->assertSame('No', $notes['weigeringTekst']);
		$this->assertSame('Because', $notes['weigeringToelichting']);
		$this->assertSame('pipelinq/avgVerzoek', $notes['migratedFrom']);
		$this->assertArrayNotHasKey('scope', $notes);

		$bare = $host->call('mapRequest', ['id' => 'R2', 'artikel' => 'art-17-wissing', 'status' => 'ingediend'], []);
		$this->assertSame('erasure', $bare['type']);
		$this->assertSame('received', $bare['status']);
		foreach (['closedAt', 'denialGround', 'evidence', 'redactions', 'extendedUntil'] as $key) {
			$this->assertArrayNotHasKey($key, $bare);
		}
		$this->assertArrayNotHasKey('kenmerk', json_decode($bare['notes'], true));
	}

	/**
	 * The article decides the type, the intake fields are copied, and the notes name the source and the refusal's explanation.
	 *
	 * @return void
	 */
	public function testMapRequestTypeIntakeAndSourceNotes(): void {
		$host    = $this->host();
		$intake  = ['id' => 'r1', 'artikel' => 'art-17-wissing', 'dpiaFlag' => true, 'behandelaar' => 'h1', 'ingediendOp' => '2026-01-02'];
		$erasure = $host->call('mapRequest', $intake, []);

		$this->assertSame(expected: 'erasure', actual: $erasure['type']);
		$this->assertSame(expected: 'h1', actual: $erasure['handler']);
		$this->assertSame(expected: '2026-01-02', actual: $erasure['receivedAt']);
		$this->assertFalse(condition: $host->call('mapRequest', ['id' => 'r2', 'artikel' => 'art-15-inzage'], [])['dpiaRequired']);

		$plain = json_decode(json: $erasure['notes'], associative: true);
		$this->assertSame(expected: 'pipelinq/avgVerzoek', actual: $plain['migratedFrom']);
		$this->assertSame(expected: 'art-17-wissing', actual: $plain['oorspronkelijkArtikel']);
		$this->assertArrayNotHasKey(key: 'weigeringTekst', array: $plain);

		$refusal = ['weigering' => ['r1' => ['grond' => 'x', 'weigering' => 'Nee', 'toelichtingAvg23' => 'Art 23']]];
		$refused = $host->call('mapRequest', ['id' => 'r1', 'artikel' => 'art-15-inzage'], $refusal);
		$this->assertSame(expected: 'Art 23', actual: json_decode(json: $refused['notes'], associative: true)['weigeringToelichting']);
	}
}
