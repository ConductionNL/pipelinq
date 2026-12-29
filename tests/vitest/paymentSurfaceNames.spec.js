// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page names its two payment surfaces differently: the payment
 * providers (who processes the money) and the payment methods at the till
 * (how a customer pays), each in English and Dutch, and neither under the old
 * "Betalingsmethoden" or "POS betaalmethoden" label.
 *
 * @spec openspec/specs/nav-ia-cleanup/spec.md#requirement-the-two-payment-surfaces-name-themselves
 */

import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.hoisted(() => {
	globalThis.t = (app, text) => String(text)
})

vi.mock('@nextcloud/vue', () => {
	const stub = (name) => ({ name, render: () => h('div') })
	return {
		NcButton: stub('NcButton'),
		NcCheckboxRadioSwitch: stub('NcCheckboxRadioSwitch'),
		NcLoadingIcon: stub('NcLoadingIcon'),
		NcSelect: stub('NcSelect'),
		NcTextField: stub('NcTextField'),
		NcSettingsSection: {
			name: 'NcSettingsSection',
			props: ['name', 'description'],
			render() {
				return h('section', [h('h2', this.name), h('p', this.description)])
			},
		},
	}
})
vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: {
		name: 'CnSettingsSection',
		props: ['name', 'description'],
		render() {
			return h('section', [h('h2', this.name), h('p', this.description)])
		},
	},
}))
vi.mock('vue-material-design-icons/Refresh.vue', () => ({ default: {} }))
vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn().mockResolvedValue({ data: {} }) },
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('../../src/services/posPaymentApi.js', () => ({
	listProviders: vi.fn().mockResolvedValue([]),
	testConnection: vi.fn(),
	updateProvider: vi.fn(),
}))
vi.mock('../../src/views/pos/PosTenderTypeList.vue', () => ({
	default: {
		name: 'PosTenderTypeList',
		methods: { createNew() {} },
		render: () => h('div'),
	},
}))

const { default: PaymentSettingsForm } =
	await import('../../src/views/settings/PaymentSettingsForm.vue')
const { default: PosTenderTypeManager } =
	await import('../../src/views/settings/PosTenderTypeManager.vue')

const nl = JSON.parse(
	readFileSync(resolve(__dirname, '../../l10n/source/nl.json'), 'utf8'),
)
const nlCatalogue = nl.translations ?? nl

describe('the two payment surfaces of the admin page', () => {
	const mountSection = (component) =>
		mount(component, { global: { mocks: { t: globalThis.t } } })

	it('names the providers section and the till section apart', () => {
		const providers = mountSection(PaymentSettingsForm)
		const till = mountSection(PosTenderTypeManager)

		expect(providers.find('h2').text()).toBe('Payment providers (PSP)')
		expect(till.find('h2').text()).toBe('Payment methods at the till')
		expect(providers.find('p').text()).toContain('Who processes the money')
		expect(till.find('p').text()).toContain('How a customer can pay at the till')
	})

	it('names them in Dutch as the payment providers and the payment methods at the till', () => {
		expect(nlCatalogue['Payment providers (PSP)']).toBe('Betaalproviders (PSP)')
		expect(nlCatalogue['Payment methods at the till']).toBe(
			'Betaalwijzen aan de kassa',
		)
	})

	it('labels neither section with the old names', () => {
		const names = [
			mountSection(PaymentSettingsForm).find('h2').text(),
			mountSection(PosTenderTypeManager).find('h2').text(),
			nlCatalogue['Payment providers (PSP)'],
			nlCatalogue['Payment methods at the till'],
		]

		for (const name of names) {
			expect(name).not.toMatch(/Betalingsmethoden|POS betaalmethoden/)
		}
	})
})
