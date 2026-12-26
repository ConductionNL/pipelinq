// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Notitiesjablonen section on the admin page's Algemeen tab (board
 * PqAdmin): Naam, Voor, Soort notitie per template, adding, editing and
 * deleting one; each change saves the whole list.
 *
 * @spec openspec/specs/entity-notes/spec.md#requirement-note-templates-enterprise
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
					slots.actions?.(),
					h('p', props.description),
					slots.default?.(),
				])
		},
	}),
}))

vi.mock('@nextcloud/vue', () => {
	const button = defineComponent({
		name: 'NcButton',
		props: {
			disabled: { type: Boolean, default: false },
			type: { type: String, default: 'button' },
		},
		emits: ['click'],
		setup(props, { slots, emit, attrs }) {
			return () =>
				h(
					'button',
					{
						...attrs,
						type: props.type,
						disabled: props.disabled,
						onClick: () => emit('click'),
					},
					slots.default?.(),
				)
		},
	})
	const input = (tag) =>
		defineComponent({
			name: tag === 'textarea' ? 'NcTextArea' : 'NcTextField',
			props: {
				modelValue: { type: String, default: '' },
				label: { type: String, default: '' },
			},
			emits: ['update:modelValue'],
			setup(props, { emit }) {
				return () =>
					h(tag, {
						'aria-label': props.label,
						value: props.modelValue,
						onInput: (e) => emit('update:modelValue', e.target.value),
					})
			},
		})
	const select = defineComponent({
		name: 'NcSelect',
		props: {
			modelValue: { default: null },
			inputLabel: { type: String, default: '' },
		},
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
		NcTextField: input('input'),
		NcTextArea: input('textarea'),
		NcSelect: select,
		NcNoteCard: note,
	}
})

const { default: NoteTemplateSettings } =
	await import('../../src/views/settings/NoteTemplateSettings.vue')

/**
 * @param {object} props The props.
 * @return {object} The wrapper.
 */
function section(props = {}) {
	return mount(NoteTemplateSettings, {
		props: { config: { note_templates: '' }, ...props },
		global: { mocks: { t: globalThis.t, n: globalThis.n } },
	})
}

/**
 * @param {object} wrapper The wrapper.
 * @return {Array<Array<string>>} The text of each body row's first three cells.
 */
function rows(wrapper) {
	return wrapper.findAll('[data-testid="note-templates-row"]').map((row) =>
		row
			.findAll('td')
			.slice(0, 3)
			.map((cell) => cell.text()),
	)
}

/**
 * @return {Array<object>} The list the last save wrote.
 */
function lastSaved() {
	const calls = settings.store.saveSettings.mock.calls
	return JSON.parse(calls[calls.length - 1][0].note_templates)
}

beforeEach(() => {
	settings.store.saveSettings = vi.fn(async (data) => ({ ...data }))
	globalThis.confirm = vi.fn(() => true)
})

describe('the Notitiesjablonen section', () => {
	it('draws the board columns and the shipped templates', () => {
		const wrapper = section()
		expect(wrapper.find('h2').text()).toBe('Note templates')
		expect(wrapper.findAll('thead th').map((th) => th.text())).toEqual([
			'Name',
			'For',
			'Kind of note',
			'Actions',
		])
		expect(rows(wrapper)).toEqual([
			['Eerste contact', 'All', 'Conversation'],
			['Terugbelgesprek', 'All', 'Conversation'],
			['Klachtafhandeling', 'Client', 'Written note'],
			['Kwalificatiegesprek', 'Lead', 'Conversation'],
			['Voorstel verstuurd', 'Lead', 'Email'],
		])
	})

	it('adds a template and saves the whole list', async () => {
		const wrapper = section()
		await wrapper.find('[data-testid="note-templates-add"]').trigger('click')
		await wrapper
			.find('[data-testid="note-templates-form"] input')
			.setValue('Afspraak gemaakt')
		await wrapper
			.find('[data-testid="note-templates-form"] textarea')
			.setValue('Afspraak op [datum].')
		await wrapper.find('[data-testid="note-templates-form"]').trigger('submit')
		await flushPromises()

		const saved = lastSaved()
		expect(saved).toHaveLength(6)
		expect(saved[5]).toEqual({
			id: 'afspraak-gemaakt',
			name: 'Afspraak gemaakt',
			for: 'all',
			kind: 'note',
			body: 'Afspraak op [datum].',
		})
		expect(rows(wrapper)[5]).toEqual(['Afspraak gemaakt', 'All', 'Written note'])
		expect(wrapper.find('[data-testid="note-templates-form"]').exists()).toBe(
			false,
		)
		expect(wrapper.emitted('saved')[0][0]).toHaveProperty('note_templates')
	})

	it('refuses a template without a text, or with a name in use, without saving', async () => {
		const wrapper = section()
		await wrapper.find('[data-testid="note-templates-add"]').trigger('click')
		await wrapper
			.find('[data-testid="note-templates-form"] input')
			.setValue('Nieuw')
		await wrapper.find('[data-testid="note-templates-form"]').trigger('submit')
		await flushPromises()
		expect(wrapper.find('.note').text()).toBe('Give the template a text.')

		await wrapper
			.find('[data-testid="note-templates-form"] input')
			.setValue('terugbelgesprek')
		await wrapper
			.find('[data-testid="note-templates-form"] textarea')
			.setValue('x')
		await wrapper.find('[data-testid="note-templates-form"]').trigger('submit')
		await flushPromises()
		expect(wrapper.find('.note').text()).toBe(
			'A template with that name already exists.',
		)
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
	})

	it('edits a template and keeps its id', async () => {
		const wrapper = section()
		await wrapper
			.findAll('[data-testid="note-templates-row"]')[1]
			.findAll('button')[0]
			.trigger('click')
		const form = wrapper.find('[data-testid="note-templates-form"]')
		expect(form.find('input').element.value).toBe('Terugbelgesprek')
		await form.find('input').setValue('Terugbellen')
		await form.trigger('submit')
		await flushPromises()

		expect(lastSaved()[1]).toMatchObject({
			id: 'terugbelgesprek',
			name: 'Terugbellen',
		})
		expect(rows(wrapper)[1][0]).toBe('Terugbellen')
	})

	it('deletes a template after confirmation', async () => {
		const wrapper = section()
		await wrapper
			.findAll('[data-testid="note-templates-row"]')[2]
			.findAll('button')[1]
			.trigger('click')
		await flushPromises()

		expect(globalThis.confirm).toHaveBeenCalledWith(
			'Delete the note template "Klachtafhandeling"?',
		)
		expect(lastSaved().map((x) => x.id)).not.toContain('klachtafhandeling')
		expect(rows(wrapper)).toHaveLength(4)
	})

	it('keeps the list when deleting is not confirmed', async () => {
		globalThis.confirm = vi.fn(() => false)
		const wrapper = section()
		await wrapper
			.findAll('[data-testid="note-templates-row"]')[2]
			.findAll('button')[1]
			.trigger('click')
		await flushPromises()
		expect(settings.store.saveSettings).not.toHaveBeenCalled()
		expect(rows(wrapper)).toHaveLength(5)
	})

	it('says so when the list could not be saved', async () => {
		settings.store.saveSettings = vi.fn(async () => null)
		const wrapper = section()
		await wrapper
			.findAll('[data-testid="note-templates-row"]')[0]
			.findAll('button')[1]
			.trigger('click')
		await flushPromises()
		expect(wrapper.find('.note').text()).toBe(
			'The note templates could not be saved.',
		)
		expect(rows(wrapper)).toHaveLength(5)
	})

	it('reads the configured list, and says when it is empty', () => {
		expect(
			rows(
				section({
					config: {
						note_templates:
							'[{"id":"a","name":"A","for":"lead","kind":"meeting","body":"x"}]',
					},
				}),
			),
		).toEqual([['A', 'Lead', 'Meeting']])
		expect(section({ config: { note_templates: '[]' } }).text()).toContain(
			'No note templates. A note then starts empty.',
		)
	})
})
