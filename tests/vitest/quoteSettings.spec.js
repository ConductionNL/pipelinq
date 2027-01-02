// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Offertes section on the admin page's Algemeen tab (board PqAdmin):
 * number format with the next number, days valid, default VAT rate and PDF
 * folder, saved together; a value that would break quotes is named and not
 * saved. Also the rules the page shares with the server.
 *
 * @spec openspec/specs/product-catalog-quoting/spec.md#requirement-an-admin-sets-how-quotes-are-numbered-how-long-they-hold-their-default-vat-rate-and-where-the-pdf-goes-req-qset-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { defaultValidUntil } from '../../src/services/quotes.js'
import {
	daysProblem,
	folderProblem,
	formatProblem,
	formatQuoteNumber,
	quoteSettingsOf,
	quoteValidDays,
} from '../../src/services/quoteSettings.js'

vi.hoisted(() => {
	const fill = (text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.t = (app, text, vars) => fill(text, vars)
})

const settings = vi.hoisted(() => ({ store: { error: null, saveSettings: null } }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => settings.store,
}))

vi.mock('@conduction/nextcloud-vue', () => ({
	CnSettingsSection: defineComponent({
		name: 'CnSettingsSection',
		props: {
			name: { type: String, default: '' },
			description: { type: String, default: '' },
		},
		setup(props, { slots }) {
			return () =>
				h('section', [
					h('h2', props.name),
					h('p', props.description),
					slots.default?.(),
				])
		},
	}),
}))

vi.mock('@nextcloud/vue', () => {
	const button = defineComponent({
		name: 'NcButton',
		props: { disabled: { type: Boolean, default: false } },
		emits: ['click'],
		setup(props, { slots, emit }) {
			return () =>
				h(
					'button',
					{ disabled: props.disabled, onClick: () => emit('click') },
					slots.default?.(),
				)
		},
	})
	const field = defineComponent({
		name: 'NcTextField',
		props: {
			modelValue: { type: String, default: '' },
			label: { type: String, default: '' },
			helperText: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h('label', { class: 'field' }, [
					h('input', {
						'aria-label': props.label,
						value: props.modelValue,
						onInput: (e) => emit('update:modelValue', e.target.value),
					}),
					h('span', { class: 'help' }, props.helperText),
				])
		},
	})
	const select = defineComponent({
		name: 'NcSelect',
		props: {
			modelValue: { default: null },
			options: { type: Array, default: () => [] },
			inputLabel: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h(
					'select',
					{
						'aria-label': props.inputLabel,
						value: props.modelValue,
						onChange: (e) => emit('update:modelValue', e.target.value),
					},
					props.options.map((o) => h('option', { value: o.id }, o.label)),
				)
		},
	})
	const note = defineComponent({
		name: 'NcNoteCard',
		setup(props, { slots }) {
			return () => h('div', { class: 'note' }, slots.default?.())
		},
	})
	return {
		NcButton: button,
		NcTextField: field,
		NcSelect: select,
		NcNoteCard: note,
	}
})

const { default: QuoteSettings } =
	await import('../../src/views/settings/QuoteSettings.vue')

/**
 * Mount the section.
 *
 * @param {object} config The app configuration.
 * @return {object} The wrapper.
 */
function section(config = { quote_number_next_sequence: '142' }) {
	return mount(QuoteSettings, {
		props: { config },
		global: { mocks: { t: globalThis.t } },
	})
}

const year = new Date().getFullYear()

beforeEach(() => {
	settings.store.saveSettings = vi.fn(async (data) => ({ ...data }))
	settings.store.error = null
})

describe('the Offertes section', () => {
	it('draws the board fields with the defaults and the next number', () => {
		const wrapper = section()
		expect(wrapper.find('h2').text()).toBe('Quotes')
		const inputs = wrapper.findAll('input')
		expect(inputs.map((i) => i.attributes('aria-label'))).toEqual([
			'Number format',
			'Valid (days)',
			'PDF folder',
		])
		expect(inputs[0].element.value).toBe('OFF-{jaar}-{volgnummer:4}')
		expect(inputs[1].element.value).toBe('30')
		expect(wrapper.findAll('.help')[0].text()).toBe(`Next: OFF-${year}-0142`)
		expect(wrapper.findAll('option').map((o) => o.text())).toEqual([
			'21%',
			'9%',
			'0%, exempt',
		])
		expect(wrapper.find('button').text()).toBe('Save quote settings')
	})

	it('labels the VAT options with the rates the admin set', () => {
		const wrapper = section({ vat_rates: '{"high":20,"low":6}' })
		expect(wrapper.findAll('option').map((o) => o.text())).toEqual([
			'20%',
			'6%',
			'0%, exempt',
		])
	})

	it('saves the four values together', async () => {
		const wrapper = section()
		const inputs = wrapper.findAll('input')
		await inputs[0].setValue('Q-{jaar}-{volgnummer:6}')
		await inputs[1].setValue('14')
		await wrapper.find('select').setValue('low')
		await inputs[2].setValue(' /Pipelinq/Offertes/{jaar} ')
		expect(wrapper.findAll('.help')[0].text()).toBe(`Next: Q-${year}-000142`)
		await wrapper.find('button').trigger('click')
		await flushPromises()

		expect(settings.store.saveSettings).toHaveBeenCalledWith({
			quote_number_format: 'Q-{jaar}-{volgnummer:6}',
			quote_valid_days: '14',
			quote_default_vat_class: 'low',
			quote_pdf_folder: '/Pipelinq/Offertes/{jaar}',
		})
		expect(wrapper.find('.note').text()).toBe('Quote settings saved.')
		expect(wrapper.emitted('saved')).toHaveLength(1)
	})

	it('names a breaking value and does not save', async () => {
		const wrapper = section()
		await wrapper.findAll('input')[0].setValue('OFF-{volgnummer}')
		expect(wrapper.findAll('.help')[0].text()).toBe(
			'The number format holds {jaar} and {volgnummer} once each',
		)
		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
		await wrapper.find('button').trigger('click')
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
	})

	it('says so when the server refuses', async () => {
		settings.store.saveSettings = vi.fn(async () => null)
		settings.store.error = 'Request failed with status code 400'
		const wrapper = section()
		await wrapper.find('button').trigger('click')
		await flushPromises()
		expect(wrapper.find('.note').text()).toBe(
			'The quote settings could not be saved.',
		)
	})

	it('sits on the Algemeen tab after Feestdagenkalender, before Support (board order)', () => {
		const tab = readFileSync(
			resolve(__dirname, '../../src/views/settings/tabs/GeneralTab.vue'),
			'utf8',
		)
		const holidays = tab.indexOf('<HolidayCalendarSettings')
		const quotes = tab.indexOf('<QuoteSettings')
		const support = tab.indexOf("t('pipelinq', 'Support')")
		expect(holidays).toBeGreaterThan(-1)
		expect(quotes).toBeGreaterThan(holidays)
		expect(support).toBeGreaterThan(quotes)
	})
})

describe('the quote settings rules', () => {
	it('fills in the tokens as the server does', () => {
		expect(formatQuoteNumber('OFF-{jaar}-{volgnummer:4}', 2026, 42)).toBe(
			'OFF-2026-0042',
		)
		expect(formatQuoteNumber('Q-{year}-{number:6}', 2026, 142)).toBe(
			'Q-2026-000142',
		)
		expect(formatQuoteNumber('{jaar}.{volgnummer}', 2026, 7)).toBe('2026.7')
	})

	it('names the problems the server refuses', () => {
		expect(formatProblem('OFF-{jaar}-{volgnummer:4}')).toBe('')
		expect(formatProblem('OFF-{jaar}')).toBe(
			'The number format holds {jaar} and {volgnummer} once each',
		)
		expect(formatProblem('{jaar}/{volgnummer}')).toBe(
			'The number format holds {jaar} and {volgnummer} once each',
		)
		expect(formatProblem('{jaar}-{volgnummer}-{klant}')).toBe(
			'The number format holds {jaar} and {volgnummer} once each',
		)
		expect(formatProblem(' ')).toBe('Enter a number format')
		expect(daysProblem('30')).toBe('')
		for (const days of ['0', '366', '7.5', '']) {
			expect(daysProblem(days)).toBe('Enter a number of days from 1 to 365')
		}
		expect(folderProblem('')).toBe('')
		expect(folderProblem('/Pipelinq/Offertes/{jaar}')).toBe('')
		for (const folder of ['Pipelinq/../x', 'a//b', 'Offertes:2026', '/']) {
			expect(folderProblem(folder)).toBe(
				'The PDF folder is a folder in Files, such as /Pipelinq/Offertes/{jaar}',
			)
		}
	})

	it('reads the settings with their defaults', () => {
		expect(quoteSettingsOf({})).toEqual({
			format: 'OFF-{jaar}-{volgnummer:4}',
			days: '30',
			vatClass: 'high',
			folder: '',
			nextSequence: 1,
		})
		expect(
			quoteSettingsOf({
				quote_default_vat_class: 'zero',
				quote_number_next_sequence: '7',
			}).vatClass,
		).toBe('high')
		expect(quoteValidDays(null)).toBe(30)
		expect(quoteValidDays({ quote_valid_days: '14' })).toBe(14)
		expect(quoteValidDays({ quote_valid_days: '0' })).toBe(30)
	})

	it('dates the send dialog with the admin days', () => {
		const today = new Date(2026, 10, 17)
		expect(defaultValidUntil(today).getDate()).toBe(17)
		expect(defaultValidUntil(today, 14)).toEqual(new Date(2026, 11, 1))
	})
})
