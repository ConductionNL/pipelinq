// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The customer portal's own views, driven through their methods against a
 * stubbed portalApi: delegations and the embeddable widget's messages to its
 * host page.
 *
 * @spec exclude client-side behaviour of the customer portal views; no requirement governs it (customer-portal)
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.hoisted(() => {
	globalThis.t = (app, text, vars = {}) =>
		String(text).replace(/\{(\w+)\}/g, (m, k) =>
			k in vars ? String(vars[k]) : m,
		)
})

vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))

const portalApi = vi.hoisted(() => ({
	delegations: vi.fn(),
	grantDelegation: vi.fn(),
	revokeDelegation: vi.fn(),
}))
const tokens = vi.hoisted(() => ({ setToken: vi.fn(), getToken: vi.fn() }))
vi.mock('../../src/portal/portalApi.js', () => ({ portalApi, ...tokens }))
vi.mock('../../src/portal/views/PortalDashboard.vue', () => ({
	default: { name: 'PortalDashboard', render: () => null },
}))

const { default: PortalDelegations } =
	await import('../../src/portal/views/PortalDelegations.vue')
const { default: PortalWidget } =
	await import('../../src/portal/views/PortalWidget.vue')

/**
 * A component's `this`: its data, bound methods and computed getters.
 *
 * @param {object} comp the component options
 * @param {object} [extra] extra instance fields
 * @return {object} the context
 */
function context(comp, extra = {}) {
	const ctx = { $router: { push: vi.fn() }, ...extra }
	for (const [name, fn] of Object.entries(comp.methods || {})) {
		ctx[name] = fn.bind(ctx)
	}
	Object.assign(ctx, comp.data ? comp.data.call(ctx) : {})
	for (const [name, def] of Object.entries(comp.computed || {})) {
		Object.defineProperty(ctx, name, {
			get: () => def.call(ctx),
			configurable: true,
		})
	}
	return ctx
}

beforeEach(() => {
	for (const fn of [...Object.values(portalApi), ...Object.values(tokens)])
		fn.mockReset()
})

describe('PortalDelegations', () => {
	it('loads the delegations, none when the answer has none', async () => {
		portalApi.delegations.mockResolvedValue({ delegations: [{ id: 'd1' }] })
		const vm = context(PortalDelegations)
		await vm.load()
		expect(vm.delegations).toEqual([{ id: 'd1' }])
		portalApi.delegations.mockResolvedValue({})
		await vm.load()
		expect(vm.delegations).toEqual([])
		portalApi.delegations.mockRejectedValue(new Error('Session expired.'))
		await vm.load()
		expect(vm.error).toBe('Session expired.')
	})

	it('grants access, clears the form and reloads', async () => {
		portalApi.grantDelegation.mockResolvedValue({})
		portalApi.delegations.mockResolvedValue({ delegations: [{ id: 'd2' }] })
		const vm = context(PortalDelegations)
		vm.form = { granteeEmail: 'b@c.nl', scopes: ['requests'], validUntil: '' }
		await vm.grant()
		expect(portalApi.grantDelegation).toHaveBeenCalledWith({
			granteeEmail: 'b@c.nl',
			scopes: ['requests'],
			validUntil: null,
		})
		expect(vm.message).toBe('Access has been granted.')
		expect(vm.form).toEqual({ granteeEmail: '', scopes: [], validUntil: '' })
		expect(vm.delegations).toEqual([{ id: 'd2' }])
	})

	it('a refused grant keeps the form and says why', async () => {
		portalApi.grantDelegation.mockRejectedValue(new Error(''))
		const vm = context(PortalDelegations)
		vm.form = { granteeEmail: 'b@c.nl', scopes: [], validUntil: '2027-01-01' }
		await vm.grant()
		expect(portalApi.grantDelegation.mock.calls[0][0].validUntil).toBe(
			'2027-01-01',
		)
		expect(vm.error).toBe('Could not grant access.')
		expect(vm.form.granteeEmail).toBe('b@c.nl')
		expect(portalApi.delegations).not.toHaveBeenCalled()
	})

	it('revokes by id or by the object id, then reloads', async () => {
		portalApi.revokeDelegation.mockResolvedValue({})
		portalApi.delegations.mockResolvedValue({ delegations: [] })
		const vm = context(PortalDelegations)
		await vm.revoke({ id: 'd1' })
		await vm.revoke({ '@self': { id: 'd2' } })
		expect(portalApi.revokeDelegation.mock.calls).toEqual([['d1'], ['d2']])
		expect(portalApi.delegations).toHaveBeenCalledTimes(2)
		portalApi.revokeDelegation.mockRejectedValue(new Error('Not yours.'))
		await vm.revoke({ id: 'd3' })
		expect(vm.error).toBe('Not yours.')
	})
})

describe('PortalWidget', () => {
	const top = window.top

	afterEach(() => {
		Object.defineProperty(window, 'top', { value: top, configurable: true })
		vi.restoreAllMocks()
	})

	it('posts its height and the logout to the host page only when embedded', () => {
		const post = vi
			.spyOn(window.parent, 'postMessage')
			.mockImplementation(() => {})
		const vm = context(PortalWidget, { $refs: { root: { scrollHeight: 420 } } })
		expect(vm.isEmbedded).toBe(false)
		vm.postResize()
		vm.onLogout()
		expect(post).not.toHaveBeenCalled()

		Object.defineProperty(window, 'top', { value: {}, configurable: true })
		expect(vm.isEmbedded).toBe(true)
		vm.postResize()
		vm.onLogout()
		expect(post.mock.calls).toEqual([
			[{ type: 'portal:resize', height: 420 }, '*'],
			[{ type: 'portal:logout' }, '*'],
		])
	})

	it('an embedded widget without its root posts no height', () => {
		const post = vi
			.spyOn(window.parent, 'postMessage')
			.mockImplementation(() => {})
		Object.defineProperty(window, 'top', { value: {}, configurable: true })
		context(PortalWidget, { $refs: {} }).postResize()
		expect(post).not.toHaveBeenCalled()
	})

	it('follows its own size once mounted and stops when unmounted', () => {
		const observed = []
		const disconnect = vi.fn()
		vi.stubGlobal(
			'ResizeObserver',
			class {
				constructor(callback) {
					this.callback = callback
				}

				observe(el) {
					observed.push(el)
				}

				disconnect() {
					disconnect()
				}
			},
		)
		const root = { scrollHeight: 10 }
		const vm = context(PortalWidget, { $refs: { root } })
		PortalWidget.mounted.call(vm)
		expect(observed).toEqual([root])
		PortalWidget.beforeUnmount.call(vm)
		expect(disconnect).toHaveBeenCalledTimes(1)
		vi.unstubAllGlobals()
	})
})
