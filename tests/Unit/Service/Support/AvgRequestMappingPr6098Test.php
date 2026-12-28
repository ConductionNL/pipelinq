<?php

/**
 * Unit tests for the legacy avgVerzoek to data-subject-request mapping.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- the host class carries the trait's lookup tables.

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\AvgRequestMapping;
use PHPUnit\Framework\TestCase;

/**
 * Host for the trait: it carries the lookup tables the trait reads through self::.
 */
final class AvgRequestMappingHost {
	use AvgRequestMapping;

	private const ARTICLE_TYPE = ['art-15-inzage' => 'access', 'art-17-wissing' => 'erasure', 'geen-avg' => 'access'];

	private const STATUS_MAP = ['ingediend' => 'received', 'bewijs-verzamelen' => 'evidence-collection'];

	private const OUTCOME_TERMINAL_STATUS = ['toegekend' => 'fulfilled', 'geweigerd' => 'refused'];

	private const DENIAL_GROUND = ['art-23-lid-1-sub-g' => 'professional-secrecy'];

	/**
	 * Run the mapping.
	 *
	 * @param array $request    The legacy request.
	 * @param array $satellites The satellite records.
	 *
	 * @return array
	 */
	public function run(array $request, array $satellites=[]): array {
		return $this->mapRequest(request: $request, satellites: $satellites);
	}//end run()
}//end class

/**
 * Each mapping decision of a legacy request, run against a request and its satellites.
 *
 * @covers \OCA\Pipelinq\Service\Support\AvgRequestMapping
 */
final class AvgRequestMappingPr6098Test extends TestCase {

	/**
	 * Map a request with the host.
	 *
	 * @param array $request    The request.
	 * @param array $satellites The satellites.
	 *
	 * @return array
	 */
	private function map(array $request, array $satellites=[]): array {
		return (new AvgRequestMappingHost())->run($request, $satellites);
	}//end map()

	/**
	 * The subject is the contact when there is one, else the BSN, else the name, else unknown.
	 *
	 * @return void
	 */
	public function testTheSubjectFallsBackFromContactToBsnToNameToUnknown(): void {
		$base = ['artikel' => 'art-15-inzage'];

		$contact = $this->map($base + ['verzoekerContact' => 'c-1', 'verzoekerBsn' => '123']);
		$this->assertSame('c-1', $contact['subjectId']);
		$this->assertSame('contact', $contact['subjectType']);

		$bsn = $this->map($base + ['verzoekerBsn' => '123', 'verzoekerNaam' => 'Jan']);
		$this->assertSame('123', $bsn['subjectId']);
		$this->assertSame('natural-person', $bsn['subjectType']);

		$this->assertSame('Jan', $this->map($base + ['verzoekerNaam' => 'Jan'])['subjectId']);
		$this->assertSame('unknown', $this->map($base)['subjectId']);
	}//end testTheSubjectFallsBackFromContactToBsnToNameToUnknown()

	/**
	 * The article decides the type, and the case is always filed for the Netherlands.
	 *
	 * @return void
	 */
	public function testTheArticleDecidesTheRequestType(): void {
		$erasure = $this->map(['artikel' => 'art-17-wissing', 'dpiaFlag' => true, 'behandelaar' => 'h1', 'ingediendOp' => '2026-01-02']);
		$this->assertSame('erasure', $erasure['type']);
		$this->assertSame('NL', $erasure['jurisdiction']);
		$this->assertTrue($erasure['dpiaRequired']);
		$this->assertSame('h1', $erasure['handler']);
		$this->assertSame('2026-01-02', $erasure['receivedAt']);
		$this->assertSame('access', $this->map(['artikel' => 'art-15-inzage'])['type']);
		$this->assertFalse($this->map(['artikel' => 'art-15-inzage'])['dpiaRequired']);
	}//end testTheArticleDecidesTheRequestType()

	/**
	 * A completed request takes the status of its outcome; not-GDPR requests and unknown statuses are handled.
	 *
	 * @return void
	 */
	public function testTheStatusFollowsTheSourceStatusAndOutcome(): void {
		$a = ['artikel' => 'art-15-inzage'];

		$this->assertSame('evidence-collection', $this->map($a + ['status' => 'bewijs-verzamelen'])['status']);
		$this->assertSame('received', $this->map($a + ['status' => 'nonsense'])['status']);
		$this->assertSame('fulfilled', $this->map($a + ['status' => 'completed', 'outcome' => 'toegekend'])['status']);
		$this->assertSame('refused', $this->map($a + ['status' => 'completed', 'outcome' => 'geweigerd'])['status']);
		$this->assertSame('closed', $this->map($a + ['status' => 'completed', 'outcome' => 'unknown'])['status'], 'an unknown outcome closes');
		$this->assertSame('closed', $this->map(['artikel' => 'geen-avg', 'status' => 'ingediend'])['status'], 'a not-GDPR request is closed');
	}//end testTheStatusFollowsTheSourceStatusAndOutcome()

	/**
	 * The due date is copied, and an extension moves it by the extra days; a bad due date keeps the reason only.
	 *
	 * @return void
	 */
	public function testAnExtensionMovesTheDueDate(): void {
		$a = ['artikel' => 'art-15-inzage'];

		$case = $this->map($a + ['wettelijkeTermijnVerloopt' => '2026-03-01T00:00:00+00:00', 'verlengdMet' => 60, 'verlengingsgrond' => 'complex']);
		$this->assertSame('2026-03-01T00:00:00+00:00', $case['dueAt']);
		$this->assertSame('complex', $case['extensionReason']);
		$this->assertSame('2026-04-30T00:00:00+00:00', $case['extendedUntil']);

		$bad = $this->map($a + ['wettelijkeTermijnVerloopt' => 'not a date', 'verlengdMet' => 30, 'verlengingsgrond' => 'x']);
		$this->assertSame('x', $bad['extensionReason']);
		$this->assertArrayNotHasKey('extendedUntil', $bad);

		$none = $this->map($a + ['wettelijkeTermijnVerloopt' => '2026-03-01', 'verlengdMet' => 0, 'verlengingsgrond' => 'x']);
		$this->assertArrayNotHasKey('extensionReason', $none);
		$this->assertArrayNotHasKey('extendedUntil', $none);

		$this->assertArrayNotHasKey('dueAt', $this->map($a));
	}//end testAnExtensionMovesTheDueDate()

	/**
	 * Closing date, outcome and retention are copied only when filled in.
	 *
	 * @return void
	 */
	public function testOptionalFieldsAreCopiedOnlyWhenFilled(): void {
		$case = $this->map(['artikel' => 'art-15-inzage', 'afgerondOp' => '2026-02-01', 'outcome' => 'toegekend', 'retentionTo' => '']);
		$this->assertSame('2026-02-01', $case['closedAt']);
		$this->assertSame('toegekend', $case['outcome']);
		$this->assertArrayNotHasKey('retainUntil', $case);
	}//end testOptionalFieldsAreCopiedOnlyWhenFilled()

	/**
	 * A refusal maps its ground (unknown ground becomes not-applicable); no refusal gives no ground.
	 *
	 * @return void
	 */
	public function testTheDenialGroundComesFromTheRefusal(): void {
		$a = ['id' => 'r1', 'artikel' => 'art-15-inzage'];

		$known = $this->map($a, ['weigering' => ['r1' => ['grond' => 'art-23-lid-1-sub-g', 'weigering' => 'Nee']]]);
		$this->assertSame('professional-secrecy', $known['denialGround']);

		$unknown = $this->map($a, ['weigering' => ['r1' => ['grond' => 'other']]]);
		$this->assertSame('not-applicable', $unknown['denialGround']);

		$this->assertArrayNotHasKey('denialGround', $this->map($a));
	}//end testTheDenialGroundComesFromTheRefusal()

	/**
	 * Evidence and redactions are gathered per request; evidence gets a hash when it has none.
	 *
	 * @return void
	 */
	public function testEvidenceAndRedactionsAreGatheredForTheRequest(): void {
		$satellites = [
			'bewijs' => ['r1' => [['id' => 'e1', 'bronApp' => 'zaken'], ['uuid' => 'e2', 'contentHash' => 'sha256:abc'], ['id' => '']]],
			'redactie' => [
				'e1' => [['veldpad' => 'name', 'voorWaarde' => 'Jan', 'naWaarde' => '***', 'grond' => 'third-party']],
				'other' => [['veldpad' => 'leak']],
			],
		];

		$case = $this->map(['id' => 'r1', 'artikel' => 'art-15-inzage'], $satellites);

		$this->assertCount(3, $case['evidence']);
		$this->assertSame('zaken', $case['evidence'][0]['sourceId']);
		$this->assertSame('sha256:'.hash('sha256', 'e1'), $case['evidence'][0]['contentHash']);
		$this->assertSame('pipelinq-crm', $case['evidence'][1]['sourceId']);
		$this->assertSame('sha256:abc', $case['evidence'][1]['contentHash']);
		$this->assertSame('collected', $case['evidence'][0]['status']);
		$this->assertSame([['field' => 'name', 'before' => 'Jan', 'after' => '***', 'ground' => 'third-party']], $case['redactions']);

		$empty = $this->map(['id' => 'r2', 'artikel' => 'art-15-inzage'], $satellites);
		$this->assertArrayNotHasKey('evidence', $empty);
		$this->assertArrayNotHasKey('redactions', $empty);
	}//end testEvidenceAndRedactionsAreGatheredForTheRequest()

	/**
	 * The notes keep the source id and kenmerk, drop what is null, and add the refusal text when there is one.
	 *
	 * @return void
	 */
	public function testTheNotesRecordWhereTheCaseCameFrom(): void {
		$request = ['id' => 'r1', 'artikel' => 'art-15-inzage', 'kenmerk' => 'K-9'];

		$plain = json_decode($this->map($request)['notes'], true);
		$this->assertSame('pipelinq/avgVerzoek', $plain['migratedFrom']);
		$this->assertSame('r1', $plain['migratedFromId']);
		$this->assertSame('K-9', $plain['kenmerk']);
		$this->assertSame('art-15-inzage', $plain['oorspronkelijkArtikel']);
		$this->assertArrayNotHasKey('scope', $plain);
		$this->assertArrayNotHasKey('weigeringTekst', $plain);

		$refused = json_decode(
			$this->map($request, ['weigering' => ['r1' => ['grond' => 'x', 'weigering' => 'Nee', 'toelichtingAvg23' => 'Art 23']]])['notes'],
			true
		);
		$this->assertSame('Nee', $refused['weigeringTekst']);
		$this->assertSame('Art 23', $refused['weigeringToelichting']);
	}//end testTheNotesRecordWhereTheCaseCameFrom()
}//end class
