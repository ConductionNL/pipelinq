// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Look up a company abroad" under the prospect list (board PqProspects):
 * a name and a country search that country's register, and Create
 * organisation makes the company an organisation with its name, address,
 * registration number and country.
 *
 * @spec openspec/changes/archive/2026-12-06-specify-capability-rows/tasks.md#task-7.1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const axios = vi.hoisted(() => ({ get: vi.fn() }))
const sync = vi.hoisted(() => ({ createWithContact: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('../../src/services/contactSyncApi.js', () => sync)
vi.mock('@nextcloud/l10n', () => ({
	getLanguage: () => 'nl',
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_all, key) => vars[key] ?? `{${key}}`),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['disabled', 'type'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{
					disabled: this.disabled,
					type: this.type || 'button',
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	},
	NcTextField: {
		name: 'NcTextField',
		props: ['modelValue', 'label'],
		emits: ['update:modelValue'],
		render() {
			return h('input', {
				value: this.modelValue,
				onInput: (e) => this.$emit('update:modelValue', e.target.value),
			})
		},
	},
	NcSelect: {
		name: 'NcSelect',
		props: ['modelValue', 'options'],
		render() {
			return h('select', { 'data-value': this.modelValue })
		},
	},
}))

const { default: CompanyAbroadLookup } =
	await import('../../src/views/prospects/CompanyAbroadLookup.vue')
const { clientFromCompanyAbroad, countryOptions, registerLine } =
	await import('../../src/services/companyAbroad.js')

const AACHEN = {
	name: 'Stadt Aachen Verkehrsbetriebe GmbH',
	registrationNumber: 'HRB 1234',
	place: 'Aachen',
	address: 'Neuköllner Straße 1, 52068 Aachen',
	country: 'DE',
	active: true,
}

beforeEach(() => {
	axios.get.mockReset()
	sync.createWithContact.mockReset()
	dialogs.showError.mockReset()
	dialogs.showSuccess.mockReset()
})

describe('look up a company abroad', () => {
	it('searches the chosen country for the typed name and draws the register line and status', async () => {
		axios.get.mockResolvedValue({
			data: {
				results: [
					AACHEN,
					{
						...AACHEN,
						name: 'Alte GmbH',
						registrationNumber: 'HRB 9',
						active: false,
					},
				],
			},
		})
		const push = vi.fn()
		const wrapper = mount(CompanyAbroadLookup, {
			global: { mocks: { $router: { push } } },
		})

		await wrapper.get('input').setValue('Aachen')
		await wrapper.get('form').trigger('submit')
		await flushPromises()

		expect(axios.get.mock.calls[0][1]).toEqual({
			params: { name: 'Aachen', country: 'DE' },
		})
		const rows = wrapper.findAll(
			'[data-testid="company-abroad-results"] tbody tr',
		)
		expect(rows.map((row) => row.text())).toEqual([
			expect.stringContaining(
				'Stadt Aachen Verkehrsbetriebe GmbHHRB 1234 · Aachenactive',
			),
			expect.stringContaining('Alte GmbHHRB 9 · Aacheninactive'),
		])

		sync.createWithContact.mockResolvedValue({ id: 'client-9' })
		await wrapper
			.get('[data-testid="company-abroad-create-HRB 1234"]')
			.trigger('click')
		await flushPromises()

		expect(sync.createWithContact).toHaveBeenCalledWith('client', {
			name: 'Stadt Aachen Verkehrsbetriebe GmbH',
			type: 'organization',
			country: 'DE',
			address: 'Neuköllner Straße 1, 52068 Aachen',
			place: 'Aachen',
			notes: 'DE register: HRB 1234 (OpenCorporates)',
		})
		expect(push).toHaveBeenCalledWith({
			name: 'ClientDetail',
			params: { id: 'client-9' },
		})
		expect(wrapper.emitted('created')[0][0]).toEqual({ id: 'client-9' })
	})

	it("says so when the register finds nothing, and shows the server's refusal", async () => {
		axios.get.mockResolvedValueOnce({ data: { results: [] } })
		const wrapper = mount(CompanyAbroadLookup)
		await wrapper.get('input').setValue('Nobody')
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[data-testid="company-abroad-none"]').text()).toBe(
			'No company found in this register.',
		)

		axios.get.mockRejectedValueOnce({
			response: { data: { message: 'Choose the country of the company.' } },
		})
		await wrapper.get('form').trigger('submit')
		await flushPromises()
		expect(wrapper.get('[role="alert"]').text()).toBe(
			'Choose the country of the company.',
		)
	})

	it("offers the covered countries by name in the reader's language, without the Netherlands", () => {
		const options = countryOptions('nl')
		expect(options.find((o) => o.id === 'DE').label).toBe('Duitsland')
		expect(options.some((o) => o.id === 'NL')).toBe(false)
		expect(options.map((o) => o.label)).toEqual(
			[...options.map((o) => o.label)].sort((a, b) =>
				a.localeCompare(b, 'nl'),
			),
		)
	})

	it('makes the create fields and the register line from what the register answers', () => {
		expect(
			clientFromCompanyAbroad({
				name: ' X GmbH ',
				country: 'at',
				registrationNumber: 'FN 1',
			}),
		).toEqual({
			name: 'X GmbH',
			type: 'organization',
			country: 'AT',
			notes: 'AT register: FN 1 (OpenCorporates)',
		})
		expect(registerLine({ registrationNumber: 'FN 1' })).toBe('FN 1')
	})
})
