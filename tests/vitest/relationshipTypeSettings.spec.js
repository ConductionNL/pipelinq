// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Relatietypen section on the admin page's Algemeen tab (board PqAdmin):
 * one row per pair, adding a pair, relabelling and removing one, refused
 * while relationships use it.
 *
 * @spec openspec/specs/contact-relationship-mapping/spec.md#requirement-relationship-types-v1
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

vi.hoisted(() => {
	const fill = (text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
	globalThis.t = (app, text, vars) => fill(text, vars)
	globalThis.n = (app, one, many, count, vars) =>
		fill(count === 1 ? one : many, vars).replace('%n', String(count))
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
		},
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h('input', {
					'aria-label': props.label,
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				})
		},
	})
	const select = defineComponent({
		name: 'NcSelect',
		props: { modelValue: { default: null } },
		emits: ['update:modelValue'],
		setup() {
			return () => h('div', { class: 'select-stub' })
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

const { default: RelationshipTypeSettings } =
	await import('../../src/views/settings/RelationshipTypeSettings.vue')

/**
 * Mount the section.
 *
 * @param {object} props The props.
 * @return {object} The wrapper.
 */
function section(props = {}) {
	return mount(RelationshipTypeSettings, {
		props: { config: { relationship_types: '' }, ...props },
		global: { mocks: { t: globalThis.t, n: globalThis.n } },
	})
}

/**
 * The text of each body row's cells.
 *
 * @param {object} wrapper The wrapper.
 * @return {Array<Array<string>>}
 */
function rows(wrapper) {
	return wrapper
		.findAll('tbody tr')
		.map((row) => row.findAll('td').map((cell) => cell.text()))
}

beforeEach(() => {
	settings.store.saveSettings = vi.fn(async (data) => ({ ...data }))
	globalThis.confirm = vi.fn(() => true)
})

describe('the Relatietypen section', () => {
	it('draws the board columns and one row per shipped pair', () => {
		const wrapper = section()
		expect(wrapper.find('h2').text()).toBe('Relationship types')
		expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual([
			'Type',
			'Inverse',
			'Between',
			'Actions',
		])
		expect(rows(wrapper)[1]).toEqual([
			'Ouder',
			'Kind',
			'Person and person',
			'Edit',
		])
		expect(rows(wrapper)[3]).toEqual([
			'Werkgever',
			'Werknemer',
			'Person and organisation',
			'Edit',
		])
		expect(rows(wrapper)).toHaveLength(8)
	})

	it('adds a pair and saves the whole list', async () => {
		const wrapper = section()
		const [type, inverse] = wrapper.findAll('.relationship-types__add input')
		await type.setValue('Adviseur van')
		await inverse.setValue('Klant van')
		await wrapper.find('.relationship-types__add-button').trigger('click')
		await flushPromises()

		const saved = JSON.parse(
			settings.store.saveSettings.mock.calls[0][0].relationship_types,
		)
		expect(
			saved.slice(-2).map((t) => [t.value, t.inverse, t.from, t.to]),
		).toEqual([
			['adviseur van', 'klant van', 'naturalPerson', 'naturalPerson'],
			['klant van', 'adviseur van', 'naturalPerson', 'naturalPerson'],
		])
		expect(rows(wrapper)).toHaveLength(9)
		expect(wrapper.emitted('saved')[0][0]).toHaveProperty('relationship_types')
	})

	it('refuses a name already in use without saving', async () => {
		const wrapper = section()
		await wrapper.findAll('.relationship-types__add input')[0].setValue('Mentor')
		await wrapper.find('.relationship-types__add-button').trigger('click')
		await flushPromises()
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
		expect(wrapper.find('.note').text()).toBe(
			'A relationship type with that name already exists.',
		)
	})

	it('relabels a pair and keeps its identifiers', async () => {
		const wrapper = section()
		const mentorRow = wrapper.findAll('tbody tr')[7]
		await mentorRow.find('button').trigger('click')
		const [label, inverseLabel] = wrapper.findAll('tbody tr')[7].findAll('input')
		await label.setValue('Coach')
		await inverseLabel.setValue('Coachee')
		await wrapper.findAll('tbody tr')[7].findAll('button')[0].trigger('click')
		await flushPromises()

		const saved = JSON.parse(
			settings.store.saveSettings.mock.calls[0][0].relationship_types,
		)
		expect(
			saved
				.filter((t) => t.value === 'mentor' || t.value === 'mentee')
				.map((t) => [t.value, t.label]),
		).toEqual([
			['mentor', 'Coach'],
			['mentee', 'Coachee'],
		])
		expect(rows(wrapper)[7]).toEqual([
			'Coach',
			'Coachee',
			'Person and person',
			'Edit',
		])
	})

	it('refuses to remove a pair while relationships use it', async () => {
		const usageCheck = vi.fn(async (value) => (value === 'kind' ? 2 : 1))
		const wrapper = section({ usageCheck })
		await wrapper.findAll('tbody tr')[1].find('button').trigger('click')
		await wrapper.findAll('tbody tr')[1].findAll('button')[2].trigger('click')
		await flushPromises()

		expect(usageCheck.mock.calls.map((c) => c[0])).toEqual(['ouder', 'kind'])
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
		expect(wrapper.find('.note').text()).toBe(
			'"Ouder" cannot be removed: 3 relationships use it.',
		)
	})

	it('removes an unused pair after confirmation', async () => {
		const wrapper = section({ usageCheck: vi.fn(async () => 0) })
		await wrapper.findAll('tbody tr')[1].find('button').trigger('click')
		await wrapper.findAll('tbody tr')[1].findAll('button')[2].trigger('click')
		await flushPromises()

		expect(globalThis.confirm).toHaveBeenCalled()
		const saved = JSON.parse(
			settings.store.saveSettings.mock.calls[0][0].relationship_types,
		)
		expect(saved.some((t) => t.value === 'ouder' || t.value === 'kind')).toBe(
			false,
		)
		expect(rows(wrapper)).toHaveLength(7)
	})

	it('reads the configured list', () => {
		const wrapper = section({
			config: {
				relationship_types:
					'[{"value":"buur","label":"Buur","from":"naturalPerson","to":"naturalPerson"}]',
			},
		})
		expect(rows(wrapper)).toEqual([
			['Buur', 'Buur', 'Person and person', 'Edit'],
		])
	})
})
