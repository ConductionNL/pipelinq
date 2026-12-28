<?php

/**
 * The retention a client and its contact persons declare in the register.
 *
 * Retention is OpenRegister's job: pipelinq declares the lifecycle that stamps
 * the end of a relationship, the archive term counted from it and the
 * anonymisation profile, and OpenRegister's destruction check reads them. These
 * tests read the declaration the way OpenRegister receives it (the monolith with
 * its fragments laid over it), so a declaration that drifts from the spec fails
 * here. The destruction check and the execution job themselves are not run.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/specs/client-retention/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

class ClientRetentionDeclarationTest extends TestCase {

	private const APP_ROOT = __DIR__ . '/../../..';

	/**
	 * The schema as OpenRegister receives it: the monolith with every fragment laid over it.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $slug): array {
		$files = glob(self::APP_ROOT . '/lib/Settings/register.d/*.json');
		sort($files);
		array_unshift($files, self::APP_ROOT . '/lib/Settings/pipelinq_register.json');

		$merged = [];
		foreach ($files as $file) {
			$decoded = json_decode((string)file_get_contents($file), true);
			$schema  = ($decoded['components']['schemas'][$slug] ?? null);
			if (is_array($schema) === true) {
				$merged = array_replace_recursive($merged, $schema);
			}
		}

		$this->assertNotSame([], $merged, 'Positive control: the ' . $slug . ' schema was found.');

		return $merged;
	}//end schema()

	/**
	 * Ending the relationship stamps its moment, and the term counts from it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-retention/spec.md#scenario-an-account-manager-ends-a-relationship
	 */
	public function testEndingARelationshipStampsItAndTheTermCountsTwoYearsFromIt(): void {
		$client = $this->schema(slug: 'client');
		$end    = $client['x-openregister-lifecycle']['transitions']['endRelationship'];

		$this->assertSame('inactive', $end['to']);
		$this->assertContains('active', $end['from']);
		$this->assertSame('@now', $end['actions'][0]['actionParameters']['relationshipEndedAt']);

		$archive = $client['archive'];
		$this->assertTrue($archive['enabled']);
		$this->assertSame('relationshipEndedAt', $archive['sourceDateProperty']);
		$this->assertSame('P2Y', $archive['defaultBewaartermijn']);
		$this->assertSame('vernietigen', $archive['defaultNominatie']);
	}//end testEndingARelationshipStampsItAndTheTermCountsTwoYearsFromIt()

	/**
	 * A client that is still active has no end moment to count from, so no destruction date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-retention/spec.md#scenario-an-active-client-is-never-scheduled
	 */
	public function testNothingButEndingARelationshipGivesAClientAnEndMoment(): void {
		$client      = $this->schema(slug: 'client');
		$property    = $client['properties']['relationshipEndedAt'];
		$transitions = $client['x-openregister-lifecycle']['transitions'];

		$this->assertArrayNotHasKey('default', $property, 'A new client starts without an end moment.');
		$this->assertSame('active', $client['properties']['accountStatus']['default']);

		$stamping = [];
		foreach ($transitions as $name => $transition) {
			foreach (($transition['actions'] ?? []) as $action) {
				$value = ($action['actionParameters']['relationshipEndedAt'] ?? null);
				if ($value !== null) {
					$stamping[] = $name;
				}
			}
		}

		$this->assertSame(['endRelationship'], $stamping);
		$this->assertArrayNotHasKey('actions', $transitions['block'], 'Blocking neither ends a relationship nor revives one.');
	}//end testNothingButEndingARelationshipGivesAClientAnEndMoment()

	/**
	 * Coming back clears the end moment, which takes the client off the schedule.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-retention/spec.md#scenario-a-client-that-comes-back-is-taken-off-the-schedule
	 */
	public function testAClientThatComesBackLosesItsEndMoment(): void {
		$client = $this->schema(slug: 'client');
		$back   = $client['x-openregister-lifecycle']['transitions']['reactivate'];

		$this->assertSame('active', $back['to']);
		$this->assertContains('inactive', $back['from']);
		$parameters = $back['actions'][0]['actionParameters'];
		$this->assertArrayHasKey('relationshipEndedAt', $parameters);
		$this->assertNull($parameters['relationshipEndedAt']);
	}//end testAClientThatComesBackLosesItsEndMoment()

	/**
	 * A contact person's term counts from its client's end moment, over the same term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-retention/spec.md#scenario-contact-persons-leave-with-their-organisation
	 */
	public function testAContactPersonIsScheduledFromItsClientsEndMoment(): void {
		$client  = $this->schema(slug: 'client')['archive'];
		$contact = $this->schema(slug: 'contact')['archive'];

		$this->assertTrue($contact['enabled']);
		$this->assertSame('client', $contact['sourceRelation']);
		$this->assertSame($client['sourceDateProperty'], $contact['sourceRelationProperty']);
		$this->assertSame($client['defaultBewaartermijn'], $contact['defaultBewaartermijn']);
		$this->assertSame($client['defaultNominatie'], $contact['defaultNominatie']);
	}//end testAContactPersonIsScheduledFromItsClientsEndMoment()

	/**
	 * The anonymisation profile blanks the personal properties and leaves the statistics.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-retention/spec.md#scenario-a-records-officer-keeps-a-client-for-statistics
	 */
	public function testTheClientProfileRemovesPersonalDataAndKeepsIndustryAndSegment(): void {
		$profile = $this->schema(slug: 'client')['archive']['anonymisation'];

		foreach (['email', 'emails', 'phone', 'phones'] as $personal) {
			$this->assertSame('remove', $profile[$personal], $personal . ' is removed.');
		}

		$this->assertSame('fixed', $profile['name']['treatment']);
		$this->assertNotSame('', $profile['name']['value']);
		$this->assertArrayNotHasKey('industry', $profile);
		$this->assertArrayNotHasKey('segment', $profile);
	}//end testTheClientProfileRemovesPersonalDataAndKeepsIndustryAndSegment()
}//end class
