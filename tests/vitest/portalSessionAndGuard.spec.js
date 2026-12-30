// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The portal session: the route guard that sends an unauthenticated visitor
 * to the widget page.
 *
 * @spec openspec/specs/customer-portal/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/router', () => ({ generateUrl: (p) => '/index.php' + p }))
for (const view of [
	'../../src/views/portal/BookingConfirmationPage.vue',
	'../../src/views/portal/BookingPortal.vue',
	'../../src/views/surveys/PublicSurveyForm.vue',
	'../../src/portal/views/PortalDashboard.vue',
	'../../src/portal/views/PortalDelegations.vue',
	'../../src/portal/views/PortalRequests.vue',
	'../../src/portal/views/PortalWidget.vue',
]) {
	vi.doMock(view, () => ({ default: { name: view } }))
}

const { setToken } = await import('../../src/portal/portalApi.js')
const { installPortalGuard, isAuthenticated } =
	await import('../../src/portal/portalRoutes.js')

const NOW = Date.parse('2026-11-13T10:00:00Z')

/**
 * A session token that expires the given number of seconds from NOW.
 *
 * @param {number} seconds Seconds left.
 */
function sessionFor(seconds) {
	setToken('tok-1', new Date(NOW + seconds * 1000).toISOString())
}

beforeEach(() => {
	vi.useFakeTimers()
	vi.setSystemTime(NOW)
	window.sessionStorage.clear()
})

afterEach(() => {
	vi.useRealTimers()
	vi.restoreAllMocks()
})

describe('portal route guard', () => {
	it('is authenticated with a token that has not expired, or has no expiry', () => {
		expect(isAuthenticated()).toBe(false)

		setToken('tok-1')
		expect(isAuthenticated()).toBe(true)

		sessionFor(30)
		expect(isAuthenticated()).toBe(true)

		sessionFor(-1)
		expect(isAuthenticated()).toBe(false)
	})

	it('lets public routes through, and sends everyone else without a session to the widget page', () => {
		let guard
		installPortalGuard({
			beforeEach: (fn) => {
				guard = fn
			},
		})
		const next = vi.fn()

		guard({ meta: { public: true } }, {}, next)
		guard({ meta: {} }, {}, next)
		sessionFor(600)
		guard({}, {}, next)

		expect(next.mock.calls).toEqual([[], ['/widget'], []])
	})
})
