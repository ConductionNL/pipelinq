// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The portal-account dialog shows the account's state and offers the one
 * action that fits: create, send again, or none.
 *
 * @spec openspec/changes/client-portal-account/specs/client-detail/spec.md#requirement-a-clerk-gives-a-contact-a-portal-account-from-the-client-page-req-cpa-002
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

const get = vi.fn()
const post = vi.fn()
vi.mock('@nextcloud/axios', () => ({
	default: { get: (...a) => get(...a), post: (...a) => post(...a) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (_app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (_m, k) => String(vars[k] ?? '')),
}))
vi.mock('@nextcloud/vue', () => ({
	NcButton: {
		name: 'NcButton',
		props: ['variant', 'disabled'],
		emits: ['click'],
		render() {
			return h(
				'button',
				{ onClick: () => this.$emit('click') },
				this.$slots.default?.(),
			)
		},
	},
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: {
		name: 'CnDialog',
		props: ['name', 'width'],
		render() {
			return h('div', [this.$slots.default?.(), this.$slots.actions?.()])
		},
	},
}))

const { default: PortalAccountDialog } =
	await import('../../src/dialogs/PortalAccountDialog.vue')

function open(props) {
	return mount(PortalAccountDialog, {
		props: {
			contactId: 'k-1',
			email: 'j.bos@example.org',
			portal: 'mijn-conduction',
			...props,
		},
		global: { mocks: { t: (_app, text) => text } },
	})
}

describe('PortalAccountDialog', () => {
	beforeEach(() => {
		get.mockReset()
		post.mockReset()
	})

	it('creates the account for a contact without one, and shows it invited', async () => {
		get.mockResolvedValue({
			data: { available: true, portal: 'mijn-conduction', state: 'none' },
		})
		post.mockResolvedValue({ data: { state: 'invited' } })
		const wrapper = open()
		await flushPromises()

		expect(wrapper.find('[data-testid="portal-account-resend"]').exists()).toBe(
			false,
		)
		await wrapper.find('[data-testid="portal-account-create"]').trigger('click')
		await flushPromises()

		expect(post.mock.calls[0][1]).toMatchObject({
			portal: 'mijn-conduction',
			email: 'j.bos@example.org',
			objectId: 'k-1',
		})
		expect(post.mock.calls[0][1]).not.toHaveProperty('password')
		expect(wrapper.find('[data-testid="portal-account-create"]').exists()).toBe(
			false,
		)
		expect(wrapper.find('[data-testid="portal-account-resend"]').exists()).toBe(
			true,
		)
	})

	it('offers send again for an invited account', async () => {
		get.mockResolvedValue({
			data: { available: true, portal: 'mijn-conduction', state: 'invited' },
		})
		post.mockResolvedValue({ data: { state: 'invited' } })
		const wrapper = open()
		await flushPromises()

		await wrapper.find('[data-testid="portal-account-resend"]').trigger('click')
		await flushPromises()
		expect(post.mock.calls[0][0]).toBe(
			'/apps/portaliq/api/accounts/for-object/resend',
		)
	})

	it('offers nothing for an active account or a closed portal', async () => {
		get.mockResolvedValue({
			data: { available: true, portal: 'mijn-conduction', state: 'active' },
		})
		const active = open()
		await flushPromises()
		expect(active.findAll('button')).toHaveLength(1)

		get.mockResolvedValue({ data: { available: false, portal: '' } })
		const closed = open()
		await flushPromises()
		expect(closed.findAll('button')).toHaveLength(1)
	})

	it('reads the client portal when the page token did not resolve', async () => {
		get.mockImplementation((url) =>
			Promise.resolve(
				url.includes('/objects/')
					? { data: { portal: 'mijn-commonground' } }
					: { data: { available: true, state: 'none' } },
			),
		)
		open({ portal: '@object.portal', clientId: 'c-1' })
		await flushPromises()

		expect(get.mock.calls[0][0]).toBe(
			'/apps/openregister/api/objects/pipelinq/client/c-1',
		)
		expect(get.mock.calls[1][1]).toEqual({
			params: { portal: 'mijn-commonground', email: 'j.bos@example.org' },
		})
	})
})
