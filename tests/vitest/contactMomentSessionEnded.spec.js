// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ContactmomentQuickLog, on screen, when the agent's session ends while they
 * type: the form keeps its text and says the session has ended, and the next
 * Save, once the agent logged in again, creates the contact moment.
 *
 * @spec openspec/specs/contact-moment-drafts/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const storeMock = vi.hoisted(() => ({
	fetchCollection: vi.fn(),
	saveObject: vi.fn(),
	deleteObject: vi.fn(),
	getError: vi.fn(),
}))

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('../../src/store/modules/object.js', () => ({
	useObjectStore: () => storeMock,
}))

/**
 * A stub that renders its default slot and re-emits clicks.
 *
 * @param {string} name The component name.
 * @param {string} tag The element to render.
 * @return {object} The stub.
 */
function stub(name, tag = 'div') {
	return {
		name,
		inheritAttrs: false,
		props: [
			'modelValue',
			'options',
			'label',
			'inputLabel',
			'disabled',
			'placeholder',
			'filters',
		],
		emits: ['update:modelValue', 'click', 'blur'],
		render() {
			return h(
				tag,
				{
					'data-stub': name,
					'data-testid': this.$attrs['data-testid'],
					disabled: this.disabled || undefined,
					onClick: () => this.$emit('click'),
				},
				this.$slots.default?.(),
			)
		},
	}
}

vi.mock('@nextcloud/vue', () => ({
	NcButton: stub('NcButton', 'button'),
	NcNoteCard: stub('NcNoteCard'),
	NcSelect: stub('NcSelect'),
	NcTextArea: stub('NcTextArea'),
	NcTextField: stub('NcTextField'),
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDurationField: { ...stub('CnDurationField'), methods: { stop() {} } },
	CnResourceSelect: stub('CnResourceSelect'),
}))
vi.mock('../../src/dialogs/ClientCreateDialog.vue', () => ({
	default: stub('ClientCreateDialog'),
}))
vi.mock('../../src/dialogs/ContactCreateDialog.vue', () => ({
	default: stub('ContactCreateDialog'),
}))

globalThis.t = (app, text, vars) =>
	String(text).replace(/\{(\w+)\}/g, (whole, key) =>
		vars && key in vars ? String(vars[key]) : whole,
	)

const { default: ContactmomentQuickLog } =
	await import('../../src/components/ContactmomentQuickLog.vue')

const SESSION_NOTE = '[data-testid="contactmoment-session-ended"]'
function saveButton(wrapper) {
	return wrapper.findAllComponents({ name: 'NcButton' }).at(-1)
}

describe('ContactmomentQuickLog when the session ends', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		delete window.OC
		storeMock.fetchCollection.mockResolvedValue([])
		globalThis.fetch = vi.fn(async () => ({
			ok: true,
			json: async () => ({ token: 'new-token' }),
		}))
	})

	it('keeps the text, says the session has ended and saves once the agent is back', async () => {
		const wrapper = mount(ContactmomentQuickLog, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()
		await wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'Vraag over afval')
		await wrapper
			.findAllComponents({ name: 'NcSelect' })
			.at(0)
			.vm.$emit('update:modelValue', 'telefoon')
		await wrapper
			.findAllComponents({ name: 'NcTextArea' })
			.at(1)
			.vm.$emit('update:modelValue', 'Lange notitie')

		storeMock.saveObject.mockResolvedValue(null)
		storeMock.getError.mockReturnValue({
			status: 412,
			message: 'Token mismatch',
		})
		await saveButton(wrapper).vm.$emit('click')
		await flushPromises()

		expect(wrapper.find(SESSION_NOTE).exists()).toBe(true)
		expect(wrapper.find(SESSION_NOTE).text()).toContain('Your session has ended')
		expect(wrapper.vm.form.title).toBe('Vraag over afval')
		expect(wrapper.vm.form.notes).toBe('Lange notitie')
		expect(wrapper.vm.errorMessage).toBe('')
		expect(wrapper.emitted('saved')).toBeUndefined()

		storeMock.saveObject.mockResolvedValue({ id: 'ticket-1' })
		await saveButton(wrapper).vm.$emit('click')
		await flushPromises()

		expect(globalThis.fetch).toHaveBeenCalledWith('/index.php/csrftoken', {
			credentials: 'same-origin',
		})
		expect(wrapper.emitted('saved')).toEqual([[{ id: 'ticket-1' }]])
		expect(wrapper.find(SESSION_NOTE).exists()).toBe(false)
	})

	it('shows the raw failure, not the session note, for any other refusal', async () => {
		const wrapper = mount(ContactmomentQuickLog, {
			global: { mocks: { t: globalThis.t } },
		})
		await flushPromises()
		await wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'Vraag over afval')
		await wrapper
			.findAllComponents({ name: 'NcSelect' })
			.at(0)
			.vm.$emit('update:modelValue', 'telefoon')

		storeMock.saveObject.mockResolvedValue(null)
		storeMock.getError.mockReturnValue({ status: 500, message: 'Server broke' })
		await saveButton(wrapper).vm.$emit('click')
		await flushPromises()

		expect(wrapper.find(SESSION_NOTE).exists()).toBe(false)
		expect(wrapper.vm.errorMessage).toContain('Server broke')
		expect(wrapper.vm.form.title).toBe('Vraag over afval')
	})
})
