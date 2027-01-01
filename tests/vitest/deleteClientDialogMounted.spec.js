// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The delete-client dialog mounted: what it names before the user confirms,
 * and what happens when the client is deleted or the delete fails.
 *
 * @spec openspec/specs/client-management/spec.md#requirement-client-deletion
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const http = vi.hoisted(() => ({ get: vi.fn(), patch: vi.fn(), delete: vi.fn() }))
const dialogs = vi.hoisted(() => ({ showError: vi.fn(), showSuccess: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/dialogs', () => dialogs)
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: defineComponent({
		name: 'CnDialog',
		render() {
			return h('div', { 'data-stub': 'CnDialog' }, [
				this.$slots.default?.(),
				this.$slots.actions?.(),
			])
		},
	}),
}))
vi.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: defineComponent({
		name: 'NcLoadingIcon',
		render: () => h('span', { class: 'loading' }),
	}),
	NcButton: defineComponent({
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ disabled: this.disabled, onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	}),
}))

function interpolate(text, vars = {}) {
	return text.replace(/\{(\w+)\}/g, (m, k) => String(vars[k] ?? m))
}

let Dialog
let translate

beforeEach(async () => {
	globalThis.t = (app, text, vars) => interpolate(text, vars)
	globalThis.n = (app, singular, plural, count, vars) =>
		interpolate(count === 1 ? singular : plural, vars)
	translate = { mixins: [{ methods: { t: globalThis.t, n: globalThis.n } }] }
	Dialog = (await import('../../src/dialogs/DeleteClientDialog.vue')).default
	http.get.mockReset()
	http.patch.mockReset()
	http.delete.mockReset()
	dialogs.showError.mockReset()
	dialogs.showSuccess.mockReset()
})

/**
 * Answer the three lookups by schema.
 *
 * @param {object} rows The records per schema: contact, lead, ticket.
 */
function linked(rows) {
	http.get.mockImplementation(async (url) => {
		const schema = url.split('/').pop()
		return { data: { results: rows[schema] ?? [] } }
	})
}

/**
 * Mount the dialog for a client and wait for the lookups.
 *
 * @param {object} extra Mount options such as the router mock.
 * @return {Promise<object>} The wrapper.
 */
async function opened(extra = {}) {
	const wrapper = mount(Dialog, {
		props: { clientId: 'c-1', clientName: 'Acme' },
		global: { ...translate, ...extra.global, mocks: extra.global?.mocks },
	})
	await flushPromises()
	return wrapper
}

describe('DeleteClientDialog', () => {
	it('shows a loading icon and a disabled delete button until the lookups answer', async () => {
		http.get.mockReturnValue(new Promise(() => {}))
		const wrapper = mount(Dialog, {
			props: { clientId: 'c-1', clientName: 'Acme' },
			global: translate,
		})

		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(
			wrapper.find('[data-testid="client-delete-confirm"]').element.disabled,
		).toBe(true)
	})

	it('looks up the contacts, leads and tickets of this client only', async () => {
		linked({})
		await opened()

		const calls = http.get.mock.calls.map(([url, config]) => [
			url,
			config.params,
		])
		expect(calls).toEqual([
			[
				'/index.php/apps/openregister/api/objects/pipelinq/contact',
				{ client: 'c-1', _limit: 200 },
			],
			[
				'/index.php/apps/openregister/api/objects/pipelinq/lead',
				{ client: 'c-1', _limit: 200 },
			],
			[
				'/index.php/apps/openregister/api/objects/pipelinq/ticket',
				{ client: 'c-1', _limit: 200 },
			],
		])
	})

	it('asks for the client by name and names nothing when nothing is linked', async () => {
		linked({})
		const wrapper = await opened()

		expect(wrapper.text()).toContain(
			'Are you sure you want to permanently delete Acme?',
		)
		expect(wrapper.find('[data-testid="client-delete-contacts"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="client-delete-leads"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="client-delete-requests"]').exists()).toBe(
			false,
		)
	})

	it('names the linked contacts, the open leads and the open requests, and skips finished ones', async () => {
		linked({
			contact: [{ name: 'Ann' }, { name: 'Bob' }],
			lead: [
				{ title: 'Deal', status: 'open' },
				{ title: 'Old deal', status: 'won' },
			],
			ticket: [
				{ title: 'Broken tap', ticketType: 'request', status: 'new' },
				{ title: 'Question', ticketType: 'question', status: 'new' },
				{ title: 'Done', status: 'closed' },
			],
		})
		const wrapper = await opened()

		expect(wrapper.find('[data-testid="client-delete-contacts"]').text()).toBe(
			'This client has 2 linked contact persons: Ann, Bob. They stay, but no longer belong to a client.',
		)
		expect(wrapper.find('[data-testid="client-delete-leads"]').text()).toBe(
			'This client has 1 open lead: Deal. It keeps its data, but the client is cleared.',
		)
		expect(wrapper.find('[data-testid="client-delete-requests"]').text()).toBe(
			'This client has 1 open request: Broken tap.',
		)
	})

	it('treats a lookup that fails as nothing linked', async () => {
		http.get.mockRejectedValue(new Error('offline'))
		const wrapper = await opened()

		expect(wrapper.find('.loading').exists()).toBe(false)
		expect(wrapper.find('[data-testid="client-delete-contacts"]').exists()).toBe(
			false,
		)
	})

	it('clears the client on each lead, deletes it, says so and closes', async () => {
		linked({
			lead: [
				{ id: 'l-1', title: 'A' },
				{ id: 'l-2', title: 'B' },
			],
		})
		http.patch.mockResolvedValue({})
		http.delete.mockResolvedValue({})
		const push = vi.fn().mockResolvedValue()
		const wrapper = await opened({ global: { mocks: { $router: { push } } } })

		await wrapper.find('[data-testid="client-delete-confirm"]').trigger('click')
		await flushPromises()

		expect(http.patch.mock.calls).toEqual([
			[
				'/index.php/apps/openregister/api/objects/pipelinq/lead/l-1',
				{ client: null },
			],
			[
				'/index.php/apps/openregister/api/objects/pipelinq/lead/l-2',
				{ client: null },
			],
		])
		expect(http.delete).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/pipelinq/client/c-1',
		)
		expect(dialogs.showSuccess).toHaveBeenCalledWith('Client deleted.')
		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(push).toHaveBeenCalledWith({ name: 'Clients' })
	})

	it('says so, keeps the dialog open and allows another try when the delete fails', async () => {
		linked({})
		http.delete.mockRejectedValue(new Error('refused'))
		const wrapper = await opened()

		await wrapper.find('[data-testid="client-delete-confirm"]').trigger('click')
		await flushPromises()

		expect(dialogs.showError).toHaveBeenCalledWith(
			'Could not delete this client.',
		)
		expect(dialogs.showSuccess).not.toHaveBeenCalled()
		expect(wrapper.emitted('close')).toBeUndefined()
		expect(
			wrapper.find('[data-testid="client-delete-confirm"]').element.disabled,
		).toBe(false)
	})

	it('closes without deleting when cancelled', async () => {
		linked({})
		const wrapper = await opened()

		await wrapper
			.findAll('button')
			.find((b) => b.text() === 'Cancel')
			.trigger('click')

		expect(wrapper.emitted('close')).toHaveLength(1)
		expect(http.delete).not.toHaveBeenCalled()
	})
})
