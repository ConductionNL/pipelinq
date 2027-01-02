// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The availability toggle and the dashboard's header line read the same
 * GET /api/kcc-werkplek/state: on a page that offers its description read
 * (nextcloud-vue `cnDescriptionSourceRead`) the toggle takes that answer and
 * sends no request of its own; without it, it reads on its own.
 *
 * @spec openspec/specs/kcc-werkplek/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const http = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn() }))
vi.mock('@nextcloud/event-bus', () => ({
	emit: vi.fn(),
	subscribe: vi.fn(),
	unsubscribe: vi.fn(),
}))
vi.mock('@nextcloud/axios', () => ({ default: http }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/index.php${path}` }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/vue', () => ({
	NcActionButton: {},
	NcActions: {},
	NcButton: {},
}))
vi.mock('../../src/services/ctiApi.js', () => ({ screenPop: vi.fn() }))
vi.mock('../../src/store/modules/object.js', () => ({ useObjectStore: () => ({}) }))

const { default: WerkplekHeaderActions } =
	await import('../../src/views/werkplek/widgets/WerkplekHeaderActions.vue')

const global = {
	mocks: { t: (_app, text) => text },
	stubs: { NcButton: true, NcCheckboxRadioSwitch: true },
}

describe('the availability toggle reuses the header line read', () => {
	beforeEach(() => {
		http.get.mockReset()
	})

	it('takes the page read for the state endpoint and sends no request', async () => {
		const read = vi.fn(() =>
			Promise.resolve({ agentProfile: { isAvailable: true } }),
		)
		const wrapper = mount(WerkplekHeaderActions, {
			global: { ...global, provide: { cnDescriptionSourceRead: read } },
		})
		await flushPromises()
		expect(read).toHaveBeenCalledWith('/apps/pipelinq/api/kcc-werkplek/state')
		expect(http.get).not.toHaveBeenCalled()
		expect(wrapper.vm.isAvailable).toBe(true)
	})

	it('reads on its own when the page reads another source', async () => {
		http.get.mockResolvedValue({ data: { agentProfile: { isAvailable: true } } })
		const wrapper = mount(WerkplekHeaderActions, {
			global: { ...global, provide: { cnDescriptionSourceRead: () => null } },
		})
		await flushPromises()
		expect(http.get).toHaveBeenCalledWith(
			'/index.php/apps/pipelinq/api/kcc-werkplek/state',
		)
		expect(wrapper.vm.isAvailable).toBe(true)
	})

	it('reads on its own outside a dashboard that offers the read', async () => {
		http.get.mockResolvedValue({
			data: { agentProfile: { isAvailable: false } },
		})
		const wrapper = mount(WerkplekHeaderActions, { global })
		await flushPromises()
		expect(http.get).toHaveBeenCalledTimes(1)
		expect(wrapper.vm.isAvailable).toBe(false)
	})

	it('stays unavailable when the shared read fails', async () => {
		const wrapper = mount(WerkplekHeaderActions, {
			global: {
				...global,
				provide: {
					cnDescriptionSourceRead: () => Promise.reject(new Error('down')),
				},
			},
		})
		await flushPromises()
		expect(http.get).not.toHaveBeenCalled()
		expect(wrapper.vm.isAvailable).toBe(false)
	})
})
