// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Eigen klantvelden section of the admin page (board PqAdmin, Algemeen;
 * custom-client-fields-admin): the fields in words, add and edit, and a
 * delete that names how many clients lose their value.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-an-admin-manages-the-custom-client-fields-req-ccf-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const http = vi.hoisted(() => ({
	get: vi.fn(),
	post: vi.fn(),
	put: vi.fn(),
	delete: vi.fn(),
}))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars = {}) =>
		path.replace(/\{(\w+)\}/g, (whole, key) => vars[key] ?? whole),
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
					slots.actions?.(),
					slots.default?.(),
				])
		},
	}),
}))

vi.mock('@nextcloud/vue', () => ({
	NcButton: defineComponent({
		name: 'NcButton',
		inheritAttrs: false,
		props: { disabled: { type: Boolean, default: false } },
		emits: ['click'],
		setup(props, { slots, emit, attrs }) {
			return () =>
				h(
					'button',
					{
						'data-testid': attrs['data-testid'],
						disabled: props.disabled,
						onClick: () => emit('click'),
					},
					slots.default?.(),
				)
		},
	}),
	NcNoteCard: defineComponent({
		name: 'NcNoteCard',
		props: { type: { type: String, default: '' } },
		setup(props, { slots }) {
			return () =>
				h('div', { class: `note note--${props.type}` }, slots.default?.())
		},
	}),
	NcSelect: defineComponent({
		name: 'NcSelect',
		props: { modelValue: { type: String, default: '' } },
		emits: ['update:modelValue'],
		setup(props, { emit }) {
			return () =>
				h(
					'select',
					{
						'data-testid': 'client-field-type',
						value: props.modelValue,
						onChange: (e) => emit('update:modelValue', e.target.value),
					},
					['choice', 'text', 'date', 'number'].map((id) =>
						h('option', { value: id }, id),
					),
				)
		},
	}),
	NcTextField: defineComponent({
		name: 'NcTextField',
		inheritAttrs: false,
		props: {
			modelValue: { type: String, default: '' },
			label: { type: String, default: '' },
		},
		emits: ['update:modelValue'],
		setup(props, { emit, attrs }) {
			return () =>
				h('input', {
					'aria-label': props.label,
					'data-testid': attrs['data-testid'],
					value: props.modelValue,
					onInput: (e) => emit('update:modelValue', e.target.value),
				})
		},
	}),
}))

let ClientCustomFieldSettings

beforeAll(async () => {
	globalThis.t = (app, text, vars) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) =>
			vars && key in vars ? String(vars[key]) : whole,
		)
	ClientCustomFieldSettings = (
		await import('../../src/views/settings/ClientCustomFieldSettings.vue')
	).default
})

const FIELDS = [
	{ key: 'contractnummer', label: 'Contractnummer', type: 'text', maxLength: 50 },
	{
		key: 'accountniveau',
		label: 'Accountniveau',
		type: 'choice',
		options: ['Brons', 'Zilver', 'Goud', 'Platina'],
	},
	{ key: 'contractVerloopt', label: 'Contract verloopt', type: 'date' },
]

beforeEach(() => {
	Object.values(http).forEach((fn) => fn.mockReset())
	http.get.mockImplementation((url) =>
		Promise.resolve({
			data: url.endsWith('/usage') ? { count: 30 } : { fields: FIELDS },
		}),
	)
})

async function mountIt() {
	const w = mount(ClientCustomFieldSettings, {
		global: { mocks: { t: globalThis.t, n: globalThis.n } },
	})
	await flushPromises()
	return w
}

describe('ClientCustomFieldSettings', () => {
	it('lists the fields with their type and details in words', async () => {
		const w = await mountIt()
		const rows = w.findAll('tbody tr')
		expect(rows).toHaveLength(3)
		expect(rows[0].text()).toContain('Contractnummer')
		expect(rows[0].text()).toContain('Text')
		expect(rows[0].text()).toContain(
			'At most 50 characters; on the form, detail page and CSV export',
		)
		expect(rows[1].text()).toContain('Choice list')
		expect(rows[1].text()).toContain(
			'Brons, Zilver, Goud, Platina; can be filtered and sorted in the client list',
		)
		expect(rows[2].text()).toContain('Date picker')
	})

	it('adds a choice with its options', async () => {
		http.post.mockResolvedValue({ data: { key: 'sectorcode' } })
		const w = await mountIt()
		await w.find('[data-testid="client-field-label"]').setValue('Sectorcode')
		await w
			.find('[data-testid="client-field-options"]')
			.setValue('Overheid, Onderwijs, Zorg, Bedrijf')
		await w.find('[data-testid="client-field-submit"]').trigger('click')
		await flushPromises()

		expect(http.post).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/client-fields',
			{
				label: 'Sectorcode',
				type: 'choice',
				maxLength: null,
				options: ['Overheid', 'Onderwijs', 'Zorg', 'Bedrijf'],
			},
		)
		expect(w.text()).toContain('Field "Sectorcode" saved in the client schema.')
	})

	it('names a problem and does not save', async () => {
		const w = await mountIt()
		await w.find('[data-testid="client-field-label"]').setValue('Sectorcode')
		await w.find('[data-testid="client-field-options"]').setValue('Alleen')
		expect(w.text()).toContain(
			'A choice has 2 to 50 options, separated by commas.',
		)
		expect(w.find('[data-testid="client-field-submit"]').element.disabled).toBe(
			true,
		)
	})

	it('edits a field under its own key', async () => {
		http.put.mockResolvedValue({ data: {} })
		const w = await mountIt()
		await w.findAll('tbody tr')[0].findAll('button')[0].trigger('click')
		expect(w.find('[data-testid="client-field-label"]').element.value).toBe(
			'Contractnummer',
		)
		expect(w.find('[data-testid="client-field-max"]').element.value).toBe('50')
		await w.find('[data-testid="client-field-max"]').setValue('80')
		await w.find('[data-testid="client-field-submit"]').trigger('click')
		await flushPromises()

		expect(http.put).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/client-fields/contractnummer',
			{
				label: 'Contractnummer',
				type: 'text',
				maxLength: 80,
				options: null,
			},
		)
	})

	it('says how many clients lose their value before deleting', async () => {
		http.delete.mockResolvedValue({
			data: { key: 'contractnummer', purge: 'queued' },
		})
		const w = await mountIt()
		await w.findAll('tbody tr')[0].findAll('button')[1].trigger('click')
		await flushPromises()
		expect(w.text()).toContain(
			'Delete field "Contractnummer"? 30 clients have a value here; it will be lost.',
		)
		expect(http.delete).not.toHaveBeenCalled()

		await w.find('[data-testid="client-field-confirm-delete"]').trigger('click')
		await flushPromises()
		expect(http.delete).toHaveBeenCalledWith(
			'/apps/pipelinq/api/settings/client-fields/contractnummer',
		)
		expect(w.text()).toContain(
			'Field "Contractnummer" deleted. Its values are being cleared.',
		)
	})

	it('shows the server refusal in words', async () => {
		http.post.mockRejectedValue({
			response: {
				status: 409,
				data: {
					error: 'The client schema already has a field with this name.',
				},
			},
		})
		const w = await mountIt()
		await w.find('[data-testid="client-field-label"]').setValue('Email')
		await w.find('[data-testid="client-field-type"]').setValue('text')
		await w.find('[data-testid="client-field-submit"]').trigger('click')
		await flushPromises()
		expect(w.find('.note--error').text()).toBe(
			'The client schema already has a field with this name.',
		)
	})
})
