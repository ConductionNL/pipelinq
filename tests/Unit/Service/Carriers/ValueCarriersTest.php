<?php

/**
 * Tests for the small readonly carriers: each hands back exactly what it was built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude value carriers, no spec surface of their own.
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Carriers;

use DateTimeImmutable;
use OCA\Pipelinq\Service\Marketing\PreferenceChoice;
use OCA\Pipelinq\Service\Payment\PaymentStart;
use OCA\Pipelinq\Service\Sla\SlaBreachEvent;
use OCA\Pipelinq\Service\Sla\SlaEscalation;
use OCA\Pipelinq\Service\Sla\SlaHeat;
use OCA\Pipelinq\Service\Sla\SlaPause;
use OCA\Pipelinq\Service\Sla\SlaTrackedObject;
use OCA\Pipelinq\Service\Zgw\NrcConnection;
use OCA\Pipelinq\Service\Zgw\ZrcConnection;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude value carriers, no spec surface of their own.
 */
class ValueCarriersTest extends TestCase {

	/**
	 * A pause keeps its two instants and its holiday calendar.
	 *
	 * @return void
	 */
	public function testSlaPauseKeepsItsWindowAndCalendar(): void {
		$from = new DateTimeImmutable(datetime: '2026-12-01 09:00:00');
		$to   = new DateTimeImmutable(datetime: '2026-12-02 17:00:00');
		$pause = new SlaPause(pausedAt: $from, resumedAt: $to, holidayCalendar: 'nl');

		$this->assertSame(expected: $from, actual: $pause->pausedAt);
		$this->assertSame(expected: $to, actual: $pause->resumedAt);
		$this->assertSame(expected: 'nl', actual: $pause->holidayCalendar);
	}//end testSlaPauseKeepsItsWindowAndCalendar()

	/**
	 * A heat with no named kind reads as the resolution term; a named kind is kept.
	 *
	 * @return void
	 */
	public function testSlaHeatFallsBackToResolution(): void {
		$this->assertSame(expected: 'resolution', actual: (new SlaHeat(consumed: 0.4, hottestKind: ''))->kind());
		$this->assertSame(expected: 'response', actual: (new SlaHeat(consumed: 0.9, hottestKind: 'response'))->kind());
		$this->assertSame(expected: 0.9, actual: (new SlaHeat(consumed: 0.9, hottestKind: 'response'))->consumed);
	}//end testSlaHeatFallsBackToResolution()

	/**
	 * A breach event carries its escalation, heat and actors unchanged.
	 *
	 * @return void
	 */
	public function testSlaBreachEventKeepsItsParts(): void {
		$escalation = new SlaEscalation(
			policy: ['id' => 'p1'],
			object: $this->createMock(originalClassName: SlaTrackedObject::class),
			step: [],
			level: 2,
		);
		$heat  = new SlaHeat(consumed: 1.2, hottestKind: 'resolution');
		$event = new SlaBreachEvent(escalation: $escalation, heat: $heat, actors: ['alice', 'bob']);

		$this->assertSame(expected: $escalation, actual: $event->escalation);
		$this->assertSame(expected: $heat, actual: $event->heat);
		$this->assertSame(expected: ['alice', 'bob'], actual: $event->actors);
		$this->assertSame(expected: 'nextcloud-notification', actual: $event->escalation->channel());
	}//end testSlaBreachEventKeepsItsParts()

	/**
	 * The two ZGW connections keep their client and url, and stay separate types.
	 *
	 * @return void
	 */
	public function testZgwConnectionsKeepClientAndUrl(): void {
		$client = ['clientId' => 'pipelinq'];
		$zrc    = new ZrcConnection(client: $client, url: 'https://zrc.example/api');
		$nrc    = new NrcConnection(client: $client, url: 'https://nrc.example/api');

		$this->assertSame(expected: $client, actual: $zrc->client);
		$this->assertSame(expected: 'https://zrc.example/api', actual: $zrc->url);
		$this->assertSame(expected: $client, actual: $nrc->client);
		$this->assertSame(expected: 'https://nrc.example/api', actual: $nrc->url);
		$this->assertNotSame(expected: $zrc::class, actual: $nrc::class);
	}//end testZgwConnectionsKeepClientAndUrl()

	/**
	 * A payment start names the transaction, provider and method it was built with.
	 *
	 * @return void
	 */
	public function testPaymentStartKeepsItsIdentifiers(): void {
		$start = new PaymentStart(transactionId: 'tx-1', providerName: 'mollie', paymentMethod: 'ideal');

		$this->assertSame(expected: 'tx-1', actual: $start->transactionId);
		$this->assertSame(expected: 'mollie', actual: $start->providerName);
		$this->assertSame(expected: 'ideal', actual: $start->paymentMethod);
	}//end testPaymentStartKeepsItsIdentifiers()

	/**
	 * A preference choice keeps the contact and the selected options.
	 *
	 * @return void
	 */
	public function testPreferenceChoiceKeepsContactAndSelection(): void {
		$choice = new PreferenceChoice(contactId: 'c-9', selected: ['news', 'offers']);

		$this->assertSame(expected: 'c-9', actual: $choice->contactId);
		$this->assertSame(expected: ['news', 'offers'], actual: $choice->selected);
	}//end testPreferenceChoiceKeepsContactAndSelection()
}//end class
