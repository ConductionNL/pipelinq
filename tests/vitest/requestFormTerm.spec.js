// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * New request names the term the chosen kind gets (board PqNewRequest;
 * request-term-note), reads it again when the kind changes, and names none
 * on the edit form.
 *
 * @spec openspec/specs/sla-engine-and-escalation/spec.md#requirement-new-request-names-the-term-the-kind-gets-req-rtn-001
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const termMock = vi.hoisted(() => vi.fn(async () => null))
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
vi.mock('../../src/services/requestTerm.js', async (importOriginal) => ({
	...(await importOriginal()),
	fetchTerm: termMock,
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
globalThis.n = (app, one, many, count) =>
	(count === 1 ? one : many).replace('%n', String(count))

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

const REQUEST_TERM = {
	policy: 'Verzoeken',
	kind: 'resolution',
	duration: 'P2D',
	calendar: 'business',
	dueAt: '2026-10-09T09:00:00+00:00',
}

describe('RequestForm term note (board PqNewRequest)', () => {
	it('names the term a new request gets', async () => {
		document.documentElement.lang = 'en'
		termMock.mockReset()
		termMock.mockImplementation(async (type) =>
			type === 'request' ? REQUEST_TERM : null,
		)
		const wrapper = await mountForm({ boardLayout: true })
		expect(termMock.mock.calls).toEqual([['request']])
		expect(wrapper.find('[data-testid="request-form-term"]').text()).toBe(
			'The term follows from the kind: a request is answered within 2 working days, so by October 9. A conversation is also saved as a contact moment on this ticket.',
		)
	})

	it('reads the term again for another kind and says it in general when there is none', async () => {
		termMock.mockReset()
		termMock.mockImplementation(async (type) =>
			type === 'request' ? REQUEST_TERM : null,
		)
		const wrapper = await mountForm({ boardLayout: true })
		wrapper.vm.form.ticketType = 'complaint'
		await flushPromises()
		await wrapper.vm.$nextTick()
		expect(termMock).toHaveBeenLastCalledWith('complaint')
		expect(wrapper.find('[data-testid="request-form-term"]').text()).toBe(
			'The deadline follows from the kind of ticket and its service level. A conversation is also saved as a contact moment on this ticket.',
		)
	})

	it('names no term on the edit form', async () => {
		termMock.mockReset()
		const wrapper = await mountForm({ request: { id: 't1', title: 'Bestaand' } })
		expect(termMock).not.toHaveBeenCalled()
		expect(wrapper.find('[data-testid="request-form-term"]').exists()).toBe(
			false,
		)
	})
})
