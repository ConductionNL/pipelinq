<?php

/**
 * Behavioural tests for the AvgRequestMapping trait.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Support;

use OCA\Pipelinq\Service\Support\AvgRequestMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Maps a legacy avgVerzoek and its satellites onto an OpenRegister DSAR case.
 */
#[CoversClass(\OCA\Pipelinq\Service\Support\AvgRequestMapping::class)]
class AvgRequestMappingPr5989Test extends TestCase {

	/**
	 * A host class that carries the lookup tables the trait reads from its user.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class {
			use AvgRequestMapping;

			private const ARTICLE_TYPE = ['art-15-inzage' => 'access', 'art-17-wissing' => 'erasure'];

			private const STATUS_MAP = ['ingediend' => 'received', 'bewijs-verzamelen' => 'evidence-collection'];

			private const OUTCOME_TERMINAL_STATUS = ['toegekend' => 'fulfilled', 'geweigerd' => 'refused'];

			private const DENIAL_GROUND = ['art-23-lid-1-sub-g' => 'professional-secrecy'];

			/**
			 * Call a private method of the trait.
			 *
			 * @param string $method  The method.
			 * @param mixed  ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	/**
	 * A contact subject, its article and its due date land on the case, and empty optional fields stay off.
	 *
	 * @return void
	 */
	public function testMapRequestBuildsTheBaseCase(): void {
		$case = $this->host()->call('mapRequest', [
			'id' => 'v-1',
			'artikel' => 'art-15-inzage',
			'status' => 'ingediend',
			'verzoekerContact' => 'c-9',
			'verzoekerNaam' => 'Ada',
			'ingediendOp' => '2026-01-02',
			'behandelaar' => 'jan',
			'dpiaFlag' => true,
			'wettelijkeTermijnVerloopt' => '2026-02-01T00:00:00+00:00',
		], []);

		$this->assertSame('c-9', $case['subjectId']);
		$this->assertSame('contact', $case['subjectType']);
		$this->assertSame('access', $case['type']);
		$this->assertSame('received', $case['status']);
		$this->assertSame('2026-02-01T00:00:00+00:00', $case['dueAt']);
		$this->assertTrue($case['dpiaRequired']);
		$this->assertArrayNotHasKey('closedAt', $case);
		$this->assertArrayNotHasKey('denialGround', $case);
		$this->assertArrayNotHasKey('evidence', $case);
		$this->assertArrayNotHasKey('extendedUntil', $case);
	}//end testMapRequestBuildsTheBaseCase()

	/**
	 * Without a contact the subject falls back to the BSN, then the name, then "unknown".
	 *
	 * @return void
	 */
	public function testSubjectFallsBackFromContactToBsnToNameToUnknown(): void {
		$host = $this->host();

		$this->assertSame('123', $host->call('subjectIdOf', ['verzoekerBsn' => '123', 'verzoekerNaam' => 'Ada']));
		$this->assertSame('Ada', $host->call('subjectIdOf', ['verzoekerNaam' => 'Ada']));
		$this->assertSame('unknown', $host->call('subjectIdOf', []));
		$this->assertSame('natural-person', $host->call('subjectTypeOf', ['verzoekerBsn' => '123']));
		$this->assertSame('contact', $host->call('subjectTypeOf', ['verzoekerContact' => 'c-1']));
	}//end testSubjectFallsBackFromContactToBsnToNameToUnknown()

	/**
	 * A request outside the GDPR is closed, a completed one takes its outcome's status, others the status map.
	 *
	 * @return void
	 */
	public function testStatusFollowsArticleOutcomeAndMap(): void {
		$host = $this->host();

		$this->assertSame('closed', $host->call('mapStatus', ['artikel' => 'geen-avg', 'status' => 'ingediend']));
		$this->assertSame('fulfilled', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'toegekend']));
		$this->assertSame('refused', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'geweigerd']));
		$this->assertSame('closed', $host->call('mapStatus', ['status' => 'completed', 'outcome' => 'onbekend']));
		$this->assertSame('evidence-collection', $host->call('mapStatus', ['status' => 'bewijs-verzamelen']));
		$this->assertSame('received', $host->call('mapStatus', ['status' => 'iets-nieuws']));
	}//end testStatusFollowsArticleOutcomeAndMap()

	/**
	 * An extension moves the due date by the extended days and keeps the reason; a bad date keeps only the reason.
	 *
	 * @return void
	 */
	public function testExtensionAddsDaysToTheDueDate(): void {
		$host = $this->host();
		$case = [];
		$request = ['wettelijkeTermijnVerloopt' => '2026-02-01T00:00:00+00:00', 'verlengdMet' => 60, 'verlengingsgrond' => 'complex'];
		$this->extend($host, $case, $request);

		$this->assertSame('2026-04-02T00:00:00+00:00', $case['extendedUntil']);
		$this->assertSame('complex', $case['extensionReason']);

		$bad = [];
		$this->extend($host, $bad, ['wettelijkeTermijnVerloopt' => 'not a date', 'verlengdMet' => 30, 'verlengingsgrond' => 'x']);
		$this->assertArrayNotHasKey('extendedUntil', $bad);
		$this->assertSame('x', $bad['extensionReason']);

		$none = [];
		$this->extend($host, $none, ['wettelijkeTermijnVerloopt' => '2026-02-01T00:00:00+00:00', 'verlengdMet' => 0]);
		$this->assertSame([], $none);
	}//end testExtensionAddsDaysToTheDueDate()

	/**
	 * Call applyExtension, whose case argument is taken by reference.
	 *
	 * @param object               $host    The host.
	 * @param array<string, mixed> $case    The case, filled in place.
	 * @param array<string, mixed> $request The request.
	 *
	 * @return void
	 */
	private function extend(object $host, array &$case, array $request): void {
		$method = new \ReflectionMethod($host, 'applyExtension');
		$args = [&$case, $request];
		$method->invokeArgs($host, $args);
	}//end extend()

	/**
	 * A refusal maps its ground, an unknown ground is "not-applicable", and no refusal gives null.
	 *
	 * @return void
	 */
	public function testDenialGroundMapsOrFallsBack(): void {
		$host = $this->host();

		$this->assertNull($host->call('mapDenialGround', []));
		$this->assertSame('professional-secrecy', $host->call('mapDenialGround', ['grond' => 'art-23-lid-1-sub-g']));
		$this->assertSame('not-applicable', $host->call('mapDenialGround', ['grond' => 'onbekend']));
	}//end testDenialGroundMapsOrFallsBack()

	/**
	 * Evidence and redactions come through their satellites, in evidence order, and are mapped to the OR shape.
	 *
	 * @return void
	 */
	public function testEvidenceAndRedactionsAreCollectedThroughTheEvidenceItems(): void {
		$case = $this->host()->call('mapRequest', ['id' => 'v-1', 'artikel' => 'art-17-wissing'], [
			'bewijs' => ['v-1' => [['id' => 'b-1', 'bronApp' => 'zaken', 'contentHash' => 'sha256:aa'], ['id' => 'b-2'], 'junk']],
			'redactie' => [
				'b-1' => [['veldpad' => 'a.b', 'voorWaarde' => 'x', 'naWaarde' => 'y', 'grond' => 'g']],
				'b-9' => [['veldpad' => 'ignored']],
			],
			'weigering' => ['v-1' => ['grond' => 'art-23-lid-1-sub-g', 'weigering' => 'nee', 'toelichtingAvg23' => 'omdat']],
		]);

		$this->assertSame('erasure', $case['type']);
		$this->assertCount(2, $case['evidence']);
		$this->assertSame(['sourceId' => 'zaken', 'contentHash' => 'sha256:aa', 'status' => 'collected'], $case['evidence'][0]);
		$this->assertSame('pipelinq-crm', $case['evidence'][1]['sourceId']);
		$this->assertSame('sha256:' . hash('sha256', 'b-2'), $case['evidence'][1]['contentHash']);
		$this->assertSame([['field' => 'a.b', 'before' => 'x', 'after' => 'y', 'ground' => 'g']], $case['redactions']);
		$this->assertSame('professional-secrecy', $case['denialGround']);

		$notes = json_decode($case['notes'], true);
		$this->assertSame('pipelinq/avgVerzoek', $notes['migratedFrom']);
		$this->assertSame('v-1', $notes['migratedFromId']);
		$this->assertSame('nee', $notes['weigeringTekst']);
		$this->assertSame('omdat', $notes['weigeringToelichting']);
		$this->assertArrayNotHasKey('kenmerk', $notes);
	}//end testEvidenceAndRedactionsAreCollectedThroughTheEvidenceItems()

	/**
	 * The optional closing fields are copied only when they are not empty.
	 *
	 * @return void
	 */
	public function testOptionalFieldsAreCopiedOnlyWhenPresent(): void {
		$case = $this->host()->call('copyOptionalFields', [], ['afgerondOp' => '2026-03-01', 'outcome' => '', 'retentionTo' => '2028-03-01']);

		$this->assertSame(['closedAt' => '2026-03-01', 'retainUntil' => '2028-03-01'], $case);
	}//end testOptionalFieldsAreCopiedOnlyWhenPresent()
}//end class
