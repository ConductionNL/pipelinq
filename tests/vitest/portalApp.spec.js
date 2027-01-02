// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The portal shell: the header only for a signed-in visitor.
 *
 * @spec openspec/specs/customer-portal/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))
vi.mock('../../src/portal/portalRoutes.js', async () => {
	const api = await import('../../src/portal/portalApi.js')
	return { isAuthenticated: () => api.getToken() !== null }
})

globalThis.t = (app, text) => text

const { setToken } = await import('../../src/portal/portalApi.js')
const { default: PortalApp } = await import('../../src/portal/PortalApp.vue')

/**
 * Mount the shell.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountApp() {
	const wrapper = mount(PortalApp, {
		global: {
			mocks: { t: globalThis.t },
			stubs: { 'router-view': { template: '<div class="view" />' } },
		},
	})
	await flushPromises()
	return { wrapper }
}

beforeEach(() => {
	window.sessionStorage.clear()
})

afterEach(() => vi.restoreAllMocks())

describe('portal shell', () => {
	it('shows no header to a visitor who is not signed in', async () => {
		const { wrapper } = await mountApp()

		expect(wrapper.find('header').exists()).toBe(false)
	})

	it('shows the brand name, and no navigation, to a signed-in visitor', async () => {
		setToken('tok-1')

		const { wrapper } = await mountApp()

		expect(wrapper.find('.portal-brand').text()).toBe('Customer portal')
		expect(wrapper.find('nav').exists()).toBe(false)
	})
})
