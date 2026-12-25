// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Feestdagenkalender section on the admin page's Algemeen tab (board
 * PqAdmin): the coming days with their kind, the national calendar, adding
 * and removing an own closing day.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-an-admin-keeps-the-closing-days-on-the-admin-page
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
})

const http = vi.hoisted(() => ({ get: null }))
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...args) => http.get(...args) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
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
					h('p', { class: 'desc' }, props.description),
					slots.actions?.(),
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
	const plain = (name, tag) =>
		defineComponent({
			name,
			setup(props, { slots }) {
				return () => h(tag, { class: name }, slots.default?.())
			},
		})
	const select = defineComponent({
		name: 'NcSelect',
		props: {
			modelValue: { default: null },
			options: { type: Array, default: () => [] },
		},
		emits: ['update:modelValue'],
		setup(props) {
			return () =>
				h('div', { class: 'select-stub', 'data-value': props.modelValue })
		},
	})
	const field = defineComponent({
		name: 'NcTextField',
		props: { modelValue: { type: String, default: '' } },
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h('input', {
					class: 'name',
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				})
		},
	})
	const date = defineComponent({
		name: 'NcDateTimePickerNative',
		props: { modelValue: { default: null } },
		emits: ['update:modelValue'],
		setup() {
			return () => h('input', { class: 'date' })
		},
	})
	return {
		NcButton: button,
		NcDateTimePickerNative: date,
		NcLoadingIcon: plain('NcLoadingIcon', 'span'),
		NcNoteCard: plain('NcNoteCard', 'div'),
		NcSelect: select,
		NcTextField: field,
	}
})

const { default: HolidayCalendarSettings } =
	await import('../../src/views/settings/HolidayCalendarSettings.vue')

const DAYS = [
	{ date: '2027-04-27', name: 'Koningsdag', kind: 'national' },
	{ date: '2027-05-14', name: 'Zuiddrechtse Dag', kind: 'own' },
]

/**
 * Mount the section over a stored overrides value.
 *
 * @param {string} overrides The stored value.
 * @return {Promise<object>} The wrapper, after the list loaded.
 */
async function section(overrides = '') {
	const wrapper = mount(HolidayCalendarSettings, {
		props: { config: { sla_tenant_holiday_overrides: overrides } },
		global: { mocks: { t: globalThis.t } },
	})
	await flushPromises()
	return wrapper
}

beforeEach(() => {
	http.get = vi.fn(async () => ({
		data: { calendar: 'nl-feestdagen-rijksoverheid', days: DAYS },
	}))
	settings.store.saveSettings = vi.fn(async (data) => ({ ...data }))
	globalThis.confirm = vi.fn(() => true)
})

describe('the Feestdagenkalender section', () => {
	it('lists the coming days with their kind; only an own day can be removed', async () => {
		const wrapper = await section()
		expect(http.get).toHaveBeenCalledWith('/apps/pipelinq/api/settings/holidays')
		expect(wrapper.find('h2').text()).toBe('Holiday calendar')
		expect(wrapper.find('.desc').text()).toBe(
			'Deadlines skip these days, as they skip the weekend.',
		)
		const rows = wrapper.findAll('.holiday-calendar__day')
		expect(
			rows.map((r) => [
				r.find('.holiday-calendar__name').text(),
				r.find('.holiday-calendar__kind').text(),
			]),
		).toEqual([
			['Koningsdag', 'national'],
			['Zuiddrechtse Dag', 'own closing day'],
		])
		expect(rows[0].find('.holiday-calendar__actions button').exists()).toBe(
			false,
		)
		expect(rows[1].find('.holiday-calendar__actions button').text()).toBe(
			'Remove',
		)
		expect(wrapper.find('.select-stub').attributes('data-value')).toBe(
			'nl-feestdagen-rijksoverheid',
		)
	})

	it('adds a closing day under * and reloads the list', async () => {
		const wrapper = await section()
		await wrapper.find('section > button').trigger('click')
		wrapper
			.findComponent({ name: 'NcDateTimePickerNative' })
			.vm.$emit('update:modelValue', new Date(2027, 0, 2))
		await wrapper.find('input.name').setValue('Brugdag')
		await wrapper.findAll('.holiday-calendar__add button')[0].trigger('click')
		await flushPromises()

		const saved = settings.store.saveSettings.mock.calls[0][0]
		expect(JSON.parse(saved.sla_tenant_holiday_overrides)).toEqual({
			'*': [{ date: '2027-01-02', name: 'Brugdag' }],
		})
		expect(http.get).toHaveBeenCalledTimes(2)
		expect(wrapper.find('.holiday-calendar__add').exists()).toBe(false)
	})

	it('removes an own closing day after confirmation', async () => {
		const wrapper = await section(
			JSON.stringify({
				'*': [{ date: '2027-05-14', name: 'Zuiddrechtse Dag' }],
			}),
		)
		await wrapper
			.findAll('.holiday-calendar__day')[1]
			.find('button')
			.trigger('click')
		await flushPromises()

		expect(globalThis.confirm).toHaveBeenCalled()
		expect(
			JSON.parse(
				settings.store.saveSettings.mock.calls[0][0]
					.sla_tenant_holiday_overrides,
			),
		).toEqual({ '*': [] })
	})

	it('sets the national calendar to none', async () => {
		const wrapper = await section()
		http.get = vi.fn(async () => ({ data: { calendar: 'none', days: [] } }))
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', 'none')
		await flushPromises()

		expect(settings.store.saveSettings).toHaveBeenCalledWith({
			sla_default_holiday_calendar: 'none',
		})
		expect(wrapper.find('.holiday-calendar__empty').text()).toBe(
			'No holidays or closing days in the coming twelve months.',
		)
	})
})
