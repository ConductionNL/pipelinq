<?php

/**
 * Tests for the contactmomenten-rapportage scenarios with figures: FCR, SLA compliance,
 * handling time, the CSV export and the SLA targets, using the numbers the spec names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contactmomenten-rapportage/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service;

use OCA\Pipelinq\Service\ReportingService;
use OCA\Pipelinq\Service\TicketService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/contactmomenten-rapportage/spec.md
 */
class ReportingServiceScenariosTest extends TestCase {

	/**
	 * The app config the service reads its targets from.
	 *
	 * @var IAppConfig
	 */
	private IAppConfig $appConfig;

	/**
	 * The service under test.
	 *
	 * @var ReportingService
	 */
	private ReportingService $service;

	/**
	 * Build the service with a config that answers every key with its default.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $default
		);

		$this->service = new ReportingService(
			appConfig: $this->appConfig,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			ticketService: $this->createMock(originalClassName: TicketService::class),
		);
	}//end setUp()

	/**
	 * 112 of 150 contacts resolved on the first call is a rate of 74.7 percent.
	 *
	 * @return void
	 */
	public function testFirstCallResolutionRateOfTheSpecExample(): void {
		$moments = array_merge(
			array_fill(0, 112, ['outcome' => 'resolved']),
			array_fill(0, 38, ['outcome' => 'routed']),
		);

		$this->assertSame(expected: 74.7, actual: $this->service->calculateFcr(contactmomenten: $moments));
	}//end testFirstCallResolutionRateOfTheSpecExample()

	/**
	 * 80 of 95 phone calls within the target is 84.2 percent, more than five points under 90: red.
	 *
	 * @return void
	 */
	public function testSlaComplianceOfThePhoneExampleIsBelowTarget(): void {
		$sla = $this->service->calculateSlaCompliance(channel: 'telefoon', totalContacts: 95, withinSla: 80);

		$this->assertSame(expected: 84.2, actual: $sla['compliance']);
		$this->assertSame(expected: 90.0, actual: $sla['target']);
		$this->assertSame(expected: 'red', actual: $sla['status']);
	}//end testSlaComplianceOfThePhoneExampleIsBelowTarget()

	/**
	 * Within five points under the target is orange and on target is green.
	 *
	 * @return void
	 */
	public function testSlaStatusColoursFollowTheDistanceToTarget(): void {
		$near = $this->service->calculateSlaCompliance(channel: 'telefoon', totalContacts: 100, withinSla: 87);
		$met  = $this->service->calculateSlaCompliance(channel: 'telefoon', totalContacts: 100, withinSla: 90);

		$this->assertSame(expected: 'orange', actual: $near['status']);
		$this->assertSame(expected: 'green', actual: $met['status']);
	}//end testSlaStatusColoursFollowTheDistanceToTarget()

	/**
	 * With no contacts the compliance is zero rather than a division error.
	 *
	 * @return void
	 */
	public function testSlaComplianceWithoutContactsIsZero(): void {
		$sla = $this->service->calculateSlaCompliance(channel: 'chat', totalContacts: 0, withinSla: 0);

		$this->assertSame(expected: 0.0, actual: $sla['compliance']);
	}//end testSlaComplianceWithoutContactsIsZero()

	/**
	 * Handling times of 4:00 and 4:46 average to 4:23.
	 *
	 * @return void
	 */
	public function testAverageHandlingTimeIsShownAsMinutesAndSeconds(): void {
		$average = $this->service->calculateAverageHandlingTime(durations: ['PT4M0S', 'PT4M46S']);

		$this->assertSame(expected: '4:23', actual: $average);
	}//end testAverageHandlingTimeIsShownAsMinutesAndSeconds()

	/**
	 * The CSV export uses a UTF-8 BOM, semicolons and quoted cells with a header row first.
	 *
	 * @return void
	 */
	public function testCsvHasBomSemicolonsAndHeaderRow(): void {
		$csv = $this->service->generateCsv(headers: ['Kanaal', 'Aantal'], rows: [['telefoon', '95'], ['chat', '10']]);

		$this->assertSame(expected: "\xEF\xBB\xBF" . "\"Kanaal\";\"Aantal\"\n\"telefoon\";\"95\"\n\"chat\";\"10\"\n", actual: $csv);
	}//end testCsvHasBomSemicolonsAndHeaderRow()

	/**
	 * A cell that a spreadsheet would run as a formula is quoted as text.
	 *
	 * @return void
	 */
	public function testCsvCellsThatLookLikeFormulasAreNeutralised(): void {
		$csv = $this->service->generateCsv(headers: ['Naam'], rows: [['=1+1']]);

		$this->assertStringContainsString(needle: "\"'=1+1\"", haystack: $csv);
	}//end testCsvCellsThatLookLikeFormulasAreNeutralised()

	/**
	 * Setting the phone target stores it in the pipelinq app config, per channel.
	 *
	 * @return void
	 */
	public function testSettingATargetStoresItPerChannelUnderTheAppNamespace(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->expects($this->once())->method('setValueString')->with('pipelinq', 'sla_telefoon_target_percent', '85');
		$service = new ReportingService(
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			ticketService: $this->createMock(originalClassName: TicketService::class),
		);

		$this->assertTrue(condition: $service->setSlaTarget(channel: 'telefoon', metric: 'target_percent', value: '85'));
	}//end testSettingATargetStoresItPerChannelUnderTheAppNamespace()

	/**
	 * An unknown channel or metric is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUnknownTargetIsRefusedAndNothingIsStored(): void {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->expects($this->never())->method('setValueString');
		$service = new ReportingService(
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			ticketService: $this->createMock(originalClassName: TicketService::class),
		);

		$this->assertFalse(condition: $service->setSlaTarget(channel: 'fax', metric: 'target_percent', value: '85'));
		$this->assertFalse(condition: $service->setSlaTarget(channel: 'telefoon', metric: 'bogus', value: '85'));
	}//end testAnUnknownTargetIsRefusedAndNothingIsStored()

	/**
	 * Every channel keeps its own targets, the default phone wait being 30 seconds.
	 *
	 * @return void
	 */
	public function testEveryChannelHasItsOwnTargets(): void {
		$targets = $this->service->getAllSlaTargets();

		$this->assertSame(expected: ['telefoon', 'email', 'balie', 'chat'], actual: array_keys($targets));
		$this->assertSame(expected: '30', actual: $targets['telefoon']['wait_seconds']);
		$this->assertSame(expected: '8', actual: $targets['email']['response_hours']);
		$this->assertSame(expected: '5', actual: $targets['balie']['wait_minutes']);
	}//end testEveryChannelHasItsOwnTargets()
}//end class
