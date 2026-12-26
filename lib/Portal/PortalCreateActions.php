<?php

/**
 * The create-request and create-complaint forms of the client portal.
 *
 * @category Portal
 * @package  OCA\Pipelinq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Pipelinq\Portal;

/**
 * The two intake actions a client files through the portal, each with its
 * whitelisted fields; moved out of PortalContributionProvider so that class
 * stays under the method limit. Behaviour is unchanged.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
final class PortalCreateActions {
	/**
	 * The OpenRegister register slug the tickets live in.
	 *
	 * @var string
	 */
	private const REGISTER = 'pipelinq';

	/**
	 * Submitting a request for the organisation, with whitelisted intake fields only.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalRequestTypes is a stateless
	 *  declaration builder over constants; there is nothing to inject.
	 */
	public function request(): array {
		// Board conduction/PtTicketNew: attachments and the steps.
		return PortalRequestTypes::withSteps(action: [
			'id' => 'createRequest',
			'type' => 'create',
			'label' => 'Een verzoek indienen namens je organisatie',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Stamped server-side over the whitelisted client payload, so a
			// client can never file a complaint or contactmoment through the
			// request form. `ticketType` is required on the schema and is
			// deliberately NOT a whitelisted field.
			'defaults' => ['ticketType' => 'request'],
			// The owner stamp: portaliq writes the subject's own
			// `clientId` claim into `client`, the field `clientRequests`
			// is scoped on. Without it the ticket was saved with no
			// client and never showed in the resident's own list; a
			// subject without the claim is now refused instead.
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			// The request type and its per-type fields (PortalRequestTypes)
			// follow the three intake fields.
			'fields' => [
				'title',
				'description',
				'category',
				...PortalRequestTypes::fields(),
			],
			'fieldConfigs' => $this->requestFieldConfigs(),
			'optionsProviders' => [
				...PortalRequestTypes::optionsProviders(),
				'category' => $this->requestCategoryOptions(),
			],
			'submitLabel' => 'Verzoek indienen',
			'successMessage' => 'Je verzoek is ingediend',
		]);
	}//end request()

	/**
	 * The create-request form's field config (contribution-manifest-v3); it may only describe whitelisted fields.
	 *
	 * @return array<string, mixed> The config by field.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PortalRequestTypes is a stateless
	 *  declaration builder over constants; there is nothing to inject.
	 */
	private function requestFieldConfigs(): array {
		return [
			'title' => [
				'label' => 'Onderwerp',
				'required' => true,
				'size' => 'large',
				'placeholder' => 'Waar gaat je verzoek over?',
			],
			'description' => [
				'label' => 'Omschrijving',
				'required' => true,
				'size' => 'full',
				'placeholder' => 'Beschrijf je verzoek zo volledig mogelijk',
			],
			'category' => ['label' => 'Categorie'],
			...PortalRequestTypes::fieldConfigs(),
		];
	}//end requestFieldConfigs()

	/**
	 * The category dropdown of the create-request form: a static enum, as no live picker is needed.
	 *
	 * @return array<string, mixed> The static options provider.
	 */
	private function requestCategoryOptions(): array {
		return [
			'type' => 'static',
			'options' => [
				['value' => 'Support', 'label' => 'Support'],
				['value' => 'Facturatie', 'label' => 'Facturatie'],
				['value' => 'Technisch', 'label' => 'Technisch'],
				['value' => 'Accountbeheer', 'label' => 'Accountbeheer'],
				['value' => 'Sales', 'label' => 'Sales'],
				['value' => 'Integratie', 'label' => 'Integratie'],
			],
		];
	}//end requestCategoryOptions()

	/**
	 * Submitting a complaint for the organisation, with whitelisted intake fields only.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function complaint(): array {
		return [
			'id' => 'createComplaint',
			'type' => 'create',
			'label' => 'Een klacht indienen namens je organisatie',
			'register' => self::REGISTER,
			'schema' => 'ticket',
			// Stamped server-side (see createRequest).
			'defaults' => ['ticketType' => 'complaint'],
			// The owner stamp `clientComplaints` reads (see createRequest).
			'scopeField' => 'client',
			'scopeClaim' => 'clientId',
			// The complaint's classification is `complaintCategory` on the
			// unified ticket — the supertype's plain `category` is the
			// REQUEST's free-text category and is not part of this intake.
			'fields' => [
				'title',
				'description',
				'complaintCategory',
			],
		];
	}//end complaint()
}//end class
