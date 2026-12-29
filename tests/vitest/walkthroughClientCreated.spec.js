// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The getting-started tour's create client step advances when the New client
 * dialog saves a client: the dialog signals `cn-walkthrough:object-created`
 * with register `pipelinq` and schema `client`, which is what the tour waits
 * for. A save that returns no client signals nothing.
 *
 * @spec openspec/specs/walkthrough/spec.md#requirement-req-wt-001-the-tour-starts-with-a-client
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const createWithContact = vi.hoisted(() => vi.fn())
vi.mock('../../src/services/contactSyncApi.js', () => ({ createWithContact }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		render() {
			return h('div', [this.$slots.default?.(), this.$slots.actions?.()])
		},
	},
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		render() {
			return h('button', this.$slots.default?.())
		},
	},
}))
vi.mock('../../src/views/clients/ClientForm.vue', () => ({
	default: { name: 'ClientForm', render: () => h('div') },
}))

globalThis.t = (_app, text) => text

const { default: ClientCreateDialog } =
	await import('../../src/dialogs/ClientCreateDialog.vue')

const signals = []
const listen = (event) => signals.push(event.detail)

function mountDialog() {
	return mount(ClientCreateDialog, {
		global: {
			mocks: {
				t: (_app, text) => text,
				$router: { push: vi.fn(() => Promise.resolve()) },
			},
		},
	})
}

beforeEach(() => {
	signals.length = 0
	createWithContact.mockReset()
	window.addEventListener('cn-walkthrough:object-created', listen)
})

afterEach(() => {
	window.removeEventListener('cn-walkthrough:object-created', listen)
})

describe('the tour on the create client step', () => {
	it('moves on when a client is saved in the New client dialog', async () => {
		createWithContact.mockResolvedValueOnce({
			id: 'c-1',
			name: 'Bakkerij De Korenaar',
		})
		const wrapper = mountDialog()
		await wrapper.vm.onSave({ name: 'Bakkerij De Korenaar' })
		await flushPromises()

		expect(signals).toHaveLength(1)
		expect(signals[0]).toMatchObject({
			id: 'c-1',
			register: 'pipelinq',
			schema: 'client',
		})
	})

	it('also moves on for a client the server returns under @self', async () => {
		createWithContact.mockResolvedValueOnce({
			'@self': { id: 'c-2' },
			name: 'Garage Vos',
		})
		const wrapper = mountDialog()
		await wrapper.vm.onSave({ name: 'Garage Vos' })
		await flushPromises()

		expect(signals).toEqual([
			expect.objectContaining({
				id: 'c-2',
				register: 'pipelinq',
				schema: 'client',
			}),
		])
	})

	it('stays on the step when the save returns no client', async () => {
		createWithContact.mockResolvedValueOnce({})
		const wrapper = mountDialog()
		await wrapper.vm.onSave({ name: 'Nobody' })
		await flushPromises()

		expect(signals).toEqual([])
	})
})
