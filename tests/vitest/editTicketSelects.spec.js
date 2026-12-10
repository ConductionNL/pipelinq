// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Edit ticket picks Categorie and Benodigde vaardigheid by their words (board
 * PqEditTicket; edit-ticket-selects-in-words): the tenant's categories by
 * name storing the key, the active skills by title, a stored value the list
 * does not name kept, and free text while there is nothing to offer.
 *
 * @spec openspec/changes/edit-ticket-selects-in-words/specs/request-management/spec.md#requirement-edit-ticket-picks-category-and-required-skill-by-their-words-req-ets-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import layout from '../../src/menu-layout.simple.json'

const skills = vi.hoisted(() => ({
	fetchSkills: vi.fn(async () => {}),
	activeSkills: [{ title: 'Evenementen en vergunningen' }, { title: 'Afval' }, { title: '' }],
}))
const categories = vi.hoisted(() => ({ rows: [] }))

vi.mock('../../src/store/modules/skills.js', () => ({ useSkillsStore: () => skills }))
vi.mock('../../src/services/ticketCategories.js', async (importOriginal) => ({
	...(await importOriginal()),
	fetchTicketCategories: vi.fn(async () => categories.rows),
}))
vi.mock('@nextcloud/vue', () => ({
	NcSelect: defineComponent({
		name: 'NcSelect',
		props: { modelValue: { type: Object, default: null }, options: { type: Array, default: () => [] }, inputLabel: { type: String, default: '' }, inputId: { type: String, default: undefined }, labelOutside: { type: Boolean, default: false } },
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () => h('select', {
				'aria-label': props.inputLabel,
				id: props.inputId,
				'data-label-outside': String(props.labelOutside),
				value: props.modelValue ? props.modelValue.value : '',
				onChange: (e) => emit('update:modelValue', props.options.find((option) => option.value === e.target.value) || null),
			}, [h('option', { value: '' }, ''), ...props.options.map((option) => h('option', { value: option.value }, option.label))])
		},
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		props: { modelValue: { type: String, default: '' }, label: { type: String, default: '' } },
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () => h('input', { 'aria-label': props.label, value: props.modelValue, onInput: (e) => emit('update:modelValue', e.target.value) })
		},
	}),
}))

let TicketCategoryField
let SkillField

beforeAll(async () => {
	globalThis.t = (app, text) => text
	TicketCategoryField = (await import('../../src/components/fields/TicketCategoryField.vue')).default
	SkillField = (await import('../../src/components/fields/SkillField.vue')).default
})

async function mountIt (component, props, provide = {}) {
	const w = mount(component, { props, global: { mocks: { t: globalThis.t }, provide } })
	await flushPromises()
	return w
}

describe('Edit ticket selects in words', () => {
	it('offers the tenant categories by name and stores the key', async () => {
		categories.rows = [{ key: 'vergunningen', name: 'Vergunningen' }, { key: 'afval', name: 'Afval', active: false }]
		const w = await mountIt(TicketCategoryField, { modelValue: '', field: { label: 'Category' } })
		const select = w.find('select')
		expect(select.attributes('aria-label')).toBe('Category')
		expect(select.findAll('option').map((option) => option.text())).toEqual(['', 'Vergunningen'])
		await select.setValue('vergunningen')
		expect(w.emitted('update:modelValue')[0]).toEqual(['vergunningen'])
	})

	it('keeps a stored category the list does not name', async () => {
		categories.rows = [{ key: 'vergunningen', name: 'Vergunningen' }]
		const w = await mountIt(TicketCategoryField, { modelValue: 'oud', field: {} })
		expect(w.findAll('option').map((option) => option.text())).toEqual(['', 'Vergunningen', 'oud'])
		expect(w.find('select').element.value).toBe('oud')
	})

	it('stays free text while the tenant keeps no categories', async () => {
		categories.rows = []
		const w = await mountIt(TicketCategoryField, { modelValue: 'iets', field: {} })
		expect(w.find('select').exists()).toBe(false)
		expect(w.find('input').element.value).toBe('iets')
		await w.find('input').setValue('anders')
		expect(w.emitted('update:modelValue')[0]).toEqual(['anders'])
	})

	it('leaves the label to the form in the board look and points it at the control', async () => {
		categories.rows = [{ key: 'vergunningen', name: 'Vergunningen' }]
		const board = await mountIt(TicketCategoryField, { modelValue: '', field: { key: 'category', label: 'Category' } }, { cnLook: { value: 'board' } })
		expect(board.find('select').attributes('id')).toBe('cn-form-category')
		expect(board.find('select').attributes('data-label-outside')).toBe('true')
		const plain = await mountIt(TicketCategoryField, { modelValue: '', field: { key: 'category', label: 'Category' } })
		expect(plain.find('select').attributes('data-label-outside')).toBe('false')
	})

	it('offers the active skills by title and reads them when it opens', async () => {
		const w = await mountIt(SkillField, { modelValue: 'Afval', field: {} })
		expect(skills.fetchSkills).toHaveBeenCalled()
		expect(w.find('select').attributes('aria-label')).toBe('Required skill')
		expect(w.findAll('option').map((option) => option.text())).toEqual(['', 'Afval', 'Evenementen en vergunningen'])
		await w.find('select').setValue('')
		expect(w.emitted('update:modelValue')[0]).toEqual([''])
	})

	it('puts both on the edit form of the ticket page', () => {
		const ticketPage = layout.pages.find((page) => page.config?.fieldOverrides?.ticketType)
		expect(ticketPage.config.fieldOverrides.category.widget).toBe('TicketCategoryField')
		expect(ticketPage.config.fieldOverrides.agent_skill).toMatchObject({ widget: 'SkillField', label: 'Required skill' })
	})
})
