/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The till's customer lookup settings as one shared fields section
 * (CnSettingsFieldsSection): the settings page on /admin/pos-customer-link and
 * the pos-lookup tab of the admin settings both mount it, so the form is
 * declared once.
 *
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 */

import { CnSettingsFieldsSection } from '@conduction/nextcloud-vue'
import { h } from 'vue'

/** The history depths a cashier can be shown. */
export const HISTORY_DEPTHS = [5, 10, 20, 50]

/**
 * The props of the lookup section: read with GET and saved with POST on
 * /api/admin/pos-customer-settings, whose answer wraps the values in `settings`.
 *
 * @return {object} Props for CnSettingsFieldsSection.
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 */
export function posCustomerSettingsProps() {
	return {
		appId: 'pipelinq',
		name: t('pipelinq', 'Customer lookup at the till'),
		description: t(
			'pipelinq',
			'Set how cashiers search for customers, how much purchase history they see at checkout and how marketing consent goes to the linked contact.',
		),
		url: '/apps/pipelinq/api/admin/pos-customer-settings',
		saveMethod: 'POST',
		valuesPath: 'settings',
		saveAll: true,
		fields: [
			{
				key: 'customerSearchFields',
				label: t('pipelinq', 'Search fields'),
				type: 'checkboxes',
				required: true,
				hint: t('pipelinq', 'At least one search field is required.'),
				default: ['name', 'email', 'phone'],
				options: [
					{ value: 'name', label: t('pipelinq', 'Name') },
					{ value: 'email', label: t('pipelinq', 'Email address') },
					{ value: 'phone', label: t('pipelinq', 'Phone') },
				],
			},
			{
				key: 'customerHistoryDepth',
				label: t('pipelinq', 'Purchase history depth'),
				type: 'select',
				required: true,
				default: 10,
				options: HISTORY_DEPTHS.map((n) => ({
					value: n,
					label: t('pipelinq', 'Last {n} transactions', { n }),
				})),
			},
			{
				key: 'enablePipelinqSync',
				label: t('pipelinq', 'Automatically sync marketing consent to the linked contact.'),
				type: 'switch',
				default: true,
			},
			{
				key: 'requireCustomerForOnAccount',
				label: t('pipelinq', 'Require a customer for on-account transactions.'),
				type: 'switch',
				default: true,
			},
		],
	}
}

/**
 * The props of the note that says where cashiers see these settings, with a
 * link to the till.
 *
 * @return {object} Props for CnSettingsFieldsSection.
 * @spec openspec/specs/pos-customer-link/spec.md#REQ-PCL-006
 */
export function posTillNoteProps() {
	return {
		name: t('pipelinq', 'Where cashiers see this'),
		description: t(
			'pipelinq',
			'The customer card at the till: the search, the purchase history and the consent question.',
		),
		fields: [
			{
				key: 'openTill',
				label: t('pipelinq', 'Open the till'),
				type: 'action',
				href: '/apps/pipelinq/pos/new',
			},
		],
	}
}

/**
 * A section component for the registry, CnSettingsFieldsSection with the given
 * props.
 *
 * @param {string} name The component name.
 * @param {() => object} propsOf Returns the section's props.
 * @return {object} The component.
 */
function fieldsSection(name, propsOf) {
	return {
		name,
		render() {
			return h(CnSettingsFieldsSection, propsOf())
		},
	}
}

/** The lookup form, as the settings page and the admin tab mount it. */
export const PosCustomerSettingsSection = fieldsSection('PosCustomerSettingsSection', posCustomerSettingsProps)

/** The till note with its link. */
export const PosTillNoteSection = fieldsSection('PosTillNoteSection', posTillNoteProps)
