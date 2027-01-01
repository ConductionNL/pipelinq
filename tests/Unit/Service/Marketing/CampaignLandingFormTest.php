<?php

/**
 * A campaign's landing-page form: its texts and the lead it creates.
 *
 * @category Test
 * @package  OCA\Pipelinq\Tests\Unit\Service\Marketing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://pipelinq.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Tests\Unit\Service\Marketing;

use OCA\Pipelinq\Service\LeadPipelineDefault;
use OCA\Pipelinq\Service\Marketing\CampaignFormDestination;
use OCA\Pipelinq\Service\Marketing\CampaignLandingForm;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * The form carries name, email and organisation, and a lead destination in the default pipeline.
 */
#[CoversClass(\OCA\Pipelinq\Service\Marketing\CampaignLandingForm::class)]
#[UsesClass(\OCA\Pipelinq\Service\Marketing\CampaignFormDestination::class)]
#[UsesClass(\OCA\Pipelinq\Service\RegisterResolverService::class)]
#[UsesTrait(\OCA\Pipelinq\Util\ResolvesRegister::class)]
class CampaignLandingFormTest extends TestCase {

	/**
	 * The form of one campaign has its three fields and a lead destination with the default pipeline.
	 *
	 * @return void
	 */
	public function testTheFormCreatesALeadInTheDefaultPipeline(): void {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$l10n->method('getLanguageCode')->willReturn('nl');
		$pipelines = $this->createMock(type: LeadPipelineDefault::class);
		$pipelines->method('pipelineId')->willReturn('pipe-sales');

		$forms = new CampaignLandingForm(l10n: $l10n, destinations: new CampaignFormDestination(pipelines: $pipelines));
		$form  = $forms->forCampaign(campaignId: 'camp-1', campaign: ['name' => 'Open dag']);

		$this->assertSame(expected: ['name', 'email', 'organisation'], actual: array_column($form['fields'], 'id'));
		$this->assertSame(expected: 'Sign up', actual: $form['submitLabel']);
		$this->assertSame(expected: 'lead', actual: $form['destination']['schema']);
		$this->assertSame(expected: 'pipe-sales', actual: $form['destination']['fixed']['pipeline']);
		$this->assertSame(expected: 'Open dag', actual: $form['destination']['fixed']['title']);
		$this->assertSame(expected: 'nl', actual: $forms->languageCode());
	}//end testTheFormCreatesALeadInTheDefaultPipeline()
}//end class
