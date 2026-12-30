<?php

/**
 * Pipelinq LoyaltyReportTemplateTest.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Settings
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git_id>
 *
 * @link https://pipelinq.nl
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use PHPUnit\Framework\TestCase;

/**
 * The shipped report template `loyalty` limits every section to one programme
 * and names the figures the loyalty report shows (loyalty-report-template).
 */
class LoyaltyReportTemplateTest extends TestCase {

	/**
	 * The template as pipelinq ships it.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$register = json_decode(
			(string) file_get_contents(filename: dirname(__DIR__, 3) . '/lib/Settings/pipelinq_register.json'),
			associative: true
		);
		foreach ($register['components']['objects'] as $object) {
			if (($object['@self']['slug'] ?? '') === 'loyalty') {
				return $object;
			}
		}

		self::fail('the loyalty template is not shipped');
	}//end template()

	/**
	 * The programme is a required run-time parameter, bound into the data source and the ledger section.
	 *
	 * @return void
	 */
	public function testEverySourceIsLimitedToTheProgramme(): void {
		$template = $this->template();

		self::assertSame([['name' => 'programmeId', 'type' => 'string', 'required' => true]], $template['parameters']);
		self::assertSame(['$param' => 'programmeId'], $template['dataSource']['filters']['programmeId']);

		$ledger = array_values(array_filter($template['sections'], fn (array $s): bool => ($s['schema'] ?? '') === 'pointsLedgerEntry'));
		self::assertCount(1, $ledger);
		self::assertSame(['$param' => 'programmeId'], $ledger[0]['filters']['programmeId']);
	}//end testEverySourceIsLimitedToTheProgramme()

	/**
	 * Every figure of the old KPI answer except the liability (outstanding points times the point value) has its section or metric.
	 *
	 * @return void
	 */
	public function testTheTemplateNamesTheReportsFigures(): void {
		$names = [];
		foreach ($this->template()['sections'] as $section) {
			$names[] = $section['key'];
			foreach ($section['metrics'] ?? [] as $metric) {
				$names[] = $metric['as'];
			}
		}

		foreach (['activeAccounts', 'tierDistribution', 'outstandingPoints', 'pointsIssued', 'pointsRedeemed', 'pointsExpired', 'breakagePercent', 'redemptionRate'] as $figure) {
			self::assertContains($figure, $names, $figure);
		}
	}//end testTheTemplateNamesTheReportsFigures()

	/**
	 * Binding a programme puts it in every filter that names the parameter; without one the render is refused.
	 *
	 * @return void
	 */
	public function testBindingTheProgrammeFillsEveryFilter(): void {
		$bound = (new ReportParameters())->bind(template: $this->template(), values: ['programmeId' => 'prog-1']);

		self::assertSame('prog-1', $bound['dataSource']['filters']['programmeId']);
		self::assertStringNotContainsString('$param', (string)json_encode($bound['sections']));

		$this->expectException(InvalidArgumentException::class);
		(new ReportParameters())->bind(template: $this->template(), values: []);
	}//end testBindingTheProgrammeFillsEveryFilter()
}//end class
