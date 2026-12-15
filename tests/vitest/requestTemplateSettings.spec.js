// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Verzoeksjablonen section of the admin page (board PqAdmin, Algemeen;
 * request-templates-admin): the ticket templates with the board's columns,
 * add and edit as public ticket record templates, and a delete that asks.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-an-admin-keeps-the-request-templates-on-the-admin-page-req-rta-001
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

vi.mock('../../src/services/ticketCategories.js', () => ({
	fetchTicketCategories: vi.fn(async () => [
		{ key: 'openbare-ruimte', name: 'Openbare ruimte' },
		{ key: 'dienstverlening', name: 'Dienstverlening' },
	]),
	categoryOptions: (rows) =>
		rows.map((row) => ({ value: row.key, label: row.name })),
}))
vi.mock('../../src/store/modules/requestChannels.js', () => ({
	useRequestChannelsStore: () => ({
		fetchChannels: vi.fn(async () => []),
		channelNames: ['Website', 'Telefoon'],
	}),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => ({
		fetchCollection: vi.fn(async () => []),
		collections: {
			pipeline: [{ id: 'p-service', title: 'Service', propertyMappings: [] }],
		},
	}),
}))
vi.mock('../../src/services/pipelineUtils.js', () => ({
	pipelineAppliesTo: () => true,
}))
vi.mock('../../src/services/requestChannelLabels.js', () => ({
	requestChannelLabel: (name) => name,
}))
vi.mock('../../src/services/requestStatus.js', () => ({
	getPriorityLabel: (value) =>
		({ low: 'Low', normal: 'Normal', high: 'High', urgent: 'Urgent' })[value],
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

let RequestTemplateSettings

beforeAll(async () => {
	globalThis.t = (app, text, vars) =>
		String(text).replace(/\{(\w+)\}/g, (whole, key) =>
			vars && key in vars ? String(vars[key]) : whole,
		)
	RequestTemplateSettings = (
		await import('../../src/views/settings/RequestTemplateSettings.vue')
	).default
})

const TEMPLATES = [
	{
		uuid: 'k2',
		name: 'Klacht over dienstverlening',
		register: 'pipelinq',
		schema: 'ticket',
		values: {
			title: 'Klacht: {onderwerp}',
			category: 'dienstverlening',
			priority: 'high',
			channel: 'Telefoon',
			pipeline: 'p-service',
		},
	},
	{
		uuid: 'm1',
		name: 'Melding openbare ruimte',
		register: 'pipelinq',
		schema: 'ticket',
		values: {
			title: 'Melding: {locatie}',
			category: 'openbare-ruimte',
			priority: 'normal',
			channel: 'Website',
		},
	},
	{
		uuid: 't3',
		name: 'Terugbellen',
		register: 'pipelinq',
		schema: 'crmTask',
		values: { subject: 'Bel' },
	},
]

beforeEach(() => {
	Object.values(http).forEach((fn) => fn.mockReset())
	http.get.mockResolvedValue({ data: { results: TEMPLATES } })
})

async function mountIt() {
	const w = mount(RequestTemplateSettings, {
		global: { mocks: { t: globalThis.t } },
	})
	await flushPromises()
	return w
}

describe('RequestTemplateSettings', () => {
	it('lists the ticket templates with the board columns', async () => {
		const w = await mountIt()
		expect(http.get).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates',
			{ params: { register: 'pipelinq', schema: 'ticket' } },
		)
		expect(w.findAll('thead th').map((th) => th.text())).toEqual([
			'Name',
			'Title',
			'Category',
			'Priority, channel, pipeline',
			'Actions',
		])
		const rows = w.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(
			rows[0]
				.findAll('th, td')
				.map((cell) => cell.text())
				.slice(0, 4),
		).toEqual([
			'Klacht over dienstverlening',
			'Klacht: {onderwerp}',
			'Dienstverlening',
			'High · Telefoon · Service',
		])
		expect(rows[1].text()).toContain('Normal · Website')
	})

	it('adds a public ticket template', async () => {
		http.post.mockResolvedValue({ data: { uuid: 'e4' } })
		const w = await mountIt()
		await w
			.find('[data-testid="request-template-name"]')
			.setValue('Aanvraag evenementenvergunning')
		await w
			.find('[data-testid="request-template-title"]')
			.setValue('Evenement: {naam}')
		await w.find('[data-testid="request-template-priority"]').setValue('normal')
		await w
			.find('[data-testid="request-template-pipeline"]')
			.setValue('p-service')
		await w.find('[data-testid="request-template-submit"]').trigger('click')
		await flushPromises()

		expect(http.post).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates',
			{
				name: 'Aanvraag evenementenvergunning',
				register: 'pipelinq',
				schema: 'ticket',
				isPublic: true,
				values: {
					title: 'Evenement: {naam}',
					priority: 'normal',
					pipeline: 'p-service',
				},
			},
		)
		expect(w.text()).toContain(
			'Template "Aanvraag evenementenvergunning" saved.',
		)
	})

	it('names a title that is too long', async () => {
		const w = await mountIt()
		await w.find('[data-testid="request-template-name"]').setValue('Lang')
		await w
			.find('[data-testid="request-template-title"]')
			.setValue('x'.repeat(256))
		expect(w.text()).toContain('The title has at most 255 characters.')
	})

	it('asks before deleting', async () => {
		http.delete.mockResolvedValue({ data: {} })
		const w = await mountIt()
		await w.findAll('tbody tr')[0].findAll('button')[1].trigger('click')
		expect(w.text()).toContain(
			'Delete template "Klacht over dienstverlening"? Agents are no longer offered it when they create a request.',
		)
		await w
			.find('[data-testid="request-template-confirm-delete"]')
			.trigger('click')
		await flushPromises()
		expect(http.delete).toHaveBeenCalledWith(
			'/apps/openregister/api/record-templates/k2',
		)
	})
})
