<?php

/**
 * Pipelinq CampaignLandingForm.
 *
 * The lead-capture form a campaign's landing page carries: the fields and
 * texts the visitor reads, in the language of the request, and the lead a
 * submit creates (CampaignFormDestination, with the default lead pipeline).
 *
 * @category Service
 * @package  OCA\Pipelinq\Service\Marketing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/pipelinq
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Service\Marketing;

use OCP\IL10N;

/**
 * Builds a campaign's landing-page form.
 *
 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
 */
class CampaignLandingForm {

	/**
	 * Constructor.
	 *
	 * @param IL10N                   $l10n         Translates the form labels the visitor reads.
	 * @param CampaignFormDestination $destinations Declares the lead a submit creates.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly CampaignFormDestination $destinations,
	) {
	}//end __construct()

	/**
	 * The fields and texts of the form.
	 *
	 * Name and email are required because a submission without either
	 * cannot become a contact. Organisation is optional and is what makes
	 * the lead worth following up.
	 *
	 * @return array<string, mixed> `fields`, `submitLabel`, `consentText`.
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-campaign-creates-its-landing-page-in-portaliq
	 */
	public function definition(): array {
		return [
			'fields' => [
				['id' => 'name', 'label' => $this->l10n->t('Name'), 'type' => 'text', 'required' => true],
				['id' => 'email', 'label' => $this->l10n->t('Email'), 'type' => 'email', 'required' => true],
				['id' => 'organisation', 'label' => $this->l10n->t('Organisation'), 'type' => 'text', 'required' => false],
			],
			'submitLabel' => $this->l10n->t('Sign up'),
			'consentText' => $this->l10n->t('We use your details to answer your request. You can ask us to delete them at any time.'),
		];
	}//end definition()

	/**
	 * The form of one campaign: its fields, and the lead a submit creates.
	 *
	 * @param string               $campaignId The campaign id.
	 * @param array<string, mixed> $campaign   The campaign row.
	 *
	 * @return array<string, mixed> `fields`, `submitLabel`, `consentText`, `destination`.
	 *
	 * @spec openspec/changes/website-forms-submit-into-tickets/specs/marketing-campaigns/spec.md#requirement-a-landing-page-form-submits-into-a-lead-with-its-contact-and-touchpoint
	 */
	public function forCampaign(string $campaignId, array $campaign): array {
		$form = $this->definition();
		$form['destination'] = $this->destinations->forCampaign(campaignId: $campaignId, campaign: $campaign);

		return $form;
	}//end forCampaign()

	/**
	 * The language the form's texts are in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/marketing-campaigns/spec.md#requirement-a-campaign-creates-its-landing-page-in-portaliq
	 */
	public function languageCode(): string {
		return $this->l10n->getLanguageCode();
	}//end languageCode()
}//end class
