// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * New request's Sjabloon select (board PqNewRequest; request-templates-admin):
 * only when a template is offered, No template first, and a template fills
 * what the agent did not change, saying what it filled.
 *
 * @spec openspec/specs/request-management/spec.md#requirement-new-request-starts-from-a-request-template-req-rta-002
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const templatesMock = vi.hoisted(() => vi.fn(async () => []))
const storeMock = vi.hoisted(() => ({
	fetchCollection: vi.fn(async () => []),
	fetchCollectionForOptions: vi.fn(async () => []),
	fetchObject: vi.fn(async () => null),
	collections: { pipeline: [] },
	objects: {},
}))

vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'pieter', displayName: 'Pieter Jansen' }),
}))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => storeMock,
}))
vi.mock('../../src/store/modules/requestChannels.js', () => ({
	useRequestChannelsStore: () => ({
		fetchChannels: vi.fn(async () => []),
		channelNames: [],
	}),
}))
vi.mock('../../src/services/ticketCategories.js', () => ({
	fetchTicketCategories: vi.fn(async () => []),
	categoryOptions: () => [],
}))
vi.mock('../../src/dialogs/ClientCreateDialog.vue', () => ({
	default: { name: 'ClientCreateDialog', render: () => null },
}))
vi.mock('../../src/dialogs/ContactCreateDialog.vue', () => ({
	default: { name: 'ContactCreateDialog', render: () => null },
}))
vi.mock('../../src/dialogs/ClientBrpLookupDialog.vue', () => ({ default: {} }))
vi.mock('../../src/dialogs/ClientKvkLookupDialog.vue', () => ({ default: {} }))
vi.mock('../../src/services/requestTemplateAdmin.js', async (importOriginal) => ({
	...(await importOriginal()),
	fetchRequestTemplates: templatesMock,
}))
vi.mock('../../src/services/clientLookupsApi.js', () => ({
	createLookedUpClient: async () => null,
	fetchBrpAccess: async () => false,
	lookupFailed: () => {},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnResourceSelect: { name: 'CnResourceSelect', render: () => null },
	CnSearchSelect: {
		name: 'CnSearchSelect',
		props: [
			'modelValue',
			'options',
			'loading',
			'filterable',
			'inputLabel',
			'placeholder',
		],
		emits: ['search', 'update:modelValue'],
		render: () => null,
	},
}))
vi.mock('@nextcloud/vue', () => {
	const field = (name) => ({
		name,
		props: [
			'label',
			'modelValue',
			'ariaLabelCombobox',
			'options',
			'error',
			'helperText',
			'getOptionLabel',
		],
		emits: ['update:modelValue'],
		render() {
			return h('label', { 'data-label': this.ariaLabelCombobox || this.label })
		},
	})
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			render() {
				return h(
					'button',
					{ onClick: () => this.$emit('click') },
					this.$slots.default?.(),
				)
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['value', 'modelValue'],
			render() {
				return h('span', { 'data-type': this.value }, [
					this.$slots.icon?.(),
					this.$slots.default?.(),
				])
			},
		},
		NcNoteCard: {
			name: 'NcNoteCard',
			render() {
				return h('p', this.$slots.default?.())
			},
		},
		NcDateTimePickerNative: field('NcDateTimePickerNative'),
		NcSelect: field('NcSelect'),
		NcTextArea: field('NcTextArea'),
		NcTextField: field('NcTextField'),
	}
})

vi.mock('vue-material-design-icons/MessageTextOutline.vue', () => ({
	default: { render: () => h('i', { 'data-icon': 'request' }) },
}))
vi.mock('vue-material-design-icons/AlertOutline.vue', () => ({
	default: { render: () => h('i', { 'data-icon': 'melding' }) },
}))
vi.mock('vue-material-design-icons/AlertCircleOutline.vue', () => ({
	default: { render: () => h('i', { 'data-icon': 'complaint' }) },
}))
vi.mock('vue-material-design-icons/PhoneOutline.vue', () => ({
	default: { render: () => h('i', { 'data-icon': 'interaction' }) },
}))
vi.mock('vue-material-design-icons/ClockOutline.vue', () => ({
	default: { render: () => h('i', { 'data-icon': 'clock' }) },
}))

globalThis.t = (_app, text, vars) =>
	String(text).replace(/\{(\w+)\}/g, (whole, key) =>
		vars && key in vars ? String(vars[key]) : whole,
	)

const { default: RequestForm } =
	await import('../../src/views/requests/RequestForm.vue')

async function mountForm(props = {}) {
	const wrapper = mount(RequestForm, {
		props,
		global: { mocks: { t: globalThis.t } },
	})
	await flushPromises()
	return wrapper
}

const MELDING = {
	uuid: 'm1',
	name: 'Melding openbare ruimte',
	register: 'pipelinq',
	schema: 'ticket',
	values: {
		title: 'Melding: {locatie}',
		category: 'openbare-ruimte',
		priority: 'high',
		channel: 'Website',
	},
}

describe('RequestForm Sjabloon (board PqNewRequest)', () => {
	it('offers no select without templates', async () => {
		templatesMock.mockResolvedValueOnce([])
		const wrapper = await mountForm({ boardLayout: true })
		expect(wrapper.find('[data-testid="request-form-template"]').exists()).toBe(
			false,
		)
	})

	it('does not read templates for the edit form', async () => {
		templatesMock.mockClear()
		await mountForm({ request: { id: 't1', title: 'Bestaand' } })
		expect(templatesMock).not.toHaveBeenCalled()
	})

	it('offers No template first, then the templates', async () => {
		templatesMock.mockResolvedValueOnce([MELDING])
		const wrapper = await mountForm({ boardLayout: true })
		expect(wrapper.find('[data-testid="request-form-template"]').exists()).toBe(
			true,
		)
		expect(wrapper.vm.templateChoices.map((choice) => choice.name)).toEqual([
			'No template',
			'Melding openbare ruimte',
		])
	})

	it('fills what the agent did not change and keeps what they did', async () => {
		templatesMock.mockResolvedValueOnce([MELDING])
		const wrapper = await mountForm({ boardLayout: true })
		wrapper.vm.form.channel = 'Telefoon'
		wrapper.vm.chooseTemplate(MELDING)
		await flushPromises()

		expect(wrapper.vm.form.title).toBe('Melding: {locatie}')
		expect(wrapper.vm.form.category).toBe('openbare-ruimte')
		expect(wrapper.vm.form.priority).toBe('high')
		expect(wrapper.vm.form.channel).toBe('Telefoon')
		expect(
			wrapper.find('[data-testid="request-form-template-hint"]').text(),
		).toBe(
			'Fills in category and priority in advance; what you filled in yourself stays. The title becomes "Melding: {locatie}", fill in the locatie.',
		)
	})

	it('fills nothing for No template', async () => {
		templatesMock.mockResolvedValueOnce([MELDING])
		const wrapper = await mountForm({ boardLayout: true })
		wrapper.vm.chooseTemplate({ uuid: '', name: 'No template' })
		await flushPromises()
		expect(wrapper.vm.form.title).toBe('')
		expect(
			wrapper.find('[data-testid="request-form-template-hint"]').exists(),
		).toBe(false)
	})
})
