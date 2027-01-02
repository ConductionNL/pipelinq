<?php

/**
 * LoyaltyExpiryForecast answers the expiry forecast from the report engine's render.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Loyalty
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Loyalty;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\Pipelinq\Service\Loyalty\LoyaltyExpiryForecast;
use OCA\Pipelinq\Service\LoyaltyKpiReader;
use OCA\Pipelinq\Service\LoyaltyProgrammeService;
use OCA\Pipelinq\Tests\Unit\Service\LoyaltyTemplateEngineFake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The forecast counts the accounts the programme's inactivity policy is about to expire.
 */
#[CoversClass(\OCA\Pipelinq\Service\Loyalty\LoyaltyExpiryForecast::class)]
#[CoversClass(\OCA\Pipelinq\Service\LoyaltyKpiReader::class)]
#[UsesClass(\OCA\Pipelinq\Util\SerialisedPayload::class)]
class LoyaltyExpiryForecastTest extends TestCase {

	/**
	 * The forecast over accounts and a programme, through the shipped template on the fake engine.
	 *
	 * @param array<int, array<string, mixed>> $accounts The programme's accounts.
	 * @param array<string, mixed> $programme The programme record.
	 *
	 * @return LoyaltyExpiryForecast
	 */
	private function forecast(array $accounts, array $programme): LoyaltyExpiryForecast {
		$programmes = $this->createStub(LoyaltyProgrammeService::class);
		$programmes->method('getProgramme')->willReturn($programme);
		$templates = $this->createStub(ObjectServiceInterface::class);
		$templates->method('searchObjectsBySlug')->willReturn([LoyaltyTemplateEngineFake::shippedTemplate()]);

		return new LoyaltyExpiryForecast(
			reader: new LoyaltyKpiReader(
				objectService: $templates,
				generator: LoyaltyTemplateEngineFake::forProgramme(programmeId: 'prog-1', accounts: $accounts, entriesByType: []),
				parameters: new ReportParameters()
			),
			programmes: $programmes
		);
	}//end forecast()

	/**
	 * A programme without an inactivity policy forecasts nothing, and still says when the window ends.
	 *
	 * @return void
	 */
	public function testNoPolicyForecastsNothing(): void {
		$forecast = $this->forecast(
			accounts: [['lastActivityDate' => '2001-01-01T00:00:00+00:00', 'currentBalance' => 50]],
			programme: ['expiryPolicy' => ['type' => 'none']]
		)->forecast(programmeId: 'prog-1', days: 30);

		self::assertSame(0, $forecast['points']);
		self::assertSame(0, $forecast['accounts']);
		self::assertGreaterThan(gmdate('c'), $forecast['until']);
	}//end testNoPolicyForecastsNothing()

	/**
	 * Inactive accounts that still hold points are forecast; active ones, empty ones and ones with no activity date are not.
	 *
	 * @return void
	 */
	public function testInactiveBalancesAreForecast(): void {
		$forecast = $this->forecast(
			accounts: [
				['lastActivityDate' => '2001-01-01T00:00:00+00:00', 'currentBalance' => 50],
				['lastActivityDate' => '2002-05-01T00:00:00+00:00', 'currentBalance' => 25],
				['lastActivityDate' => '2001-01-01T00:00:00+00:00', 'currentBalance' => 0],
				['lastActivityDate' => gmdate('c'), 'currentBalance' => 80],
				['currentBalance' => 999],
			],
			programme: ['expiryPolicy' => ['type' => 'inactivityMonths', 'value' => 12]]
		)->forecast(programmeId: 'prog-1', days: 30);

		self::assertSame(75, $forecast['points']);
		self::assertSame(2, $forecast['accounts']);
	}//end testInactiveBalancesAreForecast()

	/**
	 * A wider window moves the cutoff closer to today, so it reaches accounts a narrow one does not.
	 *
	 * @return void
	 */
	public function testAWiderWindowReachesMoreAccounts(): void {
		$elevenMonthsAgo = (new \DateTimeImmutable('-11 months', new \DateTimeZone('UTC')))->format('c');
		$forecast = $this->forecast(
			accounts: [['lastActivityDate' => $elevenMonthsAgo, 'currentBalance' => 900]],
			programme: ['expiryPolicy' => ['type' => 'inactivityMonths', 'value' => 12]]
		);

		self::assertSame(0, $forecast->forecast(programmeId: 'prog-1', days: 1)['points']);
		self::assertSame(900, $forecast->forecast(programmeId: 'prog-1', days: 90)['points']);
	}//end testAWiderWindowReachesMoreAccounts()

	/**
	 * Without a value the policy means twelve months of inactivity.
	 *
	 * @return void
	 */
	public function testAPolicyWithoutAValueMeansTwelveMonths(): void {
		$old = (new \DateTimeImmutable('-13 months', new \DateTimeZone('UTC')))->format('c');
		$recent = (new \DateTimeImmutable('-6 months', new \DateTimeZone('UTC')))->format('c');
		$forecast = $this->forecast(
			accounts: [['lastActivityDate' => $old, 'currentBalance' => 10], ['lastActivityDate' => $recent, 'currentBalance' => 20]],
			programme: ['expiryPolicy' => ['type' => 'inactivityMonths']]
		)->forecast(programmeId: 'prog-1', days: 30);

		self::assertSame(10, $forecast['points']);
		self::assertSame(1, $forecast['accounts']);
	}//end testAPolicyWithoutAValueMeansTwelveMonths()
}//end class
