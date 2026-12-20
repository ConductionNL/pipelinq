// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Taaksjablonen section of the admin page (board PqAdmin, Algemeen;
 * task-templates-admin): the templates and what they fill in, in words, add
 * and edit as public crmTask record templates, and a delete that asks first.
 *
 * @spec openspec/specs/callback-management/spec.md#requirement-an-admin-keeps-the-task-templates-on-the-admin-page-req-tta-001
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
	generateOcsUrl: (path) => `/ocs/v2.php/${path}`,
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
		inheritAttrs: false,
		props: {
			modelValue: { type: String, default: '' },
			options: { type: Array, default: () => [] },
		},
		emits: ['update:modelValue'],
		setup(props, { emit, attrs }) {
			return () =>
				h(
					'select',
					{
						'data-testid': attrs['data-testid'],
						value: props.modelValue,
						onChange: (e) => emit('update:modelValue', e.target.value),
					},
					[
						h('option', { value: '' }, ''),
						...props.options.map((option) =>
							h('option', { value: option.id }, option.label),
						),
					],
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

let TaskTemplateSettings

beforeAll(async () => {
	globalThis.t = (app, text, vars) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) =>
			vars && key in vars ? String(vars[key]) : whole,
		)
	TaskTemplateSettings = (
		await import('../../src/views/settings/TaskTemplateSettings.vue')
	).default
})

const TEMPLATES = [
	{
		uuid: 'b2',
		name: 'Terugbellen over een melding',
		register: 'pipelinq',
		schema: 'crmTask',
		values: { priority: 'normal', assigneeGroupId: 'kcc' },
	},
	{
		uuid: 'a1',
		name: 'Afspraak bevestigen',
		register: 'pipelinq',
		schema: 'crmTask',
		values: { type: 'callbackRequest', priority: 'low', subject: 'Afspraak' },
	},
	{
		uuid: 'c3',
		name: 'Melding openbare ruimte',
		register: 'pipelinq',
		schema: 'ticket',
		values: { title: 'Melding' },
	},
]

const GROUPS = [{ id: 'kcc', displayname: 'Klantcontact' }]

beforeEach(() => {
	Object.values(http).forEach((fn) => fn.mockReset())
	http.get.mockImplementation((url) =>
		Promise.resolve({
			data: url.includes('cloud/groups')
				? { ocs: { data: { groups: GROUPS } } }
				: { results: TEMPLATES, total: 3 },
		}),
	)
})

async function mountIt() {
	const w = mount(TaskTemplateSettings, { global: { mocks: { t: globalThis.t } } })
	await flushPromises()
	return w
}

describe('TaskTemplateSettings', () => {
	it('reads the crmTask templates of pipelinq and lists them with what they fill in', async () => {
		const w = await mountIt()
		expect(http.get).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates',
			{ params: { register: 'pipelinq', schema: 'crmTask' } },
		)
		const rows = w.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(rows[0].text()).toContain('Afspraak bevestigen')
		expect(rows[0].text()).toContain(
			'Callback request · priority Low · subject "Afspraak"',
		)
		expect(rows[1].text()).toContain('Terugbellen over een melding')
		expect(rows[1].text()).toContain('priority Normal · Klantcontact')
	})

	it('adds a public template with only the fields it fills', async () => {
		http.post.mockResolvedValue({ data: { uuid: 'd4' } })
		const w = await mountIt()
		await w
			.find('[data-testid="task-template-name"]')
			.setValue('Terugbellen over vergunningsstatus')
		await w
			.find('[data-testid="task-template-type"]')
			.setValue('callbackRequest')
		await w.find('[data-testid="task-template-priority"]').setValue('normal')
		await w.find('[data-testid="task-template-group"]').setValue('kcc')
		await w.find('[data-testid="task-template-submit"]').trigger('click')
		await flushPromises()

		expect(http.post).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates',
			{
				name: 'Terugbellen over vergunningsstatus',
				register: 'pipelinq',
				schema: 'crmTask',
				isPublic: true,
				values: {
					type: 'callbackRequest',
					priority: 'normal',
					assigneeGroupId: 'kcc',
				},
			},
		)
		expect(w.text()).toContain(
			'Template "Terugbellen over vergunningsstatus" saved.',
		)
	})

	it('keeps a term in working days and names it in the table', async () => {
		http.post.mockResolvedValue({ data: { uuid: 'd5' } })
		const w = await mountIt()
		await w
			.find('[data-testid="task-template-name"]')
			.setValue('Terugbellen binnen termijn')
		await w.find('[data-testid="task-template-term"]').setValue('2')
		await w.find('[data-testid="task-template-submit"]').trigger('click')
		await flushPromises()
		expect(http.post.mock.calls[0][1].values).toEqual({ deadline: '@today+2wd' })

		await w.find('[data-testid="task-template-name"]').setValue('Te kort')
		await w.find('[data-testid="task-template-term"]').setValue('0')
		expect(w.text()).toContain(
			'The term is a whole number of working days from 1 to 365.',
		)

		expect(
			w.vm.fillsText({ values: { deadline: '@today+2wd', priority: 'high' } }),
		).toBe('priority High · term 2 working days')
	})

	it('says how often each template was used in the last 30 days', async () => {
		http.get.mockImplementation((url, config) => {
			if (url.includes('cloud/groups')) {
				return Promise.resolve({
					data: { ocs: { data: { groups: GROUPS } } },
				})
			}
			if (url.includes('/api/objects/pipelinq/crmTask')) {
				if (config.params.recordTemplate === 'b2') {
					return Promise.reject(new Error('down'))
				}
				return Promise.resolve({
					data: { total: config.params.recordTemplate === 'a1' ? 0 : 3 },
				})
			}
			return Promise.resolve({
				data: {
					results: [
						...TEMPLATES,
						{ ...TEMPLATES[0], id: 77, uuid: 'e5', name: 'Zelden' },
					],
					total: 4,
				},
			})
		})
		const w = await mountIt()
		const objectCalls = http.get.mock.calls.filter(([url]) =>
			url.includes('/api/objects/'),
		)
		expect(
			objectCalls.map(([, config]) => config.params.recordTemplate).sort(),
		).toEqual(['77', 'a1', 'b2'])
		expect(objectCalls[0][1].params._limit).toBe(1)
		expect(objectCalls[0][1].params['@self[created][gte]']).toMatch(
			/^\d{4}-\d{2}-\d{2}$/,
		)
		const rows = w.findAll('tbody tr')
		expect(w.find('thead').text()).toContain('Used, 30 days')
		expect(rows[0].text()).toContain('0 times, still needed?')
		expect(rows[2].text()).toContain('3 times')
		expect(w.vm.usedText({ uuid: 'b2' })).toBe('')
	})

	it('names a problem and does not save', async () => {
		const w = await mountIt()
		await w.find('[data-testid="task-template-name"]').setValue('Leeg sjabloon')
		expect(w.text()).toContain('A template fills in at least one field.')
		expect(w.find('[data-testid="task-template-submit"]').element.disabled).toBe(
			true,
		)
	})

	it('edits a template under its own id', async () => {
		http.put.mockResolvedValue({ data: {} })
		const w = await mountIt()
		await w.findAll('tbody tr')[1].findAll('button')[0].trigger('click')
		expect(w.find('[data-testid="task-template-name"]').element.value).toBe(
			'Terugbellen over een melding',
		)
		await w
			.find('[data-testid="task-template-subject"]')
			.setValue('Terugbellen over uw melding')
		await w.find('[data-testid="task-template-submit"]').trigger('click')
		await flushPromises()

		expect(http.put).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates/b2',
			{
				name: 'Terugbellen over een melding',
				register: 'pipelinq',
				schema: 'crmTask',
				isPublic: true,
				values: {
					priority: 'normal',
					assigneeGroupId: 'kcc',
					subject: 'Terugbellen over uw melding',
				},
			},
		)
	})

	it('asks before deleting and deletes on confirmation', async () => {
		http.delete.mockResolvedValue({ data: {} })
		const w = await mountIt()
		await w.findAll('tbody tr')[0].findAll('button')[1].trigger('click')
		expect(w.text()).toContain(
			'Delete template "Afspraak bevestigen"? Agents are no longer offered it when they create a task.',
		)
		expect(http.delete).not.toHaveBeenCalled()

		await w.find('[data-testid="task-template-confirm-delete"]').trigger('click')
		await flushPromises()
		expect(http.delete).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates/a1',
		)
		expect(w.text()).toContain('Template "Afspraak bevestigen" deleted.')
	})

	it('says when a save is refused', async () => {
		http.post.mockRejectedValue({ response: { status: 403 } })
		const w = await mountIt()
		await w.find('[data-testid="task-template-name"]').setValue('Bel terug')
		await w.find('[data-testid="task-template-subject"]').setValue('Bel terug')
		await w.find('[data-testid="task-template-submit"]').trigger('click')
		await flushPromises()
		expect(w.find('.note--error').text()).toBe(
			'The template could not be saved.',
		)
	})

	it('shows a group by its id when the groups cannot be read', async () => {
		http.get.mockImplementation((url) =>
			url.includes('cloud/groups')
				? Promise.reject(new Error('403'))
				: Promise.resolve({ data: { results: TEMPLATES } }),
		)
		const w = await mountIt()
		expect(w.findAll('tbody tr')[1].text()).toContain('priority Normal · kcc')
	})
})
