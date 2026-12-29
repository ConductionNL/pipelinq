<?php

/**
 * Unit tests for LookupRun::record and PersonFetch: the audit record of one BRP lookup.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\PersonLookup
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 *
 * @spec openspec/specs/bsn-validatie-en-brp-lookup/spec.md#REQ-BSN-002-01
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\PersonLookup;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Pipelinq\Service\BsnAudit\LookupReason;
use OCA\Pipelinq\Service\BsnAudit\LookupResult;
use OCA\Pipelinq\Service\PersonLookup\LookupLinks;
use OCA\Pipelinq\Service\PersonLookup\LookupQuery;
use OCA\Pipelinq\Service\PersonLookup\LookupRun;
use OCA\Pipelinq\Service\PersonLookup\PersonFetch;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Pipelinq\Service\PersonLookup\LookupRun
 * @covers \OCA\Pipelinq\Service\PersonLookup\PersonFetch
 * @uses \OCA\Pipelinq\Service\BsnAudit\LookupReason
 * @uses \OCA\Pipelinq\Service\BsnAudit\LookupResult
 * @uses \OCA\Pipelinq\Service\BsnValidationService
 * @uses \OCA\Pipelinq\Service\PersonLookup\LookupLinks
 * @uses \OCA\Pipelinq\Service\PersonLookup\LookupQuery
 */
#[UsesClass(\OCA\Pipelinq\Service\BsnAudit\LookupReason::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnAudit\LookupResult::class)]
#[UsesClass(\OCA\Pipelinq\Service\BsnValidationService::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\LookupLinks::class)]
#[UsesClass(\OCA\Pipelinq\Service\PersonLookup\LookupQuery::class)]
class LookupRunTest extends TestCase {

	private const BSN = '111222333';

	/**
	 * Build a run.
	 *
	 * @param string      $contactId The linked contact id.
	 * @param PersonFetch $fetch     What fetching gave.
	 *
	 * @return LookupRun
	 */
	private function lookupRun(string $contactId, PersonFetch $fetch): LookupRun {
		$query = new LookupQuery(
			self::BSN,
			new LookupReason('Aanvraag', 'WMO', null, false),
			'wettelijke taak',
			new LookupLinks($contactId, 'client-1', 'ok')
		);

		return new LookupRun(
			$query,
			'klantcontactmedewerker',
			new DateTimeImmutable('2026-12-01T10:00:00+00:00', new DateTimeZone('UTC')),
			$fetch
		);
	}//end lookupRun()

	/**
	 * The record carries what was asked and answered, hashes the BSN and drops null fields.
	 *
	 * @return void
	 */
	public function testRecordCarriesRequestAndResponseWithoutNulls(): void {
		$fetch = new PersonFetch(['retentionTo' => '2026-12-31'], new LookupResult('succeeded', 'brp-lookup-executed', 200, 'corr-1'), true, 42);

		$record = $this->lookupRun('contact-1', $fetch)->record('anna');

		$this->assertSame(hash('sha256', self::BSN), $record['bsnHash']);
		$this->assertArrayNotHasKey('bsn', $record);
		$this->assertSame('Aanvraag', $record['verzoekreden']);
		$this->assertSame('WMO', $record['purposeBinding']);
		$this->assertSame('anna', $record['requestedBy']);
		$this->assertSame('klantcontactmedewerker', $record['requestedOnBehalfOf']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $record['requestMoment']);
		$this->assertSame('contact-1', $record['gekoppeldContact']);
		$this->assertSame('succeeded', $record['responseStatus']);
		$this->assertSame(42, $record['responseDurationMs']);
		$this->assertSame('corr-1', $record['haalcentraalCorrelationId']);
		$this->assertTrue($record['responseInCache']);
		$this->assertFalse($record['responseContainsSecrecy']);
		$this->assertSame('2026-12-31', $record['cacheExpiresOn']);
		$this->assertArrayNotHasKey('linkedRequest', $record);
	}//end testRecordCarriesRequestAndResponseWithoutNulls()

	/**
	 * A lookup made for no contact has no linked contact in its record.
	 *
	 * @return void
	 */
	public function testNoContactMeansNoLinkedContactField(): void {
		$fetch = new PersonFetch(null, new LookupResult('failed'), false, null);

		$record = $this->lookupRun('', $fetch)->record('anna');

		$this->assertArrayNotHasKey('gekoppeldContact', $record);
		$this->assertArrayNotHasKey('responseDurationMs', $record);
		$this->assertArrayNotHasKey('cacheExpiresOn', $record);
		$this->assertSame('failed', $record['responseStatus']);
	}//end testNoContactMeansNoLinkedContactField()

	/**
	 * A secret person is flagged as such.
	 *
	 * @return void
	 */
	public function testSecretIndicationIsRecorded(): void {
		$secret = new PersonFetch(['indicationSecret' => '1'], new LookupResult('succeeded'), false, 1);
		$open = new PersonFetch(['indicationSecret' => '0'], new LookupResult('succeeded'), false, 1);

		$this->assertTrue($secret->isSecret());
		$this->assertFalse($open->isSecret());
		$this->assertFalse((new PersonFetch(null, new LookupResult('failed'), false, null))->isSecret());
		$this->assertTrue($this->lookupRun('c', $secret)->record('anna')['responseContainsSecrecy']);
	}//end testSecretIndicationIsRecorded()

	/**
	 * The fetch copies keep every other field and change only what they name.
	 *
	 * @return void
	 */
	public function testFetchCopiesChangeOnlyTheNamedField(): void {
		$fetch = new PersonFetch(null, new LookupResult('failed', 'brp-lookup-executed', 500, 'corr-9'), true, 7);

		$succeeded = $fetch->succeeded(['name' => 'X']);
		$this->assertSame(['name' => 'X'], $succeeded->person);
		$this->assertSame('succeeded', $succeeded->result->outcome);
		$this->assertSame(500, $succeeded->result->responseCode);
		$this->assertSame('corr-9', $succeeded->result->correlationId);
		$this->assertTrue($succeeded->fromCache);
		$this->assertSame(7, $succeeded->durationMs);

		$other = new LookupResult('timeout');
		$this->assertSame($other, $fetch->withResult($other)->result);
		$this->assertNull($fetch->withResult($other)->person);

		$withPerson = $fetch->withPerson(['a' => 1]);
		$this->assertSame(['a' => 1], $withPerson->person);
		$this->assertSame('failed', $withPerson->result->outcome);
	}//end testFetchCopiesChangeOnlyTheNamedField()
}//end class
